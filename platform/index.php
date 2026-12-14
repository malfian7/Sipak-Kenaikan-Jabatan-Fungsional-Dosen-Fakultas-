<?php
/*
 * SIPAK v2: panel platform (super admin). Mengelola daftar fakultas: tambah, aktif/nonaktif,
 * ubah nama dan domain, buat/atur ulang admin fakultas. Berdiri sendiri: tidak memuat koneksi
 * aplikasi, memakai sesi dan akun terpisah (koneksi/platform.php).
 */
$root = dirname(__DIR__);
require_once $root . '/koneksi/tenant.php';
require_once $root . '/include/nx_mandiri.php';
require_once $root . '/install/pasang_lib.php';
mysqli_report(MYSQLI_REPORT_OFF);
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('SIPAKPLAT');
session_set_cookie_params(0, '/; samesite=Lax', '', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'), true);
session_start();
nx_m_csp();
$e = 'nx_m_e';

$kfgPlat = $root . '/koneksi/platform.php';
if (!is_file($kfgPlat) || !nx_tenant_multi()) {
	nx_m_halaman('Belum aktif', '<h1>Mode multi-fakultas belum diaktifkan</h1><p class="m">Jalankan <a href="../aktifkan_multi.php">aktifkan_multi.php</a> lebih dulu.</p>', 404);
}
$plat = nx_tenant_baca($kfgPlat);
if (!is_array($plat) || empty($plat['user']) || empty($plat['hash'])) { nx_m_halaman('Berkas rusak', '<h1>koneksi/platform.php tidak terbaca</h1><p class="m">Hapus berkas itu lalu jalankan aktifkan_multi.php untuk membuat akun super admin baru.</p>', 500); }
if (empty($_SESSION['t'])) { $_SESSION['t'] = bin2hex(random_bytes(16)); }

function pl_flash($tipe, $pesan) { $_SESSION['pl_flash'] = array($tipe, $pesan); }
function pl_ke_diri() { header('Location: index.php'); exit; }
function pl_throttle_file() { return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sipak_pl_' . sha1(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''); }
function pl_tunggu()
{
	$d = is_file(pl_throttle_file()) ? json_decode((string) @file_get_contents(pl_throttle_file()), true) : null;
	if (!is_array($d)) { return 0; }
	$sisa = 600 - (time() - (int) $d['t']);
	return ((int) $d['n'] >= 5 && $sisa > 0) ? $sisa : 0;
}
function pl_gagal()
{
	$d = is_file(pl_throttle_file()) ? json_decode((string) @file_get_contents(pl_throttle_file()), true) : null;
	$n = (is_array($d) && time() - (int) $d['t'] < 600) ? (int) $d['n'] + 1 : 1;
	@file_put_contents(pl_throttle_file(), json_encode(array('n' => $n, 't' => time())), LOCK_EX);
}
/* Kredensial dasar MySQL: dari koneksi/config.php, bisa ditimpa per fakultas. */
function pl_dasar($root)
{
	$c = array('host' => 'localhost', 'user' => 'root', 'pass' => '', 'name' => 'sipak');
	if (is_file($root . '/koneksi/config.php')) { $x = include $root . '/koneksi/config.php'; if (is_array($x)) { $c = array_merge($c, $x); } }
	return $c;
}
function pl_cred($root, $f)
{
	$c = pl_dasar($root);
	foreach (array('host', 'user', 'pass') as $k) { if (isset($f[$k]) && $f[$k] !== '') { $c[$k] = $f[$k]; } }
	return $c;
}
function pl_valid_teks($s, $min, $maks) { return mb_strlen($s, 'UTF-8') >= $min && mb_strlen($s, 'UTF-8') <= $maks && !preg_match('/[\x00-\x1F<>"\\\\]/', $s); }

/* ---- sesi login ---- */
$masuk = !empty($_SESSION['pl_user']) && $_SESSION['pl_user'] === $plat['user'];
if ($masuk && time() - (int) (isset($_SESSION['pl_last']) ? $_SESSION['pl_last'] : 0) > 3600) { $masuk = false; unset($_SESSION['pl_user']); pl_flash('e', 'Sesi berakhir karena tidak aktif. Masuk lagi.'); }
if ($masuk) { $_SESSION['pl_last'] = time(); }

/* ---- aksi (POST + CSRF) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!isset($_POST['t']) || !is_string($_POST['t']) || !hash_equals($_SESSION['t'], $_POST['t'])) { pl_flash('e', 'Formulir kedaluwarsa. Coba lagi.'); pl_ke_diri(); }
	$aksi = isset($_POST['aksi']) && is_string($_POST['aksi']) ? $_POST['aksi'] : '';
	$in = function ($k) { return isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : ''; };
	if ($aksi === 'masuk') {
		if (pl_tunggu() > 0) { pl_flash('e', 'Terlalu banyak percobaan. Coba lagi dalam ' . ceil(pl_tunggu() / 60) . ' menit.'); pl_ke_diri(); }
		$pw = isset($_POST['pw']) && is_string($_POST['pw']) ? $_POST['pw'] : '';
		if (hash_equals($plat['user'], $in('pengguna')) && password_verify($pw, $plat['hash'])) {
			@unlink(pl_throttle_file());
			session_regenerate_id(true);
			$_SESSION['pl_user'] = $plat['user']; $_SESSION['pl_last'] = time();
		} else { pl_gagal(); pl_flash('e', 'Nama pengguna atau kata sandi salah.'); }
		pl_ke_diri();
	}
	if (!$masuk) { pl_flash('e', 'Masuk dulu.'); pl_ke_diri(); }
	$reg = nx_tenant_registry();
	if ($aksi === 'keluar') { $_SESSION = array(); session_regenerate_id(true); pl_ke_diri(); }
	elseif ($aksi === 'tambah') {
		$kode = $in('kode'); $nama = $in('nama'); $dom = strtolower($in('domain')); $dbn = $in('dbname') !== '' ? $in('dbname') : 'sipak_' . $kode;
		$nip = $in('nip'); $nm = $in('nama_admin'); $pw = isset($_POST['pw']) && is_string($_POST['pw']) ? $_POST['pw'] : '';
		do {
			if (!preg_match('/^[a-z0-9_]{2,20}$/', $kode)) { pl_flash('e', 'Kode fakultas 2 sampai 20 karakter: huruf kecil, angka, garis bawah.'); break; }
			if (isset($reg[$kode])) { pl_flash('e', 'Kode fakultas sudah dipakai.'); break; }
			if (!pl_valid_teks($nama, 3, 80)) { pl_flash('e', 'Nama fakultas 3 sampai 80 karakter tanpa tanda < > ".'); break; }
			if ($dom !== '' && !preg_match('/^[a-z0-9]([a-z0-9.-]{1,78})[a-z0-9]$/', $dom)) { pl_flash('e', 'Domain tidak valid.'); break; }
			foreach ($reg as $r) { if ($dom !== '' && strtolower($r['domain']) === $dom) { pl_flash('e', 'Domain itu sudah dipakai fakultas lain.'); break 2; } if ($r['name'] === $dbn) { pl_flash('e', 'Nama database itu sudah dipakai fakultas lain.'); break 2; } }
			if (!preg_match('/^[A-Za-z0-9_]{1,40}$/', $dbn)) { pl_flash('e', 'Nama database hanya huruf, angka, garis bawah.'); break; }
			if (!preg_match('/^[0-9A-Za-z]{4,18}$/', $nip)) { pl_flash('e', 'NIP admin 4 sampai 18 huruf atau angka.'); break; }
			if (!pl_valid_teks($nm, 3, 50)) { pl_flash('e', 'Nama admin 3 sampai 50 karakter tanpa tanda < > ".'); break; }
			if (strlen($pw) < 8) { pl_flash('e', 'Kata sandi admin minimal 8 karakter.'); break; }
			$c = pl_dasar($root);
			$er = nx_pasang_database($root, array('host' => $c['host'], 'dbuser' => $c['user'], 'dbpass' => $c['pass'], 'dbname' => $dbn, 'app' => 'SIPAK', 'unit' => $nama, 'institusi' => $nama, 'nip' => $nip, 'nama' => $nm, 'pw' => $pw, 'demo' => !empty($_POST['demo'])));
			if ($er !== '') { pl_flash('e', $er); break; }
			$reg[$kode] = array('nama' => $nama, 'name' => $dbn, 'aktif' => 1, 'domain' => $dom);
			if (!nx_tenant_simpan($reg)) { pl_flash('e', 'Database dibuat, tetapi koneksi/fakultas.php tidak bisa ditulis. Periksa izin folder koneksi/.'); break; }
			pl_flash('s', 'Fakultas "' . $nama . '" dibuat. Admin: NIP ' . $nip . ' (peran Pegawai). Admin diminta mengisi pengaturan institusi dan logo setelah masuk.');
		} while (false);
		pl_ke_diri();
	} else {
		$kode = $in('kode');
		if (!isset($reg[$kode])) { pl_flash('e', 'Fakultas tidak ditemukan.'); pl_ke_diri(); }
		if ($aksi === 'aktif') {
			$reg[$kode]['aktif'] = $in('nilai') === '1' ? 1 : 0;
			nx_tenant_simpan($reg) ? pl_flash('s', 'Fakultas ' . ($reg[$kode]['aktif'] ? 'diaktifkan.' : 'dinonaktifkan: tidak bisa dipilih dan sesi yang sedang berjalan ditolak.')) : pl_flash('e', 'koneksi/fakultas.php tidak bisa ditulis.');
		} elseif ($aksi === 'ubah') {
			$nama = $in('nama'); $dom = strtolower($in('domain'));
			if (!pl_valid_teks($nama, 3, 80)) { pl_flash('e', 'Nama fakultas 3 sampai 80 karakter tanpa tanda < > ".'); pl_ke_diri(); }
			if ($dom !== '' && !preg_match('/^[a-z0-9]([a-z0-9.-]{1,78})[a-z0-9]$/', $dom)) { pl_flash('e', 'Domain tidak valid.'); pl_ke_diri(); }
			foreach ($reg as $k => $r) { if ($k !== $kode && $dom !== '' && strtolower($r['domain']) === $dom) { pl_flash('e', 'Domain itu sudah dipakai fakultas lain.'); pl_ke_diri(); } }
			$reg[$kode]['nama'] = $nama; $reg[$kode]['domain'] = $dom;
			nx_tenant_simpan($reg) ? pl_flash('s', 'Data fakultas disimpan.') : pl_flash('e', 'koneksi/fakultas.php tidak bisa ditulis.');
		} elseif ($aksi === 'admin') {
			$nip = $in('nip'); $nm = $in('nama_admin'); $pw = isset($_POST['pw']) && is_string($_POST['pw']) ? $_POST['pw'] : '';
			if (!preg_match('/^[0-9A-Za-z]{4,18}$/', $nip) || !pl_valid_teks($nm, 3, 50) || strlen($pw) < 8) { pl_flash('e', 'NIP 4-18 huruf/angka, nama 3-50 karakter, sandi minimal 8 karakter.'); pl_ke_diri(); }
			$c = pl_cred($root, $reg[$kode]);
			$m = @new mysqli($c['host'], $c['user'], $c['pass'], $reg[$kode]['name']);
			if (!$m || $m->connect_errno) { pl_flash('e', 'Tidak bisa terhubung ke database fakultas.'); pl_ke_diri(); }
			$m->set_charset('utf8mb4');
			$er = nx_pasang_admin($m, array('nip' => $nip, 'nama' => $nm, 'unit' => $reg[$kode]['nama'], 'pw' => $pw));
			if ($er === '') {
				$st = $m->prepare('UPDATE pegawai SET wajib_ganti_sandi = 1 WHERE nip_pegawai = ?');   // kolom ada setelah migrasi pertama; gagal diam-diam bila belum
				if ($st) { $st->bind_param('s', $nip); $st->execute(); }
				pl_flash('s', 'Akun admin NIP ' . $nip . ' diatur. Beri tahu kata sandi lewat jalur aman; diminta diganti saat masuk pertama.');
			} else { pl_flash('e', $er); }
		}
		pl_ke_diri();
	}
}

/* ---- tampilan ---- */
$fl = isset($_SESSION['pl_flash']) ? $_SESSION['pl_flash'] : null; unset($_SESSION['pl_flash']);
ob_start();
if ($fl) { echo '<div class="flash' . ($fl[0] === 'e' ? ' e' : '') . '" role="status">' . $e($fl[1]) . '</div>'; }
$t = '<input type="hidden" name="t" value="' . $e($_SESSION['t']) . '">';
if (!$masuk) {
	$w = pl_tunggu();
	?>
	<h1>Panel platform SIPAK</h1>
	<p class="m">Khusus pengelola aplikasi. Masuk untuk mengelola fakultas.</p>
	<form method="post" autocomplete="off"><?php echo $t; ?><input type="hidden" name="aksi" value="masuk">
	<label for="pengguna">Nama pengguna</label><input type="text" id="pengguna" name="pengguna" required>
	<label for="pw">Kata sandi</label><input type="password" id="pw" name="pw" required>
	<button type="submit"<?php echo $w > 0 ? ' disabled' : ''; ?>>Masuk</button><?php if ($w > 0) { echo '<p class="err">Terlalu banyak percobaan. Coba lagi dalam ' . ceil($w / 60) . ' menit.</p>'; } ?></form>
	<?php
	nx_m_halaman('Panel platform · SIPAK', ob_get_clean(), 200);
}
$reg = nx_tenant_registry();
?>
<h1>Panel platform SIPAK <small class="m">v<?php echo $e(NX_VERSI); ?> Multi-Fakultas</small></h1>
<form method="post" class="i"><?php echo $t; ?><input type="hidden" name="aksi" value="keluar"><button type="submit" class="mini n">Keluar</button></form>
<h2>Fakultas (<?php echo count($reg); ?>)</h2>
<table class="t"><thead><tr><th>Fakultas</th><th>Database</th><th>Domain</th><th>Dosen</th><th>Pengajuan</th><th>Status</th></tr></thead><tbody>
<?php foreach ($reg as $kode => $f) :
	$c = pl_cred($root, $f); $n = array('dosen' => '-', 'pengajuan' => '-');
	$m = @new mysqli($c['host'], $c['user'], $c['pass'], $f['name']);
	if ($m && !$m->connect_errno) { foreach (array('dosen', 'pengajuan') as $tb) { if ($r = @$m->query("SELECT COUNT(*) FROM `$tb`")) { $n[$tb] = (int) $r->fetch_row()[0]; } } } else { $n = array('dosen' => 'tak terhubung', 'pengajuan' => ''); }
	?>
<tr><td><b><?php echo $e($f['nama']); ?></b><br><small class="m"><?php echo $e($kode); ?></small></td><td><?php echo $e($f['name']); ?></td><td><?php echo $f['domain'] !== '' ? $e($f['domain']) : '-'; ?></td><td><?php echo $e($n['dosen']); ?></td><td><?php echo $e($n['pengajuan']); ?></td>
<td><span class="bdg <?php echo $f['aktif'] ? 'on' : 'off'; ?>"><?php echo $f['aktif'] ? 'Aktif' : 'Nonaktif'; ?></span>
<form method="post" class="i"><?php echo $t; ?><input type="hidden" name="aksi" value="aktif"><input type="hidden" name="kode" value="<?php echo $e($kode); ?>"><input type="hidden" name="nilai" value="<?php echo $f['aktif'] ? '0' : '1'; ?>"><button type="submit" class="mini n"><?php echo $f['aktif'] ? 'Nonaktifkan' : 'Aktifkan'; ?></button></form></td></tr>
<?php endforeach; ?>
</tbody></table>

<details class="dg"><summary>Tambah fakultas baru</summary>
<form method="post" autocomplete="off"><?php echo $t; ?><input type="hidden" name="aksi" value="tambah">
<div class="row"><div><label for="kode">Kode fakultas</label><input type="text" id="kode" name="kode" maxlength="20" placeholder="fh" required></div><div><label for="nama">Nama fakultas</label><input type="text" id="nama" name="nama" maxlength="80" placeholder="Fakultas Hukum" required></div></div>
<div class="row"><div><label for="domain">Domain (opsional)</label><input type="text" id="domain" name="domain" maxlength="80" placeholder="fh.kampus.ac.id"></div><div><label for="dbname">Nama database (opsional)</label><input type="text" id="dbname" name="dbname" maxlength="40" placeholder="sipak_fh"></div></div>
<h2>Admin fakultas (peran Pegawai)</h2>
<div class="row"><div><label for="nip">NIP</label><input type="text" id="nip" name="nip" maxlength="18" required></div><div><label for="nama_admin">Nama lengkap</label><input type="text" id="nama_admin" name="nama_admin" maxlength="50" required></div></div>
<label for="pw">Kata sandi sementara</label><input type="password" id="pw" name="pw" minlength="8" required>
<label class="chk"><input type="checkbox" name="demo" value="1"> <span>Muat data contoh (hanya untuk demo).</span></label>
<button type="submit">Buat fakultas</button></form></details>

<?php foreach ($reg as $kode => $f) : ?>
<details class="dg"><summary>Kelola: <?php echo $e($f['nama']); ?></summary>
<form method="post"><?php echo $t; ?><input type="hidden" name="aksi" value="ubah"><input type="hidden" name="kode" value="<?php echo $e($kode); ?>">
<div class="row"><div><label>Nama fakultas</label><input type="text" name="nama" maxlength="80" value="<?php echo $e($f['nama']); ?>" required></div><div><label>Domain</label><input type="text" name="domain" maxlength="80" value="<?php echo $e($f['domain']); ?>"></div></div>
<button type="submit">Simpan</button></form>
<h2>Buat atau atur ulang admin fakultas</h2>
<form method="post" autocomplete="off"><?php echo $t; ?><input type="hidden" name="aksi" value="admin"><input type="hidden" name="kode" value="<?php echo $e($kode); ?>">
<div class="row"><div><label>NIP</label><input type="text" name="nip" maxlength="18" required></div><div><label>Nama lengkap</label><input type="text" name="nama_admin" maxlength="50" required></div></div>
<label>Kata sandi sementara</label><input type="password" name="pw" minlength="8" required>
<button type="submit">Simpan admin</button></form></details>
<?php endforeach; ?>
<p class="m">Data tiap fakultas ada di database sendiri. Menghapus fakultas sengaja tidak tersedia di sini: hapus entri di <code>koneksi/fakultas.php</code> dan database-nya secara manual setelah backup.</p>
<?php nx_m_halaman('Panel platform · SIPAK', ob_get_clean(), 200, '960px');
