<?php
/* Kelola akun: reset sandi oleh pegawai (sandi sementara, wajib diganti saat masuk) dan halaman ganti sandi. */
include_once __DIR__ . '/nx_helpers.php';

function nx_akun_peran()
{
	return array(
		'dosen' => array('dosen', 'nip_dosen', 'nama_dosen', 'unit_kerja_dosen', 'password_dosen', 'Dosen'),
		'pegawai' => array('pegawai', 'nip_pegawai', 'nama_pegawai', 'unit_kerja_pegawai', 'password_pegawai', 'Pegawai'),
		'penilai' => array('penilai', 'nip_penilai', 'nama_penilai', 'unit_kerja_penilai', 'password_penilai', 'Penilai'),
	);
}

/* Sandi sementara 10 karakter tanpa huruf/angka yang mudah tertukar. */
function nx_sandi_acak($n = 10)
{
	$abc = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
	$s = '';
	for ($i = 0; $i < $n; $i++) { $s .= $abc[random_int(0, strlen($abc) - 1)]; }
	return $s;
}

function nx_akun_log($db, $aktor, $peran, $nip, $aksi, $catatan = '')
{
	try {
		$db->Execute('INSERT INTO log_akun (aktor, peran, nip, aksi, catatan) VALUES (?, ?, ?, ?, ?)', array($aktor, $peran, $nip, $aksi, $catatan));
	} catch (Exception $e) {
		error_log('[SIPAK] log_akun gagal: ' . $e->getMessage());
	}
}

/* Pegawai mengatur ulang sandi akun lain. Mengembalikan array(nama, sandi) atau pesan galat (string). */
function nx_akun_reset($db, $aktor_nip, $peran, $nip)
{
	$p = nx_akun_peran();
	if (!isset($p[$peran]) || !preg_match('/^[0-9A-Za-z]{1,25}$/', $nip)) { return 'Akun tidak valid.'; }
	if ($peran === 'pegawai' && (string) $nip === (string) $aktor_nip) { return 'Sandi akun sendiri diubah lewat menu Profil.'; }
	$t = $p[$peran];
	$nama = $db->GetOne('SELECT ' . $t[2] . ' FROM ' . $t[0] . ' WHERE ' . $t[1] . ' = ?', array($nip));
	if ($nama === false || $nama === null) { return 'Akun tidak ditemukan.'; }
	$sandi = nx_sandi_acak();
	$db->Execute('UPDATE ' . $t[0] . ' SET ' . $t[4] . ' = ?, wajib_ganti_sandi = 1 WHERE ' . $t[1] . ' = ?', array(nx_hash_password($sandi), $nip));
	nx_throttle_clear($peran, $nip);   // buka kunci bila akun terkunci karena salah sandi
	nx_akun_log($db, 'pegawai:' . $aktor_nip, $peran, $nip, 'reset_sandi', 'Sandi sementara dibuat');
	return array($nama, $sandi);
}

/* Halaman ganti sandi wajib (semua peran). */
function nx_akun_ganti_halaman($role)
{
	$t = nx_akun_peran(); $t = $t[$role];
	?><!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ganti kata sandi · <?php echo nx_e(nx_pengaturan('app')); ?></title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px;background:#f3f4f9;color:#15172e;font:15px/1.55 "Segoe UI",system-ui,-apple-system,Arial,sans-serif}
.c{width:100%;max-width:440px;background:#fff;border:1px solid rgba(21,23,46,.1);border-radius:18px;padding:30px;box-shadow:0 18px 40px -12px rgba(21,23,46,.18)}
.brand{display:flex;align-items:center;gap:10px;font-weight:700;margin-bottom:18px}.brand img{height:36px;width:auto}
h1{font-size:21px;margin:0 0 6px}p.m{color:#4a4e69;margin:0 0 16px}label{display:block;font-weight:600;margin:14px 0 4px}
input[type=password]{width:100%;padding:11px 12px;border:1px solid rgba(21,23,46,.18);border-radius:10px;font:inherit}input:focus{outline:2px solid #5646e0;outline-offset:1px}small{display:block;color:#62667f;margin-top:3px}
button{width:100%;margin-top:22px;padding:12px;border:0;border-radius:12px;background:#5646e0;color:#fff;font:inherit;font-weight:700;cursor:pointer}
.out{display:block;text-align:center;margin-top:14px;color:#5646e0;font-weight:600;text-decoration:none}
</style></head><body>
<main class="c">
<div class="brand"><img src="<?php echo nx_e(nx_logo('../')); ?>" alt=""><span><?php echo nx_e(nx_pengaturan('app')); ?></span></div>
<h1>Buat kata sandi baru</h1>
<p class="m">Akun Anda memakai sandi sementara dari petugas. Demi keamanan, ganti dengan sandi pribadi sebelum melanjutkan.</p>
<form action="<?php echo nx_e($role); ?>_ganti_sandi_code.php" method="post" autocomplete="off">
<label for="baru">Kata sandi baru</label><input type="password" id="baru" name="baru" minlength="8" required autocomplete="new-password"><small>Minimal 8 karakter, berbeda dari sandi sementara.</small>
<label for="ulang">Ulangi kata sandi baru</label><input type="password" id="ulang" name="ulang" minlength="8" required autocomplete="new-password">
<button type="submit">Simpan kata sandi</button>
</form>
<a class="out" href="<?php echo nx_e($role); ?>_logout.php">Keluar</a>
</main></body></html>
<?php
}

function nx_akun_ganti_aksi($db, $role)
{
	$t = nx_akun_peran(); $t = $t[$role];
	$nip = isset($_SESSION['nip']) ? $_SESSION['nip'] : '';
	$balik = $role . '_ganti_sandi.php';
	$baru = isset($_POST['baru']) && is_string($_POST['baru']) ? $_POST['baru'] : '';
	$ulang = isset($_POST['ulang']) && is_string($_POST['ulang']) ? $_POST['ulang'] : '';
	if (strlen($baru) < 8) { nx_done($balik, 'error', 'Kata sandi baru minimal 8 karakter.'); }
	if ($baru !== $ulang) { nx_done($balik, 'error', 'Konfirmasi kata sandi tidak sama.'); }
	$lama = $db->GetOne('SELECT ' . $t[4] . ' FROM ' . $t[0] . ' WHERE ' . $t[1] . ' = ?', array($nip));
	if ($lama && nx_password_ok($baru, $lama)) { nx_done($balik, 'error', 'Kata sandi baru tidak boleh sama dengan sandi sementara.'); }
	$db->Execute('UPDATE ' . $t[0] . ' SET ' . $t[4] . ' = ?, wajib_ganti_sandi = 0 WHERE ' . $t[1] . ' = ?', array(nx_hash_password($baru), $nip));
	nx_akun_log($db, $role . ':' . $nip, $role, $nip, 'ganti_sandi', 'Mengganti sandi sementara');
	nx_done($role . '_beranda.php?' . $t[1] . '=' . rawurlencode($nip), 'success', 'Kata sandi berhasil diganti.');
}
