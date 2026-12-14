<?php
	/*
	 * Koneksi database SIPAK.
	 * Pengaturan dibaca dari koneksi/config.php (dibuat otomatis oleh install.php).
	 * Tanpa berkas itu dipakai bawaan XAMPP: localhost, root, tanpa sandi, database "sipak".
	 */
	define('NX_CONN_LOADING', true);
	include_once __DIR__."/guard.php";
	include_once __DIR__."/adodb5/adodb.inc.php";

	$nx_cfg = array('host' => 'localhost', 'user' => 'root', 'pass' => '', 'name' => 'sipak');
	if (is_file(__DIR__ . '/config.php')) {
		$nx_baca = include __DIR__ . '/config.php';
		if (is_array($nx_baca)) { $nx_cfg = array_merge($nx_cfg, $nx_baca); }
	}

	/* v2 multi-fakultas: tentukan fakultas (database) untuk permintaan ini. Tanpa koneksi/fakultas.php tidak ada efeknya. */
	$nx_tenant = '';
	$nx_tanpa_db = false;
	if (nx_tenant_multi()) {
		nx_session_boot();
		$nx_tenant = nx_tenant_resolve();
		$GLOBALS['nx_tenant'] = $nx_tenant;
		if ($nx_tenant === '') {
			if (!defined('NX_TENANT_FREE') && !defined('NX_INSTALLER')) {
				$nx_skrip = isset($_SERVER['SCRIPT_FILENAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME']) : '';
				$nx_prefix = in_array(basename(dirname($nx_skrip)), array('dosen', 'pegawai', 'penilai'), true) ? '../' : '';
				header('Location: ' . $nx_prefix . 'pilih_fakultas.php');
				exit;
			}
			$nx_tanpa_db = true;      // halaman pilih fakultas: belum ada database yang dipakai
		} else {
			$nx_reg = nx_tenant_registry();
			foreach (array('host', 'user', 'pass') as $nx_k) {
				if (isset($nx_reg[$nx_tenant][$nx_k]) && $nx_reg[$nx_tenant][$nx_k] !== '') { $nx_cfg[$nx_k] = $nx_reg[$nx_tenant][$nx_k]; }
			}
			$nx_cfg['name'] = $nx_reg[$nx_tenant]['name'];
		}
	}

	$koneksi=NewADOConnection("mysqli");
	$nx_tersambung = false;
	try {
		if (!$nx_tanpa_db) {
			$nx_tersambung = @$koneksi->Connect($nx_cfg['host'], $nx_cfg['user'], $nx_cfg['pass'], $nx_cfg['name']);
		}
	} catch (Exception $e) {
		$nx_tersambung = false;
	}
	if ($nx_tanpa_db) {
		$koneksi = null;
	}
	if ($nx_tersambung && $koneksi) {
		$koneksi->Execute("SET NAMES utf8mb4");
	}

	/* Belum terpasang (tanpa config/lock dan database kosong atau tidak ada)? Arahkan ke installer. */
	if (!is_file(__DIR__ . '/config.php') && !is_file(__DIR__ . '/terpasang.lock') && !defined('NX_INSTALLER')) {
		$nx_sudah = false;
		if ($nx_tersambung) {
			try {
				$nx_sudah = (int) $koneksi->GetOne("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pegawai'") > 0;
			} catch (Exception $e) {
				$nx_sudah = false;
			}
		}
		if ($nx_sudah) {
			@file_put_contents(__DIR__ . '/terpasang.lock', date('c') . "\n");   // pasangan lama: tandai terpasang agar installer terkunci
		} elseif (is_file(dirname(__DIR__) . '/install.php')) {
			$nx_skrip = isset($_SERVER['SCRIPT_FILENAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME']) : '';
			$nx_prefix = in_array(basename(dirname($nx_skrip)), array('dosen', 'pegawai', 'penilai'), true) ? '../' : '';
			header('Location: ' . $nx_prefix . 'install.php');
			exit;
		}
	}

	global $koneksi;

	// Penjaga keamanan: login, otorisasi, CSRF (lihat koneksi/guard.php)
	nx_guard_run();

?>
