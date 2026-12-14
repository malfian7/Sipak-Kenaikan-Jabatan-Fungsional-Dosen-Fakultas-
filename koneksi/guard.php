<?php
require_once __DIR__ . '/tenant.php';
/*
 * SIPAK — lapisan keamanan terpusat (Fase 0).
 *
 * Dimuat otomatis oleh koneksi/conn.php, jadi semua halaman di dosen/, pegawai/
 * dan penilai/ terlindungi tanpa mengubah satu per satu. Halaman login memuatnya
 * langsung (include_once "../koneksi/guard.php").
 *
 * Yang dikerjakan:
 *  1. Session aman (HttpOnly, SameSite, strict mode) + batas waktu tidak aktif.
 *  2. Wajib login sesuai peran; NIP diambil dari session, bukan dari alamat (?nip_dosen=).
 *  3. Validasi parameter GET (hanya parameter yang dikenal, format ketat) + cek
 *     kepemilikan pengajuan/berkas (dosen hanya miliknya, penilai hanya yang ditugaskan).
 *  4. File *_code.php dan *_control.php hanya menerima POST + token CSRF.
 *  5. Token CSRF disisipkan otomatis ke semua <form method="post">.
 *  6. Pesan kilat (flash) yang tampil sebagai toast, header keamanan, halaman galat ramah.
 *
 * Kompatibel PHP 7.3+.
 */

if (defined('NX_GUARD_LOADED')) {
	return;
}
define('NX_GUARD_LOADED', true);

/* ------------------------------------------------------------------ util */

if (!function_exists('nx_e')) {
	function nx_e($s)
	{
		return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
	}
}

/* Nonce CSP per permintaan: hanya skrip inline bertanda nonce yang boleh jalan. */
function nx_nonce()
{
	static $n = null;
	if ($n === null) { $n = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='); }
	return $n;
}

/* Pengaturan institusi (tabel `pengaturan`). Gagal membaca? pakai nilai bawaan. */
function nx_pengaturan_bawaan()
{
	if (nx_tenant_multi() && nx_tenant_kode() === '') {
		return array('app' => 'SIPAK', 'institusi' => 'SIPAK Multi-Fakultas', 'unit' => 'SIPAK', 'logo' => 'assets/img/logo/FT.png', 'pimpinan_jabatan' => 'Dekan', 'pimpinan_nama' => '');
	}
	return array('app' => 'SIPAK', 'institusi' => 'Fakultas Teknik UHAMKA', 'unit' => 'Fakultas Teknik', 'logo' => 'assets/img/logo/FT.png', 'pimpinan_jabatan' => 'Dekan', 'pimpinan_nama' => '');
}

function nx_pengaturan($kunci)
{
	static $semua = null;
	if ($semua === null) {
		$semua = nx_pengaturan_bawaan();
		if (!empty($GLOBALS['koneksi'])) {
			try {
				foreach ((array) $GLOBALS['koneksi']->GetAll('SELECT kunci, nilai FROM pengaturan') as $r) {
					if (array_key_exists($r[0], $semua) && trim((string) $r[1]) !== '') { $semua[$r[0]] = $r[1]; }
				}
			} catch (Exception $e) {
			}
		}
		if (!preg_match('#^assets/img/logo/[A-Za-z0-9._-]{1,60}\.(png|jpg)$#', $semua['logo'])) { $semua['logo'] = 'assets/img/logo/FT.png'; }
	}
	$b = nx_pengaturan_bawaan();
	return isset($semua[$kunci]) ? $semua[$kunci] : (isset($b[$kunci]) ? $b[$kunci] : '');
}

/* Alamat logo relatif terhadap halaman pemanggil ('' di akar, '../' di folder peran). Ditambah versi agar logo baru langsung tampil. */
function nx_logo($prefix = '')
{
	$p = nx_pengaturan('logo');
	$file = dirname(__DIR__) . '/' . $p;
	$v = is_file($file) ? '?v=' . filemtime($file) : '';
	return $prefix . $p . $v;
}

/* Jalur logo dari akar situs untuk CSS: dihitung dari lokasi skrip. */
function nx_brand_css()
{
	$script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '';
	$dir = dirname($script);
	$roles = nx_roles();
	$root = isset($roles[basename($dir)]) ? dirname($dir) : $dir;
	$root = rtrim($root === '.' || $root === '\\' ? '' : $root, '/');
	$url = $root . '/' . nx_logo('');
	$app = str_replace(array('\\', '"', "\n", "\r", '<', '>'), '', (string) nx_pengaturan('app'));
	$inst = str_replace(array('\\', '"', "\n", "\r", '<', '>'), '', (string) nx_pengaturan('institusi'));
	return '<style id="nx-brand">:root{--nx-logo:url("' . $url . '");--nx-app:"' . $app . '";--nx-inst:"' . $inst . '"}</style>';
}

function nx_roles()
{
	return array(
		'dosen'   => array('table' => 'dosen',   'nip' => 'nip_dosen',   'pass' => 'password_dosen',   'login' => 'dosen_login.php',   'home' => 'dosen_beranda.php'),
		'pegawai' => array('table' => 'pegawai', 'nip' => 'nip_pegawai', 'pass' => 'password_pegawai', 'login' => 'pegawai_login.php', 'home' => 'pegawai_beranda.php'),
		'penilai' => array('table' => 'penilai', 'nip' => 'nip_penilai', 'pass' => 'password_penilai', 'login' => 'penilai_login.php', 'home' => 'penilai_beranda.php'),
	);
}

function nx_db()
{
	if (empty($GLOBALS['koneksi'])) {
		throw new Exception('Koneksi database belum siap.');
	}
	return $GLOBALS['koneksi'];
}

function nx_session_boot()
{
	if (session_status() === PHP_SESSION_ACTIVE) {
		return;
	}
	$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
	session_name('SIPAKSESS');
	ini_set('session.use_strict_mode', '1');
	ini_set('session.use_only_cookies', '1');
	if (PHP_VERSION_ID >= 70300) {
		session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax'));
	} else {
		session_set_cookie_params(0, '/; samesite=Lax', '', $https, true);
	}
	session_start();
}

/* Pesan kilat: ditampilkan sekali sebagai toast di halaman berikutnya. */
function nx_flash($type, $msg)
{
	nx_session_boot();
	$_SESSION['nx_flash'] = array('type' => $type, 'msg' => $msg);
}

function nx_redirect($url)
{
	header('Location: ' . $url);
	exit;
}

function nx_csrf_token()
{
	nx_session_boot();
	if (empty($_SESSION['nx_csrf'])) {
		$_SESSION['nx_csrf'] = bin2hex(random_bytes(32));
	}
	return $_SESSION['nx_csrf'];
}

function nx_input($key, $default = '')
{
	return (isset($_POST[$key]) && is_string($_POST[$key])) ? trim($_POST[$key]) : $default;
}

/* Halaman galat bergaya Nexus (mandiri, tanpa berkas luar agar tetap tampil saat DB mati). */
function nx_abort($code, $title, $message, $hint = '')
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	if (!headers_sent()) {
		http_response_code($code);
		header('Content-Type: text/html; charset=utf-8');
		header('Cache-Control: no-store');
	}
	echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
		. '<title>' . nx_e($title) . ' · SIPAK</title><style>'
		. 'body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f3f4f9;font-family:"Plus Jakarta Sans",system-ui,-apple-system,Segoe UI,sans-serif;color:#1d1b3a}'
		. '.c{max-width:460px;margin:24px;padding:32px;background:#fff;border:1px solid #e4e5f0;border-radius:20px;box-shadow:0 1px 2px rgba(29,27,58,.04),0 12px 32px rgba(29,27,58,.08);animation:i .38s cubic-bezier(.23,1,.32,1) backwards}'
		. '@keyframes i{from{opacity:0;transform:translateY(8px) scale(.985)}}'
		. '.k{display:inline-block;padding:3px 10px;border-radius:99px;background:#eeebff;color:#5646e0;font-size:12px;font-weight:700;letter-spacing:.04em}'
		. 'h1{font-size:22px;margin:14px 0 8px}p{margin:0 0 10px;line-height:1.6;color:#4b4a6a}.h{font-size:13px;color:#6b6a8a}'
		. 'a{display:inline-block;margin-top:14px;padding:10px 18px;border-radius:10px;background:#5646e0;color:#fff;text-decoration:none;font-weight:600;transition:transform .16s cubic-bezier(.23,1,.32,1)}a:active{transform:scale(.97)}'
		. '@media(prefers-reduced-motion:reduce){.c{animation:none}}'
		. '</style></head><body><div class="c"><span class="k">' . (int) $code . '</span><h1>' . nx_e($title) . '</h1><p>' . nx_e($message) . '</p>'
		. ($hint !== '' ? '<p class="h">' . nx_e($hint) . '</p>' : '')
		. '<a href="' . nx_e(isset($_SERVER['HTTP_REFERER']) && preg_match('#^https?://[^/]+/#', (string) $_SERVER['HTTP_REFERER']) && isset($_SERVER['HTTP_HOST']) && parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST) === preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_REFERER'] : '../index.php') . '">Kembali</a></div></body></html>';
	exit;
}

