<?php
/*
 * Pembuatan database SIPAK (tabel dasar, rubrik, admin pegawai pertama, pengaturan awal).
 * Dipakai oleh install.php dan oleh panel platform (tambah fakultas, SIPAK v2).
 *
 * $p: host, dbuser, dbpass, dbname, app, unit, institusi, nip, nama, pw, demo (bool)
 * Mengembalikan '' bila sukses, atau pesan galat (bahasa Indonesia). Tidak menulis config.
 */
function nx_pasang_database($root, $p)
{
	mysqli_report(MYSQLI_REPORT_OFF);
	$m = @new mysqli($p['host'], $p['dbuser'], $p['dbpass']);
	if (!$m || $m->connect_errno) { return 'Tidak bisa terhubung ke MySQL: ' . ($m ? $m->connect_error : 'gagal') . '. Periksa host, pengguna, dan kata sandi.'; }
	$m->set_charset('utf8mb4');
	if (!preg_match('/^[A-Za-z0-9_]{1,40}$/', $p['dbname'])) { return 'Nama database hanya boleh huruf, angka, dan garis bawah.'; }
	$dn = '`' . $p['dbname'] . '`';
	if (!$m->query("CREATE DATABASE IF NOT EXISTS $dn DEFAULT CHARACTER SET utf8mb4") || !$m->select_db($p['dbname'])) { return 'Database tidak bisa dibuat atau dipilih: ' . $m->error; }
	$ada = $m->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('pegawai','dosen','pengajuan')");
	if ($ada && (int) $ada->fetch_row()[0] > 0) { return 'Database "' . $p['dbname'] . '" sudah berisi tabel SIPAK. Pilih nama database lain atau kosongkan dulu.'; }
	$jalan = function ($file) use ($m, $root) {
		$sql = file_get_contents($root . '/install/' . $file);
		if ($sql === false || !$m->multi_query($sql)) { return $m->error ?: 'berkas ' . $file . ' tidak terbaca'; }
		do { if ($r = $m->store_result()) { $r->free(); } } while ($m->more_results() && $m->next_result());
		return $m->errno ? $m->error : '';
	};
	$er = $jalan('schema.sql'); if ($er !== '') { return 'Gagal membuat tabel: ' . $er; }
	if (!empty($p['demo']) && is_file($root . '/install/demo.sql')) {
		$er = $jalan('demo.sql'); if ($er !== '') { return 'Gagal memuat data contoh: ' . $er; }
		$h = password_hash('12345', PASSWORD_DEFAULT);
		foreach (array('dosen', 'pegawai', 'penilai') as $t) { $m->query("UPDATE `$t` SET `password_$t` = '" . $m->real_escape_string($h) . "'"); }
	}
	$er = nx_pasang_admin($m, $p); if ($er !== '') { return $er; }
	$ps = $m->prepare('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
	$p['logo'] = 'assets/img/logo/default.png';   // logo netral untuk pemasangan baru; ganti lewat menu Pengaturan
	foreach (array('app', 'institusi', 'unit', 'logo') as $k) { $v = (string) $p[$k]; $ps->bind_param('ss', $k, $v); $ps->execute(); }
	return '';
}

/* Membuat (atau memperbarui) akun admin pegawai dan pengaturan awal pada koneksi $m yang sudah memilih database. */
function nx_pasang_admin($m, $p)
{
	$st = $m->prepare('INSERT INTO pegawai (nip_pegawai, password_pegawai, nama_pegawai, unit_kerja_pegawai, alamat_pegawai, telepon_pegawai) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE password_pegawai = VALUES(password_pegawai), nama_pegawai = VALUES(nama_pegawai)');
	$hash = password_hash($p['pw'], PASSWORD_DEFAULT); $strip = '-';
	$st->bind_param('ssssss', $p['nip'], $hash, $p['nama'], $p['unit'], $strip, $strip);
	if (!$st->execute()) { return 'Gagal membuat akun admin: ' . $st->error; }
	return '';
}
