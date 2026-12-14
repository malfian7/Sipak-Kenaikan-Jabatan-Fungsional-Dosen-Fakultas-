<?php
/* SIPAK v2: pilih fakultas sebelum masuk. Tanpa mode multi-fakultas halaman ini langsung ke beranda. */
define('NX_TENANT_FREE', true);
include_once __DIR__ . '/koneksi/conn.php';

$aktif = nx_tenant_aktif();
if (!nx_tenant_multi()) {
	header('Location: index.php');
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$sent = isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : '';
	if (empty($_SESSION['nx_csrf']) || !hash_equals($_SESSION['nx_csrf'], $sent)) {
		nx_abort(419, 'Formulir kedaluwarsa', 'Sesi formulir sudah tidak berlaku. Muat ulang halaman, lalu coba lagi.');
	}
	$f = isset($_POST['fakultas']) && is_string($_POST['fakultas']) ? $_POST['fakultas'] : '';
	if (!isset($aktif[$f])) {
		nx_flash('error', 'Fakultas tidak dikenal.');
		header('Location: pilih_fakultas.php');
		exit;
	}
	if (!empty($_SESSION['nx_fak']) && $_SESSION['nx_fak'] !== $f) {
		nx_tenant_lepas_login();      // berpindah fakultas = keluar dari fakultas sebelumnya
	}
	nx_tenant_cookie_set($f);
	header('Location: index.php');
	exit;
}
$domain_tetap = false;
$host = isset($_SERVER['HTTP_HOST']) ? strtolower(preg_replace('/:\d+$/', '', (string) $_SERVER['HTTP_HOST'])) : '';
foreach ($aktif as $v) { if ($v['domain'] !== '' && $host === strtolower($v['domain'])) { $domain_tetap = true; } }
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Pilih fakultas · SIPAK</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="asset/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="asset/vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="asset/css/nexus.css" rel="stylesheet">
    <link href="asset/css/nexus-landing.css" rel="stylesheet">
</head>
<body class="nx-site">
    <header class="nx-site-nav">
        <div class="nx-wrap">
            <span class="nx-site-brand"><span class="nx-role-ico" style="width:38px;height:38px"><i class="fas fa-university" aria-hidden="true"></i></span><span>SIPAK<small>Sistem Informasi Kenaikan Jabatan Dosen</small></span></span>
        </div>
    </header>
    <main>
        <section class="nx-section">
            <div class="nx-wrap">
                <div class="nx-section-head">
                    <span class="nx-kicker">Langkah pertama</span>
                    <h1 style="font-size:32px;margin:6px 0 8px">Pilih fakultas Anda</h1>
                    <p>Data tiap fakultas terpisah. Pilih fakultas tempat Anda terdaftar, lalu masuk sesuai peran.</p>
                </div>
                <?php if ($domain_tetap) : ?>
                <p class="nx-fak">Alamat ini sudah terhubung ke satu fakultas. <a href="index.php">Lanjut ke beranda</a>.</p>
                <?php endif; ?>
                <?php if (!$aktif) : ?>
                <p>Belum ada fakultas yang aktif. Hubungi pengelola aplikasi.</p>
                <?php else : ?>
                <div class="nx-roles">
                    <?php foreach ($aktif as $kode => $v) : ?>
                    <form method="post" action="pilih_fakultas.php" style="display:contents">
                        <input type="hidden" name="fakultas" value="<?php echo nx_e($kode); ?>">
                        <button type="submit" class="nx-role-card" style="text-align:left;cursor:pointer;font:inherit">
                            <span class="nx-role-ico"><i class="fas fa-university" aria-hidden="true"></i></span>
                            <h3><?php echo nx_e($v['nama']); ?></h3>
                            <p>Masuk ke ruang kerja <?php echo nx_e($v['nama']); ?>.</p>
                            <span class="nx-role-go">Pilih fakultas<i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                        </button>
                    </form>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </section>
    </main>
</body>
</html>