/* Galat tak tertangani → halaman ramah; detail teknis hanya ke log server. */
function nx_exception_handler($e)
{
	error_log('[SIPAK] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
	$msg = $e->getMessage();
	$hint = '';
	if (stripos($msg, "doesn't exist") !== false || stripos($msg, 'Unknown database') !== false) {
		$hint = 'Tabel atau database belum ada. Impor berkas sipak.sql ke database "sipak" lewat phpMyAdmin.';
	} elseif (stripos($msg, 'Connection refused') !== false || stripos($msg, 'Access denied') !== false || stripos($msg, 'No such file') !== false) {
		$hint = 'Pastikan MySQL di XAMPP sudah dinyalakan, lalu periksa pengaturan di koneksi/conn.php.';
	}
	nx_abort(500, 'Terjadi kesalahan', 'Permintaan tidak dapat diproses saat ini. Coba lagi sebentar lagi.', $hint);
}

/* ------------------------------------------------------ bantu aksi/validasi */

/* Alihkan dengan pesan: sukses atau galat (tampil sebagai toast di halaman tujuan). */
function nx_done($url, $type, $msg)
{
	nx_flash($type, $msg);
	nx_redirect($url);
}

/* Teks bebas: dipangkas dan dibatasi panjangnya. Penyaringan HTML dilakukan saat ditampilkan (nx_e). */
function nx_text($key, $max = 200)
{
	$v = nx_input($key);
	return function_exists('mb_substr') ? mb_substr($v, 0, $max, 'UTF-8') : substr($v, 0, $max);
}

/* Tautan bukti: tambahkan https:// bila tidak ada skema; kosong jika tidak valid. */
function nx_clean_link($s)
{
	$s = trim((string) $s);
	if ($s === '' || strlen($s) > 500 || preg_match('/\s/', $s)) {
		return '';
	}
	if (!preg_match('#^https?://#i', $s)) {
		$s = 'https://' . $s;
	}
	return filter_var($s, FILTER_VALIDATE_URL) ? $s : '';
}

function nx_valid_nip($s)
{
	return (bool) preg_match('/^[0-9]{8,18}$/', (string) $s);
}

function nx_valid_phone($s)
{
	return (bool) preg_match('/^[0-9+()\-\s]{5,20}$/', (string) $s);
}

/* Baca satu angka dari POST; null bila bukan angka. */
function nx_number($key)
{
	$v = isset($_POST[$key]) && is_string($_POST[$key]) ? str_replace(',', '.', trim($_POST[$key])) : '';
	return (is_numeric($v)) ? (float) $v : null;
}

/* ------------------------------------------------------- kata sandi/skema */

function nx_hash_password($plain)
{
	return password_hash($plain, PASSWORD_DEFAULT);
}

function nx_is_hashed($stored)
{
	$i = password_get_info((string) $stored);
	return !empty($i['algo']);
}

function nx_password_ok($plain, $stored)
{
	$stored = (string) $stored;
	if (nx_is_hashed($stored)) {
		return password_verify($plain, $stored);
	}
	return $stored !== '' && hash_equals($stored, (string) $plain);   // sisa data lama (teks biasa)
}

/*
 * Migrasi sekali jalan, aman diulang: lebarkan kolom password lalu hash semua
 * password yang masih teks biasa. Dipanggil saat proses login.
 */
function nx_ensure_schema()
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	$db = nx_db();
	try {
		$rows = $db->GetAll("SELECT TABLE_NAME, COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IN ('password_dosen','password_pegawai','password_penilai')");
		foreach ((array) $rows as $r) {
			if ((int) $r[2] < 255) {
				$db->Execute('ALTER TABLE `' . $r[0] . '` MODIFY `' . $r[1] . '` VARCHAR(255) NOT NULL');
			}
		}
		foreach (nx_roles() as $cfg) {
			if (!(int) $db->GetOne('SELECT COUNT(*) FROM `' . $cfg['table'] . '` WHERE `' . $cfg['pass'] . "` NOT LIKE '$%'")) {
				continue;   // semua sudah ter-hash
			}
			$list = $db->GetAll('SELECT `' . $cfg['nip'] . '`, `' . $cfg['pass'] . '` FROM `' . $cfg['table'] . '`');
			foreach ((array) $list as $row) {
				if (!nx_is_hashed($row[1])) {
					$db->Execute('UPDATE `' . $cfg['table'] . '` SET `' . $cfg['pass'] . '` = ? WHERE `' . $cfg['nip'] . '` = ?', array(nx_hash_password($row[1]), $row[0]));
				}
			}
		}
	} catch (Exception $e) {
		error_log('[SIPAK] migrasi skema dilewati: ' . $e->getMessage());
	}
	nx_ensure_schema_fase1($db);
	nx_ensure_schema_fase2($db);
	nx_ensure_schema_fase3($db);
}

