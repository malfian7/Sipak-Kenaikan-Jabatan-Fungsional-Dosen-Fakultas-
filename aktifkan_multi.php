<?php
/*
 * SIPAK v2: mengubah pemasangan yang sudah ada menjadi multi-fakultas.
 * Database yang sekarang dipakai didaftarkan sebagai fakultas pertama, lalu dibuat akun super admin
 * untuk panel platform. Syarat keamanan: buat dulu berkas kosong koneksi/aktifkan.ok di server
 * (bukti Anda punya akses ke server). Berkas itu dihapus otomatis setelah selesai.
 */
define('NX_INSTALLER', true);
$root = __DIR__;
require_once $root . '/koneksi/tenant.php';
require_once $root . '/include/nx_mandiri.php';
mysqli_report(MYSQLI_REPORT_OFF);
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
session_name('SIPAKSETUP');
session_start();
nx_m_csp();

$kfgPlat = $root . '/koneksi/platform.php';
$izin = $root . '/koneksi/aktifkan.ok';
$punyaDaftar = nx_tenant_multi();
$punyaPlat = is_file($kfgPlat);
if ($punyaDaftar && $punyaPlat) {
	nx_m_halaman('Sudah aktif', '<h1>Mode multi-fakultas sudah aktif</h1><p class="m">Halaman ini terkunci. Kelola fakultas lewat <a href="platform/index.php">panel platform</a>. Untuk mengatur ulang akun super admin yang lupa sandinya, hapus berkas koneksi/platform.php di server lalu buka halaman ini lagi.</p>', 403);
}
$cfg = array('host' => 'localhost', 'user' => 'root', 'pass' => '', 'name' => 'sipak');
if (is_file($root . '/koneksi/config.php')) { $x = include $root . '/koneksi/config.php'; if (is_array($x)) { $cfg = array_merge($cfg, $x); } }
$m = @new mysqli($cfg['host'], $cfg['user'], $cfg['pass'], $cfg['name']);
$ada = false; $namaInst = '';
if ($m && !$m->connect_errno) {
	$r = $m->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pegawai'");
	$ada = $r && (int) $r->fetch_row()[0] > 0;
	if ($ada && ($r = $m->query("SELECT nilai FROM pengaturan WHERE kunci = 'institusi'")) && ($b = $r->fetch_row())) { $namaInst = (string) $b[0]; }
}
if (empty($_SESSION['t'])) { $_SESSION['t'] = bin2hex(random_bytes(16)); }
$siapIzin = is_file($izin);
$siapDb = $punyaDaftar || $ada;
$v = array('pengguna' => 'superadmin', 'kode' => 'utama', 'nama' => $namaInst !== '' ? $namaInst : '');
$galat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	foreach ($v as $k => $_) { if (isset($_POST[$k]) && is_string($_POST[$k])) { $v[$k] = trim($_POST[$k]); } }
	$pw = isset($_POST['pw']) && is_string($_POST['pw']) ? $_POST['pw'] : '';
	$pw2 = isset($_POST['pw2']) && is_string($_POST['pw2']) ? $_POST['pw2'] : '';
	do {
		if (!isset($_POST['t']) || !hash_equals($_SESSION['t'], (string) $_POST['t'])) { $galat = 'Formulir kedaluwarsa. Muat ulang halaman.'; break; }
		if (!$siapIzin) { $galat = 'Berkas koneksi/aktifkan.ok belum dibuat di server.'; break; }
		if (!$siapDb) { $galat = 'Database SIPAK yang sudah terpasang tidak ditemukan. Pasang dulu lewat install.php.'; break; }
		if (!preg_match('/^[a-z0-9._-]{3,30}$/', $v['pengguna'])) { $galat = 'Nama pengguna super admin 3 sampai 30 karakter: huruf kecil, angka, titik, garis.'; break; }
		if (strlen($pw) < 10) { $galat = 'Kata sandi super admin minimal 10 karakter.'; break; }
		if ($pw !== $pw2) { $galat = 'Konfirmasi kata sandi tidak sama.'; break; }
		if (!$punyaDaftar) {
			if (!preg_match('/^[a-z0-9_]{2,20}$/', $v['kode'])) { $galat = 'Kode fakultas 2 sampai 20 karakter: huruf kecil, angka, garis bawah.'; break; }
			if ($v['nama'] === '' || mb_strlen($v['nama'], 'UTF-8') > 80 || preg_match('/[\x00-\x1F<>"\\\\]/', $v['nama'])) { $galat = 'Nama fakultas wajib diisi (maksimal 80 karakter, tanpa < > ").'; break; }
			if (!nx_tenant_simpan(array($v['kode'] => array('nama' => $v['nama'], 'name' => $cfg['name'], 'aktif' => 1, 'domain' => '')))) { $galat = 'koneksi/fakultas.php tidak bisa ditulis. Periksa izin folder koneksi/.'; break; }
		}
		if (!nx_tenant_tulis($kfgPlat, array('user' => $v['pengguna'], 'hash' => password_hash($pw, PASSWORD_DEFAULT)))) { $galat = 'koneksi/platform.php tidak bisa ditulis.'; break; }
		@chmod($kfgPlat, 0640);
		@unlink($izin);
		$_SESSION = array();
		nx_m_halaman('Selesai', '<h1>Mode multi-fakultas aktif</h1><p class="m">' . ($punyaDaftar ? 'Akun super admin diatur ulang.' : 'Database saat ini terdaftar sebagai fakultas pertama (' . nx_m_e($v['nama']) . ').') . ' Masuk ke panel platform untuk menambah fakultas lain.</p><p><a href="platform/index.php">Buka panel platform</a></p>');
	} while (false);
}
ob_start();
?>
<h1><?php echo $punyaDaftar ? 'Atur ulang super admin' : 'Aktifkan mode multi-fakultas'; ?></h1>
<p class="m">SIPAK v2: satu aplikasi untuk banyak fakultas, data tiap fakultas di database terpisah.</p>
<ul class="k">
<li><span>Database SIPAK terpasang ditemukan</span><span class="<?php echo $siapDb ? 'ok' : 'no'; ?>"><?php echo $siapDb ? 'Siap' : 'Tidak ada'; ?></span></li>
<li><span>Berkas bukti akses: <code>koneksi/aktifkan.ok</code></span><span class="<?php echo $siapIzin ? 'ok' : 'no'; ?>"><?php echo $siapIzin ? 'Ada' : 'Buat dulu berkas kosong ini'; ?></span></li>
</ul>
<?php if ($galat !== '') : ?><p class="err" role="alert"><?php echo nx_m_e($galat); ?></p><?php endif; ?>
<form method="post" autocomplete="off">
<input type="hidden" name="t" value="<?php echo nx_m_e($_SESSION['t']); ?>">
<?php if (!$punyaDaftar) : ?>
<h2>Fakultas pertama (database saat ini)</h2>
<div class="row"><div><label for="kode">Kode fakultas</label><input type="text" id="kode" name="kode" maxlength="20" value="<?php echo nx_m_e($v['kode']); ?>" required></div><div><label for="nama">Nama fakultas</label><input type="text" id="nama" name="nama" maxlength="80" value="<?php echo nx_m_e($v['nama']); ?>" required></div></div>
<?php endif; ?>
<h2>Akun super admin (panel platform)</h2>
<label for="pengguna">Nama pengguna</label><input type="text" id="pengguna" name="pengguna" maxlength="30" value="<?php echo nx_m_e($v['pengguna']); ?>" required>
<div class="row"><div><label for="pw">Kata sandi</label><input type="password" id="pw" name="pw" minlength="10" required><small>Minimal 10 karakter.</small></div><div><label for="pw2">Ulangi kata sandi</label><input type="password" id="pw2" name="pw2" minlength="10" required></div></div>
<button type="submit"<?php echo ($siapIzin && $siapDb) ? '' : ' disabled'; ?>>Aktifkan</button>
</form>
<?php nx_m_halaman('Aktifkan multi-fakultas · SIPAK', ob_get_clean(), $galat !== '' ? 422 : 200);
