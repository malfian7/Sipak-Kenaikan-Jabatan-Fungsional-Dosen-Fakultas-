<?php
error_reporting(0);
include_once("../koneksi/conn.php");
$nip_pegawai = $_GET['nip_pegawai'];
$select_pegawai = "SELECT * FROM pegawai WHERE nip_pegawai= '$nip_pegawai'";
$rs_pegawai = $koneksi->Execute($select_pegawai);
if ($rs_pegawai->recordCount() > 0) {
	while (!$rs_pegawai->EOF) {
		$nama_pegawai = $rs_pegawai->fields[2];
		$rs_pegawai->MoveNext();
	}
}
$select_pengajuan = "SELECT pengajuan.id_pengajuan, pengajuan.tanggal_pengajuan, dosen.nama_dosen, pengajuan.jabatan_asal, pengajuan.jabatan_tujuan, pengajuan.total_pak_akhir FROM pengajuan INNER JOIN dosen ON pengajuan.nip_dosen=dosen.nip_dosen WHERE status_pengajuan='BERKAS DITERIMA'";
$rs_pengajuan = $koneksi->Execute($select_pengajuan);
if ($rs_pengajuan->recordCount() > 0) {
	while (!$rs_pengajuan->EOF) {
		$data_pengajuan[] = $rs_pengajuan->fields;
		$rs_pengajuan->MoveNext();
	}
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<meta name="description" content="">
	<meta name="author" content="">

	<link rel="manifest" href="site.webmanifest">
	<link rel="shortcut icon" type="image/x-icon" href="<?php echo nx_e(nx_logo('../')); ?>">

	<!-- css here -->
	<title>Sistem Informasi Kenaikan Jabatan Dosen</title>
	<link href="../asset/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
	<link href="../asset/css/simple-sidebar.css" rel="stylesheet">
	<link rel="stylesheet" type="text/css" href="../DataTables/assets/css/jquery.dataTables.min.css">
	<link href="../asset/vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
	<link href="../asset/vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
	<link href="../asset/css/nexus.css" rel="stylesheet">
</head>

<body>
	<div class="d-flex" id="wrapper">
		<?php include "../include/sidebar_pegawai_pengajuan.php" ?>
		<div id="page-content-wrapper">
			<?php include "../include/navbar_pegawai.php" ?>
			<div class="container-fluid">
				<h1></h1>
				<div class="card">
					<div class="card-header bg-primary text-light"><b>DATA PENGAJUAN</b><a class="btn btn-sm btn-light float-right nx-cetak-link" href="pegawai_ekspor_pengajuan.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>&amp;status=BERKAS%20DITERIMA"><i class="fas fa-file-csv" aria-hidden="true"></i> Ekspor tab ini (CSV)</a></div>
					<div class="card-body">
						<ul class="nav nav-tabs">
							<li class="nav-item">
								<a class="nav-link" href="pegawai_data_pengajuan.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>">BELUM DIPERIKSA</a>
							</li>
							<li class="nav-item">
								<a class="nav-link" href="pegawai_data_pengajuan_berkas_ditolak.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>">BERKAS DITOLAK</a>
							</li>
							<li class="nav-item">
								<a class="nav-link" href="pegawai_data_pengajuan_telah_revisi.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>">TELAH DIREVISI</a>
							</li>
							<li class="nav-item">
								<a class="nav-link active" href="pegawai_data_pengajuan_berkas_diterima.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>"><b>BERKAS DITERIMA</b></a>
							</li>
							<li class="nav-item">
								<a class="nav-link" href="pegawai_data_pengajuan_penilaian.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>">TELAH DINILAI</a>
							</li>
							<li class="nav-item">
								<a class="nav-link" href="pegawai_data_pengajuan_selesai.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>">SELESAI</a>
							</li>
						</ul>
						<h1></h1>
						<div class="table-responsive">
							<table class="table table-bordered" width="100%" cellspacing="0" id="example" class="display">
								<thead>
									<tr>
										<th>
											<center>ID</center>
										</th>
										<th>
											<center>Tanggal</center>
										</th>
										<th>
											<center>Nama</center>
										</th>
										<th>
											<center>Jabatan</center>
										</th>
										<th>
											<center>Jabatan Tujuan</center>
										</th>
										<th width="100">
											<center>Total PAK</center>
										</th>
										<th width="108">
											<center>Action</center>
										</th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ($data_pengajuan as $value_pengajuan) : ?>
										<tr>
											<td>
												<center><?php echo nx_e($value_pengajuan[0]); ?></center>
											</td>
											<td><?php echo nx_e($value_pengajuan[1]); ?></td>
											<td><?php echo nx_e($value_pengajuan[2]); ?></td>
											<td><?php echo nx_e($value_pengajuan[3]); ?></td>
											<td><?php echo nx_e($value_pengajuan[4]); ?></td>
											<td>
												<center><?php echo nx_e($value_pengajuan[5]); ?></center>
											</td>
											<td>
												<a href="pegawai_detail_berkas.php?nip_pegawai=<?php echo nx_e($nip_pegawai) ?>&id_pengajuan=<?php echo nx_e($value_pengajuan[0]); ?>" class="btn btn-success btn-sm text-light">Berkas</a>
												<a href="pegawai_detail_penilai.php?nip_pegawai=<?php echo nx_e($nip_pegawai) ?>&id_pengajuan=<?php echo nx_e($value_pengajuan[0]); ?>" class="btn btn-info btn-sm text-light">Penilai</a>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>


	<script src="../asset/vendor/jquery/jquery.min.js"></script>
	<script src="../asset/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
	<script type="text/javascript" language="javascript" src="../DataTables/assets/js/jquery.dataTables.min.js"></script>

	<script type="text/javascript" class="init" nonce="<?php echo nx_nonce(); ?>">
		$(document).ready(function() {
			$('#example').DataTable();
		});
	</script>
	<script nonce="<?php echo nx_nonce(); ?>">
		$("#menu-toggle").click(function(e) {
			e.preventDefault();
			$("#wrapper").toggleClass("toggled");
		});
	</script>
	<script src="../asset/js/nexus.js"></script>
</body>

</html>