/* Fase 1: kolom data dosen, tabel publikasi, dan tabel aturan jabatan. Idempoten; boleh dijalankan berulang. */
function nx_ensure_schema_fase1($db)
{
	try {
		$have = array();
		foreach ((array) $db->GetAll("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dosen'") as $r) {
			$have[$r[0]] = true;
		}
		$cols = array(
			'pendidikan_terakhir'    => 'VARCHAR(10) NULL',
			'status_kepegawaian'     => 'VARCHAR(10) NULL',
			'tmt_dosen_tetap'        => 'DATE NULL',
			'ak_kumulatif'           => 'DOUBLE NOT NULL DEFAULT 0',
			'ak_penelitian_kumulatif' => 'DOUBLE NOT NULL DEFAULT 0',
			'sertifikat_pendidik'    => 'TINYINT(1) NOT NULL DEFAULT 0',
			'skp_baik'               => 'TINYINT(1) NOT NULL DEFAULT 0',
			'uji_kompetensi'         => 'TINYINT(1) NOT NULL DEFAULT 0',
		);
		foreach ($cols as $c => $def) {
			if (!isset($have[$c])) {
				$db->Execute('ALTER TABLE `dosen` ADD COLUMN `' . $c . '` ' . $def);
			}
		}
		$db->Execute("CREATE TABLE IF NOT EXISTS `publikasi` (
			`id_publikasi` INT(11) NOT NULL AUTO_INCREMENT,
			`id_pengajuan` INT(11) NOT NULL,
			`judul` VARCHAR(255) NOT NULL,
			`jenis` VARCHAR(30) NOT NULL,
			`peringkat` VARCHAR(40) NOT NULL,
			`peran` VARCHAR(30) NOT NULL,
			`tautan` TEXT NOT NULL,
			PRIMARY KEY (`id_publikasi`),
			KEY `idx_publikasi_pengajuan` (`id_pengajuan`),
			CONSTRAINT `fk_publikasi_pengajuan` FOREIGN KEY (`id_pengajuan`) REFERENCES `pengajuan` (`id_pengajuan`) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$db->Execute("CREATE TABLE IF NOT EXISTS `aturan_jabatan` (
			`jenjang` VARCHAR(20) NOT NULL,
			`min_tahun_jabatan` INT(11) NOT NULL DEFAULT 0,
			`min_tahun_dosen_tetap` INT(11) NOT NULL DEFAULT 0,
			`pendidikan_min` VARCHAR(10) NULL,
			`jumlah_publikasi` INT(11) NOT NULL DEFAULT 0,
			`wajib_publikasi` TINYINT(1) NOT NULL DEFAULT 1,
			`sumber` VARCHAR(160) NOT NULL DEFAULT '',
			`terverifikasi` TINYINT(1) NOT NULL DEFAULT 0,
			PRIMARY KEY (`jenjang`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		if (!(int) $db->GetOne('SELECT COUNT(*) FROM `aturan_jabatan`')) {
			$src = 'Kepmendiktisaintek 39/M/KEP/2026, II.D.1 dan Tabel 4-6';
			$db->Execute('INSERT INTO `aturan_jabatan` (jenjang, min_tahun_jabatan, min_tahun_dosen_tetap, pendidikan_min, jumlah_publikasi, wajib_publikasi, sumber, terverifikasi) VALUES (?,?,?,?,?,?,?,?)', array('Lektor', 2, 0, null, 1, 1, $src . ' (syarat pendidikan belum ditemukan di juknis)', 1));
			$db->Execute('INSERT INTO `aturan_jabatan` (jenjang, min_tahun_jabatan, min_tahun_dosen_tetap, pendidikan_min, jumlah_publikasi, wajib_publikasi, sumber, terverifikasi) VALUES (?,?,?,?,?,?,?,?)', array('Lektor Kepala', 2, 0, null, 1, 1, $src . ' (syarat pendidikan belum ditemukan di juknis)', 1));
			$db->Execute('INSERT INTO `aturan_jabatan` (jenjang, min_tahun_jabatan, min_tahun_dosen_tetap, pendidikan_min, jumlah_publikasi, wajib_publikasi, sumber, terverifikasi) VALUES (?,?,?,?,?,?,?,?)', array('Profesor', 0, 10, 'S3', 2, 1, $src, 1));
		}
		// Rubrik: kolom aktif/versi, pembagian penulis di berkas, dan rubrik penelitian juknis 2026.
		$rc = array();
		foreach ((array) $db->GetAll("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rubrik'") as $r) { $rc[$r[0]] = true; }
		if (!isset($rc['aktif'])) { $db->Execute("ALTER TABLE `rubrik` ADD COLUMN `aktif` TINYINT(1) NOT NULL DEFAULT 1"); }
		if (!isset($rc['versi'])) { $db->Execute("ALTER TABLE `rubrik` ADD COLUMN `versi` VARCHAR(40) NOT NULL DEFAULT 'PAK lama'"); }
		$bc = array();
		foreach ((array) $db->GetAll("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'berkas_pak'") as $r) { $bc[$r[0]] = true; }
		if (!isset($bc['persen_bagian'])) { $db->Execute("ALTER TABLE `berkas_pak` ADD COLUMN `persen_bagian` DECIMAL(5,2) NOT NULL DEFAULT 100"); }
		if (!(int) $db->GetOne("SELECT COUNT(*) FROM `rubrik` WHERE versi = 'Juknis 39/2026'")) {
			require_once dirname(__DIR__) . '/include/nx_rubrik_2026.php';
			foreach (nx_rubrik_2026() as $r) {
				$db->Execute("INSERT INTO `rubrik` (kode_rubrik, aspek_rubrik, kegiatan_rubrik, poin_rubrik, aktif, versi) VALUES (?, 'Penelitian', ?, ?, 1, 'Juknis 39/2026')", array($r[0], $r[1], $r[2]));
			}
			$db->Execute("UPDATE `rubrik` SET aktif = 0 WHERE kode_rubrik BETWEEN 49 AND 103");
		}
	} catch (Exception $e) {
		error_log('[SIPAK] migrasi fase 1 dilewati: ' . $e->getMessage());
	}
}

/* ---------------------------------------------------------- batas percobaan */

function nx_throttle_file($role, $nip)
{
	return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sipak_lg_' . sha1(nx_tenant_kode() . '|' . $role . '|' . strtolower($nip) . '|' . (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''));
}

/* Mengembalikan sisa detik jika diblokir, 0 jika boleh mencoba. */
function nx_throttle_wait($role, $nip)
{
	$f = nx_throttle_file($role, $nip);
	if (!is_file($f)) {
		return 0;
	}
	$d = json_decode((string) @file_get_contents($f), true);
	if (!is_array($d)) {
		return 0;
	}
	$left = 600 - (time() - (int) $d['t']);
	return ((int) $d['n'] >= 5 && $left > 0) ? $left : 0;
}

function nx_throttle_fail($role, $nip)
{
	$f = nx_throttle_file($role, $nip);
	$d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
	$n = (is_array($d) && time() - (int) $d['t'] < 600) ? (int) $d['n'] + 1 : 1;
	@file_put_contents($f, json_encode(array('n' => $n, 't' => time())), LOCK_EX);
}

function nx_throttle_clear($role, $nip)
{
	@unlink(nx_throttle_file($role, $nip));
}

/* ------------------------------------------------------- penyisipan output */

function nx_output_filter($html)
{
	if (stripos($html, '</body>') === false && stripos($html, '<form') === false) {
		return $html;
	}
	$tok = nx_e(nx_csrf_token());
	$html = preg_replace('/(<form\b[^>]*\bmethod\s*=\s*["\']?post["\']?[^>]*>)/i', '$1<input type="hidden" name="_csrf" value="' . $tok . '">', $html);
	$html = preg_replace('/<head\b[^>]*>/i', '$0<meta name="csrf-token" content="' . $tok . '">' . nx_brand_css(), $html, 1);
	if (!empty($_SESSION['nx_flash']) && is_array($_SESSION['nx_flash'])) {
		$f = $_SESSION['nx_flash'];
		unset($_SESSION['nx_flash']);
		$el = '<div id="nx-flash" hidden data-type="' . nx_e($f['type']) . '" data-msg="' . nx_e($f['msg']) . '"></div>';
		if (stripos($html, '</body>') !== false) {
			$html = preg_replace('/<\/body>/i', $el . '</body>', $html, 1);
		} else {
			$html .= $el;
		}
	}
	return $html;
}

/* --------------------------------------------------------------- penjaga */

function nx_guard_run()
{
	static $ran = false;
	if ($ran) {
		return;
	}
	$ran = true;

	$script = isset($_SERVER['SCRIPT_FILENAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME']) : '';
	$dir  = basename(dirname($script));
	$base = basename($script);
	$roles = nx_roles();

	nx_session_boot();
	if (!headers_sent()) {
		header('X-Frame-Options: SAMEORIGIN');
		header('X-Content-Type-Options: nosniff');
		header('Referrer-Policy: same-origin');
		header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
		header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . nx_nonce() . "'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
	}
	ob_start('nx_output_filter');

	/* Zona waktu seragam (WIB) untuk PHP dan MySQL agar jam riwayat dan jam cetak sama. */
	date_default_timezone_set('Asia/Jakarta');
	if (!empty($GLOBALS['koneksi'])) {
		try {
			$GLOBALS['koneksi']->Execute("SET time_zone = '+07:00'");
		} catch (Exception $e) {
		}
	}

	if (!isset($roles[$dir])) {
		return;   // halaman publik di luar folder peran (index, about, register)
	}
	$role = $dir;
	$cfg  = $roles[$role];
	$public = (bool) preg_match('/_(login|login_gagal|login_code|logout)\.php$/', $base);

	if (!headers_sent()) {
		header('Cache-Control: no-store, no-cache, must-revalidate');
		header('Pragma: no-cache');
	}

	/* Metode: aksi tulis hanya lewat POST. */
	$readOnly = array('pegawai_penilai_input_control.php');
	$isAction = (bool) preg_match('/(_code|_control|_hapus|_submit_nilai[12])\.php$/', $base) && !in_array($base, $readOnly, true);
	if ($isAction && $_SERVER['REQUEST_METHOD'] !== 'POST') {
		if (preg_match('/_login_code\.php$/', $base)) {
			nx_redirect($cfg['login']);
		}
		nx_abort(405, 'Metode tidak diizinkan', 'Aksi ini hanya dapat dijalankan dari tombol di dalam aplikasi.');
	}
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		$sent = isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : '';
		if (empty($_SESSION['nx_csrf']) || !hash_equals($_SESSION['nx_csrf'], $sent)) {
			nx_abort(419, 'Formulir kedaluwarsa', 'Sesi formulir sudah tidak berlaku. Muat ulang halaman, lalu coba lagi.');
		}
	}

	if ($public) {
		// Sudah login? Langsung ke beranda saat membuka halaman login.
		if (preg_match('/_login\.php$/', $base) && !empty($_SESSION['role']) && $_SESSION['role'] === $role && !empty($_SESSION['nip'])) {
			nx_redirect($cfg['home'] . '?' . $cfg['nip'] . '=' . rawurlencode($_SESSION['nip']));
		}
		return;
	}

	/* Wajib login sesuai peran. */
	$ok = !empty($_SESSION['role']) && $_SESSION['role'] === $role && !empty($_SESSION['nip']);
	if ($ok && nx_tenant_multi() && (empty($_SESSION['nx_fak']) || $_SESSION['nx_fak'] !== nx_tenant_kode())) {
		$ok = false;   // sesi harus terikat ke fakultas yang sedang dilayani (v2)
	}
	if ($ok) {
		$now = time();
		if ($now - (isset($_SESSION['last']) ? (int) $_SESSION['last'] : $now) > 7200 || $now - (isset($_SESSION['login_at']) ? (int) $_SESSION['login_at'] : $now) > 28800) {
			$ok = false;
			$msg = 'Sesi Anda berakhir karena tidak aktif. Silakan masuk lagi.';
		} else {
			$_SESSION['last'] = $now;
		}
	}
	if (!$ok) {
		if (!isset($msg)) {
			$msg = 'Silakan masuk terlebih dahulu.';
		}
		if (!empty($_SESSION['role']) && $_SESSION['role'] === $role) {
			unset($_SESSION['role'], $_SESSION['nip'], $_SESSION['nx_fak'], $_SESSION['login_at'], $_SESSION['last']);   // sesi peran ini kedaluwarsa
		}
		nx_flash('info', $msg);
		nx_redirect($cfg['login']);
	}
	$me = $_SESSION['nip'];

	/* Parameter GET: hanya yang dikenal, dengan format ketat. */
	$rules = array(
		'id_pengajuan' => '/^[0-9]{1,10}$/',
		'id_berkas'    => '/^[0-9]{1,10}$/',
		'id_publikasi' => '/^[0-9]{1,10}$/',
		'kode_rubrik'  => '/^[0-9]{1,10}$/',
		'id_kum'       => '/^[0-9]{1,10}$/',
		'status'       => '/^[A-Z ]{1,20}$/',
		'dari'         => '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/',
		'sampai'       => '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/',
		'nip_dosen'    => '/^[0-9A-Za-z]{1,25}$/',
		'nip_pegawai'  => '/^[0-9A-Za-z]{1,25}$/',
		'nip_penilai'  => '/^[0-9A-Za-z]{1,25}$/',
	);
	foreach (array_keys($_GET) as $k) {
		if (!isset($rules[$k])) {
			unset($_GET[$k], $_REQUEST[$k]);
			continue;
		}
		if (!is_string($_GET[$k]) || !preg_match($rules[$k], $_GET[$k])) {
			nx_abort(400, 'Permintaan tidak valid', 'Parameter alamat tidak sesuai format yang diizinkan.');
		}
	}
	$_GET[$cfg['nip']] = $me;      // identitas selalu dari session
	$_REQUEST[$cfg['nip']] = $me;

	/* Kepemilikan data. */
	$db = nx_db();
	if (empty($_SESSION['nx_schema_f4'])) {      // sesi lama setelah pembaruan: pastikan skema fase 1-3 ada
		nx_ensure_schema_fase1($db);
		nx_ensure_schema_fase2($db);
		nx_ensure_schema_fase3($db);
		$_SESSION['nx_schema_f4'] = 1;
	}
	try {
		$db->Execute('SET @nx_actor = ?', array($role . ':' . $me));   // dibaca trigger untuk riwayat status
	} catch (Exception $e) {
	}

	/* Sandi sementara dari petugas: wajib diganti sebelum memakai halaman lain. */
	try {
		$cfgp = nx_roles();
		$wajib = (int) $db->GetOne('SELECT wajib_ganti_sandi FROM `' . $cfgp[$role]['table'] . '` WHERE `' . $cfgp[$role]['nip'] . '` = ?', array($me));
	} catch (Exception $e) {
		$wajib = 0;
	}
	if ($wajib === 1 && !in_array($base, array($role . '_ganti_sandi.php', $role . '_ganti_sandi_code.php', $role . '_logout.php'), true)) {
		nx_flash('info', 'Ganti kata sandi sementara Anda dulu sebelum melanjutkan.');
		nx_redirect($role . '_ganti_sandi.php');
	}
	if (isset($_GET['id_pengajuan'])) {
		$idp = $_GET['id_pengajuan'];
		if ($role === 'dosen') {
			$okp = $db->GetOne('SELECT 1 FROM pengajuan WHERE id_pengajuan = ? AND nip_dosen = ?', array($idp, $me));
		} elseif ($role === 'penilai') {
			$okp = $db->GetOne('SELECT 1 FROM pengajuan WHERE id_pengajuan = ? AND (nip_penilai_1 IN (?, ?) OR nip_penilai_2 IN (?, ?))', array($idp, $me, $me . 'V', $me, $me . 'V'));
		} else {
			$okp = $db->GetOne('SELECT 1 FROM pengajuan WHERE id_pengajuan = ?', array($idp));
		}
		if (!$okp) {
			nx_abort(403, 'Akses ditolak', 'Pengajuan ini tidak ditemukan atau bukan bagian dari akun Anda.');
		}
	}
	if (isset($_GET['id_publikasi'])) {
		$pb = $db->GetOne('SELECT id_pengajuan FROM publikasi WHERE id_publikasi = ?', array($_GET['id_publikasi']));
		if ($pb && (!isset($_GET['id_pengajuan']) || (string) $pb !== (string) $_GET['id_pengajuan'])) {
			nx_abort(403, 'Akses ditolak', 'Data publikasi ini bukan bagian dari pengajuan yang dibuka.');
		}
	}
	if (isset($_GET['id_berkas'])) {
		$b = $db->GetRow('SELECT b.id_pengajuan, p.nip_dosen, p.nip_penilai_1, p.nip_penilai_2 FROM berkas_pak b INNER JOIN pengajuan p ON p.id_pengajuan = b.id_pengajuan WHERE b.id_berkas = ?', array($_GET['id_berkas']));
		if ($b) {   // berkas yang belum ada (mis. saat membuat baru) dibiarkan lewat
			$mine = ($role === 'pegawai')
				|| ($role === 'dosen' && (string) $b[1] === (string) $me)
				|| ($role === 'penilai' && in_array((string) $me, array(rtrim((string) $b[2], 'V'), rtrim((string) $b[3], 'V')), true));
			$match = !isset($_GET['id_pengajuan']) || (string) $b[0] === (string) $_GET['id_pengajuan'];
			if (!$mine || !$match) {
				nx_abort(403, 'Akses ditolak', 'Berkas ini tidak ditemukan atau bukan bagian dari akun Anda.');
			}
		}
	}
}

/* Fase 2: riwayat status dan notifikasi, diisi otomatis oleh trigger database. Idempoten. */
function nx_ensure_schema_fase2($db)
{
	try {
		$baru = !(int) $db->GetOne("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_status'");
		$db->Execute("CREATE TABLE IF NOT EXISTS `riwayat_status` (
			`id_riwayat` BIGINT NOT NULL AUTO_INCREMENT,
			`id_pengajuan` INT(11) NOT NULL,
			`waktu` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
			`status_lama` VARCHAR(50) NULL,
			`status_baru` VARCHAR(50) NULL,
			`aktor` VARCHAR(60) NOT NULL DEFAULT 'sistem',
			`peristiwa` VARCHAR(30) NOT NULL DEFAULT 'status',
			`catatan` VARCHAR(255) NULL,
			PRIMARY KEY (`id_riwayat`),
			KEY `idx_riwayat_pengajuan` (`id_pengajuan`, `waktu`),
			CONSTRAINT `fk_riwayat_pengajuan` FOREIGN KEY (`id_pengajuan`) REFERENCES `pengajuan` (`id_pengajuan`) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$db->Execute("CREATE TABLE IF NOT EXISTS `notifikasi` (
			`id_notif` BIGINT NOT NULL AUTO_INCREMENT,
			`peran` VARCHAR(10) NOT NULL,
			`nip` VARCHAR(25) NOT NULL,
			`id_pengajuan` INT(11) NULL,
			`pesan` VARCHAR(255) NOT NULL,
			`dibaca` TINYINT(1) NOT NULL DEFAULT 0,
			`waktu` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (`id_notif`),
			KEY `idx_notif_user` (`peran`, `nip`, `dibaca`, `waktu`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		if ($baru) {
			$db->Execute("INSERT INTO `riwayat_status` (id_pengajuan, status_lama, status_baru, aktor, peristiwa, catatan) SELECT id_pengajuan, NULL, status_pengajuan, 'sistem', 'data_awal', 'Status saat fitur riwayat dipasang' FROM `pengajuan`");
		}
		$ada = array();
		foreach ((array) $db->GetAll("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = 'pengajuan'") as $r) { $ada[$r[0]] = true; }
		if (!isset($ada['nx_pengajuan_ai_v1'])) {
			$db->Execute("CREATE TRIGGER `nx_pengajuan_ai_v1` AFTER INSERT ON `pengajuan` FOR EACH ROW
				INSERT INTO `riwayat_status` (id_pengajuan, status_lama, status_baru, aktor, peristiwa) VALUES (NEW.id_pengajuan, NULL, NEW.status_pengajuan, COALESCE(@nx_actor, 'sistem'), 'dibuat')");
		}
		if (!isset($ada['nx_pengajuan_au_v1'])) {
			$notif_pegawai = function ($pesan) {
				return "INSERT INTO `notifikasi` (peran, nip, id_pengajuan, pesan) SELECT 'pegawai', nip_pegawai, NEW.id_pengajuan, " . $pesan . " FROM `pegawai`;";
			};
			$notif_dosen = function ($pesan) {
				return "INSERT INTO `notifikasi` (peran, nip, id_pengajuan, pesan) VALUES ('dosen', NEW.nip_dosen, NEW.id_pengajuan, " . $pesan . ");";
			};
			$pid = "CONCAT('Pengajuan #', NEW.id_pengajuan";
			$sql = "CREATE TRIGGER `nx_pengajuan_au_v1` AFTER UPDATE ON `pengajuan` FOR EACH ROW
			BEGIN
				DECLARE v_actor VARCHAR(60);
				DECLARE v_nama VARCHAR(60);
				DECLARE o1 VARCHAR(25); DECLARE n1 VARCHAR(25); DECLARE o2 VARCHAR(25); DECLARE n2 VARCHAR(25);
				SET v_actor = COALESCE(@nx_actor, 'sistem');
				IF NOT (OLD.status_pengajuan <=> NEW.status_pengajuan) THEN
					INSERT INTO `riwayat_status` (id_pengajuan, status_lama, status_baru, aktor, peristiwa) VALUES (NEW.id_pengajuan, OLD.status_pengajuan, NEW.status_pengajuan, v_actor, 'status');
					SELECT nama_dosen INTO v_nama FROM `dosen` WHERE nip_dosen = NEW.nip_dosen LIMIT 1;
					IF NEW.status_pengajuan = 'TERKIRIM' THEN
						" . $notif_pegawai($pid . ", ' dari ', COALESCE(v_nama, 'dosen'), ' dikirim dan menunggu pemeriksaan.')") . "
					ELSEIF NEW.status_pengajuan = 'TELAH REVISI' THEN
						" . $notif_pegawai($pid . ", ' telah direvisi dosen dan perlu diperiksa ulang.')") . "
					ELSEIF NEW.status_pengajuan = 'PENILAIAN SELESAI' THEN
						" . $notif_pegawai($pid . ", ' selesai dinilai dan menunggu keputusan.')") . "
					ELSEIF NEW.status_pengajuan = 'BERKAS DITOLAK' THEN
						" . $notif_dosen($pid . ", ' dikembalikan: ada berkas yang perlu diperbaiki.')") . "
					ELSEIF NEW.status_pengajuan = 'BERKAS DITERIMA' THEN
						" . $notif_dosen($pid . ", ': berkas diterima dan masuk tahap penilaian.')") . "
					ELSEIF NEW.status_pengajuan = 'DITERIMA' THEN
						" . $notif_dosen($pid . ", ' diterima. Keputusan sudah terbit.')") . "
					ELSEIF NEW.status_pengajuan = 'DITOLAK' THEN
						" . $notif_dosen($pid . ", ' ditolak. Lihat keputusan di riwayat pengajuan.')") . "
					END IF;
				END IF;
				SET o1 = TRIM(TRAILING 'V' FROM OLD.nip_penilai_1); SET n1 = TRIM(TRAILING 'V' FROM NEW.nip_penilai_1);
				SET o2 = TRIM(TRAILING 'V' FROM OLD.nip_penilai_2); SET n2 = TRIM(TRAILING 'V' FROM NEW.nip_penilai_2);
				IF o1 <> n1 AND n1 <> '' THEN
					INSERT INTO `riwayat_status` (id_pengajuan, status_baru, aktor, peristiwa, catatan) VALUES (NEW.id_pengajuan, NEW.status_pengajuan, v_actor, 'penilai_ditugaskan', CONCAT('Penilai 1: ', n1));
					INSERT INTO `notifikasi` (peran, nip, id_pengajuan, pesan) VALUES ('penilai', n1, NEW.id_pengajuan, CONCAT('Anda ditugaskan menilai pengajuan #', NEW.id_pengajuan, ' sebagai penilai 1.'));
				END IF;
				IF o2 <> n2 AND n2 <> '' THEN
					INSERT INTO `riwayat_status` (id_pengajuan, status_baru, aktor, peristiwa, catatan) VALUES (NEW.id_pengajuan, NEW.status_pengajuan, v_actor, 'penilai_ditugaskan', CONCAT('Penilai 2: ', n2));
					INSERT INTO `notifikasi` (peran, nip, id_pengajuan, pesan) VALUES ('penilai', n2, NEW.id_pengajuan, CONCAT('Anda ditugaskan menilai pengajuan #', NEW.id_pengajuan, ' sebagai penilai 2.'));
				END IF;
				IF OLD.nip_penilai_1 <> NEW.nip_penilai_1 AND NEW.nip_penilai_1 = CONCAT(OLD.nip_penilai_1, 'V') THEN
					INSERT INTO `riwayat_status` (id_pengajuan, status_baru, aktor, peristiwa, catatan) VALUES (NEW.id_pengajuan, NEW.status_pengajuan, v_actor, 'penilai_selesai', 'Penilai 1 menyelesaikan penilaian');
				END IF;
				IF OLD.nip_penilai_2 <> NEW.nip_penilai_2 AND NEW.nip_penilai_2 = CONCAT(OLD.nip_penilai_2, 'V') THEN
					INSERT INTO `riwayat_status` (id_pengajuan, status_baru, aktor, peristiwa, catatan) VALUES (NEW.id_pengajuan, NEW.status_pengajuan, v_actor, 'penilai_selesai', 'Penilai 2 menyelesaikan penilaian');
				END IF;
			END";
			$db->Execute($sql);
		}
	} catch (Exception $e) {
		error_log('[SIPAK] migrasi fase 2 dilewati: ' . $e->getMessage());
	}
}

