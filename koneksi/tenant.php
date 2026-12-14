<?php
/*
 * SIPAK v2: dukungan banyak fakultas dalam satu pemasangan.
 *
 * Model: satu kode aplikasi, satu database per fakultas. Isolasi data tuntas karena setiap
 * permintaan hanya terhubung ke SATU database fakultas; tidak ada kueri lintas fakultas.
 * Daftar fakultas ada di koneksi/fakultas.php (dibuat oleh aktifkan_multi.php). Tanpa berkas itu
 * aplikasi berjalan seperti biasa (satu fakultas) dan semua fungsi di sini tidak berpengaruh.
 */

define('NX_VERSI', '2.0.0');

/*
 * Berkas pengaturan v2 (fakultas.php, platform.php) berformat "<?php exit; ?>" + JSON. Dibaca sebagai teks,
 * bukan di-include, supaya perubahan langsung terbaca walau OPcache menyimpan berkas lama (validate_timestamps=0).
 * Diakses lewat web berkas ini hanya mengeksekusi exit, tidak membocorkan isi.
 */
function nx_tenant_baca($file)
{
	$t = is_file($file) ? @file_get_contents($file) : false;
	if ($t === false) { return null; }
	$p = strpos($t, "\n");
	return json_decode($p === false ? '' : substr($t, $p + 1), true);
}

function nx_tenant_tulis($file, $data)
{
	return @file_put_contents($file, "<?php exit; ?>\n" . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
}

/* Daftar fakultas valid: kode => array(nama, name (database), aktif, domain, [host, user, pass]). */
function nx_tenant_registry()
{
	static $r = null;
	if ($r !== null) {
		return $r;
	}
	$r = array();
	$f = __DIR__ . '/fakultas.php';
	if (is_file($f)) {
		$x = nx_tenant_baca($f);
		if (is_array($x)) {
			foreach ($x as $kode => $v) {
				if (!preg_match('/^[a-z0-9_]{2,20}$/', (string) $kode) || !is_array($v) || empty($v['name']) || !preg_match('/^[A-Za-z0-9_]{1,40}$/', (string) $v['name'])) {
					continue;
				}
				$r[(string) $kode] = array_merge(array('nama' => (string) $kode, 'aktif' => 1, 'domain' => ''), $v);
			}
		}
	}
	return $r;
}

function nx_tenant_multi()
{
	return count(nx_tenant_registry()) > 0;
}

function nx_tenant_aktif()
{
	$a = array();
	foreach (nx_tenant_registry() as $k => $v) {
		if (!empty($v['aktif'])) {
			$a[$k] = $v;
		}
	}
	return $a;
}

function nx_tenant_cookie_set($kode)
{
	$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
	$exp = time() + 90 * 86400;
	if (PHP_VERSION_ID >= 70300) {
		setcookie('sipak_fak', $kode, array('expires' => $exp, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax'));
	} else {
		setcookie('sipak_fak', $kode, $exp, '/; samesite=Lax', '', $https, true);
	}
	$_COOKIE['sipak_fak'] = $kode;
}

function nx_tenant_lepas_login()
{
	unset($_SESSION['role'], $_SESSION['nip'], $_SESSION['nx_fak'], $_SESSION['login_at'], $_SESSION['last'], $_SESSION['nx_schema_f4']);
}

/*
 * Menentukan fakultas untuk permintaan ini. Urutan: nama domain, sesi yang sudah masuk (terikat
 * saat login), pilihan di cookie, lalu fakultas tunggal. Kosong berarti pengguna harus memilih.
 * Sesi harus sudah dimulai.
 */
function nx_tenant_resolve()
{
	$aktif = nx_tenant_aktif();
	if (!nx_tenant_multi()) {
		return '';
	}
	$terikat = isset($_SESSION['nx_fak']) && is_string($_SESSION['nx_fak']) ? $_SESSION['nx_fak'] : '';
	if ($terikat !== '' && !isset($aktif[$terikat])) {      // fakultas dihapus/dinonaktifkan: keluarkan
		nx_tenant_lepas_login();
		$terikat = '';
	}
	$host = isset($_SERVER['HTTP_HOST']) ? strtolower(preg_replace('/:\d+$/', '', (string) $_SERVER['HTTP_HOST'])) : '';
	foreach ($aktif as $k => $v) {
		if ($v['domain'] !== '' && $host === strtolower($v['domain'])) {
			if ($terikat !== '' && $terikat !== $k) {
				nx_tenant_lepas_login();
			}
			return $k;
		}
	}
	if ($terikat !== '') {
		return $terikat;
	}
	$c = isset($_COOKIE['sipak_fak']) && is_string($_COOKIE['sipak_fak']) ? $_COOKIE['sipak_fak'] : '';
	if ($c !== '' && isset($aktif[$c])) {
		return $c;
	}
	if (count($aktif) === 1) {
		reset($aktif);
		return key($aktif);
	}
	return '';
}

function nx_tenant_kode()
{
	return isset($GLOBALS['nx_tenant']) ? (string) $GLOBALS['nx_tenant'] : '';
}

function nx_tenant_nama()
{
	$r = nx_tenant_registry();
	$k = nx_tenant_kode();
	return isset($r[$k]) ? $r[$k]['nama'] : '';
}

/* Tautan kecil "Fakultas: X · Ganti fakultas" untuk halaman depan dan halaman masuk. '' bila tidak relevan. */
function nx_tenant_ganti($prefix = '')
{
	if (count(nx_tenant_aktif()) < 2 || nx_tenant_kode() === '') {
		return '';
	}
	return '<p class="nx-fak"><i class="fas fa-university" aria-hidden="true"></i> Fakultas: <b>' . htmlspecialchars(nx_tenant_nama(), ENT_QUOTES, 'UTF-8') . '</b> &middot; <a href="' . htmlspecialchars($prefix, ENT_QUOTES, 'UTF-8') . 'pilih_fakultas.php">Ganti fakultas</a></p>';
}

/* Menyimpan daftar fakultas ke koneksi/fakultas.php. Mengembalikan true bila berhasil. */
function nx_tenant_simpan($daftar)
{
	return nx_tenant_tulis(__DIR__ . '/fakultas.php', $daftar);
}
