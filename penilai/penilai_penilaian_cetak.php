<?php
include_once("../koneksi/conn.php");
include_once("../include/nx_cetak.php");
nx_cetak_penilaian($koneksi, isset($_GET['id_pengajuan']) ? $_GET['id_pengajuan'] : '');