/* Fase 3: total poin dijaga trigger (bukan lagi UPDATE saat halaman dibuka) dan semua tabel utf8mb4. Idempoten. */
function nx_ensure_schema_fase3($db)
{
	try {
		foreach (array('dosen', 'pegawai', 'penilai') as $tb) {
			if (!(int) $db->GetOne("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$tb' AND COLUMN_NAME = 'wajib_ganti_sandi'")) {
				$db->Execute("ALTER TABLE `$tb` ADD COLUMN `wajib_ganti_sandi` TINYINT(1) NOT NULL DEFAULT 0");
			}
		}
		$db->Execute("CREATE TABLE IF NOT EXISTS `log_akun` (
			`id_log` BIGINT NOT NULL AUTO_INCREMENT,
			`waktu` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
			`aktor` VARCHAR(60) NOT NULL,
			`peran` VARCHAR(10) NOT NULL,
			`nip` VARCHAR(25) NOT NULL,
			`aksi` VARCHAR(30) NOT NULL,
			`catatan` VARCHAR(120) NULL,
			PRIMARY KEY (`id_log`), KEY `idx_log_waktu` (`waktu`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	} catch (Exception $e) {
		error_log('[SIPAK] kolom wajib_ganti_sandi dilewati: ' . $e->getMessage());
	}
	try {
		$db->Execute("CREATE TABLE IF NOT EXISTS `pengaturan` (`kunci` VARCHAR(40) NOT NULL, `nilai` TEXT NULL, PRIMARY KEY (`kunci`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	} catch (Exception $e) {
		error_log('[SIPAK] tabel pengaturan dilewati: ' . $e->getMessage());
	}
	try {
		$ada = array();
		foreach ((array) $db->GetAll("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = 'berkas_pak'") as $r) { $ada[$r[0]] = true; }
		$hitung = "UPDATE `pengajuan` SET total_pak_akhir = (SELECT COALESCE(SUM(poin_akhir), 0) FROM `berkas_pak` WHERE id_pengajuan = %s) WHERE id_pengajuan = %s";
		$daftar = array(
			'nx_berkas_ai_v1' => array('AFTER INSERT', 'NEW'),
			'nx_berkas_au_v1' => array('AFTER UPDATE', 'NEW'),
			'nx_berkas_ad_v1' => array('AFTER DELETE', 'OLD'),
		);
		foreach ($daftar as $nama => $def) {
			if (isset($ada[$nama])) { continue; }
			$ref = $def[1] . '.id_pengajuan';
			$db->Execute('CREATE TRIGGER `' . $nama . '` ' . $def[0] . ' ON `berkas_pak` FOR EACH ROW ' . sprintf($hitung, $ref, $ref));
		}
	} catch (Exception $e) {
		error_log('[SIPAK] trigger total poin dilewati: ' . $e->getMessage());
	}
	try {
		$lama = (array) $db->GetAll("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_COLLATION NOT LIKE 'utf8mb4%'");
		if ($lama) {
			/* Kunci asing pada kolom teks tidak bisa diubah charset-nya: catat, lepas, konversi, pasang kembali. */
			$fk = array();
			$rows = (array) $db->GetAll("SELECT k.CONSTRAINT_NAME, k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.UPDATE_RULE, r.DELETE_RULE
				FROM information_schema.KEY_COLUMN_USAGE k
				JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.TABLE_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
				JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA = k.TABLE_SCHEMA AND c.TABLE_NAME = k.TABLE_NAME AND c.COLUMN_NAME = k.COLUMN_NAME
				WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL AND c.DATA_TYPE IN ('char', 'varchar')
				ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION");
			foreach ($rows as $r) {
				$key = $r[1] . '|' . $r[0];
				if (!isset($fk[$key])) { $fk[$key] = array('t' => $r[1], 'n' => $r[0], 'rt' => $r[3], 'c' => array(), 'rc' => array(), 'u' => $r[5], 'd' => $r[6]); }
				$fk[$key]['c'][] = '`' . $r[2] . '`';
				$fk[$key]['rc'][] = '`' . $r[4] . '`';
			}
			$db->Execute('SET FOREIGN_KEY_CHECKS = 0');
			foreach ($fk as $f) {
				$db->Execute('ALTER TABLE `' . $f['t'] . '` DROP FOREIGN KEY `' . $f['n'] . '`');
			}
			foreach ($lama as $t) {
				try {
					$db->Execute('ALTER TABLE `' . str_replace('`', '', $t[0]) . '` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
				} catch (Exception $e) {
					error_log('[SIPAK] konversi utf8mb4 ' . $t[0] . ' dilewati: ' . $e->getMessage());
				}
			}
			foreach ($fk as $f) {
				try {
					$db->Execute('ALTER TABLE `' . $f['t'] . '` ADD CONSTRAINT `' . $f['n'] . '` FOREIGN KEY (' . implode(',', $f['c']) . ') REFERENCES `' . $f['rt'] . '` (' . implode(',', $f['rc']) . ') ON UPDATE ' . $f['u'] . ' ON DELETE ' . $f['d']);
				} catch (Exception $e) {
					error_log('[SIPAK] kunci asing ' . $f['n'] . ' gagal dipasang ulang: ' . $e->getMessage());
				}
			}
			$db->Execute('SET FOREIGN_KEY_CHECKS = 1');
		}
	} catch (Exception $e) {
		error_log('[SIPAK] konversi utf8mb4 dilewati: ' . $e->getMessage());
	}
}

set_exception_handler('nx_exception_handler');

/* Halaman login memuat berkas ini langsung; conn.php menjalankan penjaga setelah koneksi siap. */
if (!defined('NX_CONN_LOADING')) {
	nx_guard_run();
}
