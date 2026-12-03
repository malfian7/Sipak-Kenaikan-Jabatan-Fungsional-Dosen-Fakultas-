<?php
	include_once("../koneksi/conn.php");
	include_once("../include/nx_akun.php");
	$nip_pegawai = $_GET['nip_pegawai'];
	$balik = "pegawai_akun.php?nip_pegawai=" . rawurlencode($nip_pegawai);
	$peran = nx_input('peran'); $nip = nx_input('nip');
	$hasil = nx_akun_reset($koneksi, $nip_pegawai, $peran, $nip);
	if (is_string($hasil)) { nx_done($balik, 'error', $hasil); }
	$p = nx_akun_peran();
	$_SESSION['nx_sandi_baru'] = array('peran' => $p[$peran][5], 'nip' => $nip, 'nama' => $hasil[0], 'sandi' => $hasil[1]);
	nx_done($balik, 'success', 'Sandi sementara dibuat untuk ' . $hasil[0] . '.');
