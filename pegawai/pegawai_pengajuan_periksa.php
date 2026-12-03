<?php
error_reporting(0);
include_once("../koneksi/conn.php");
$nip_pegawai 	= $_GET['nip_pegawai'];
$id_pengajuan 	= $_GET['id_pengajuan'];

$select_pegawai = "SELECT * FROM pegawai WHERE nip_pegawai= '$nip_pegawai'";
$rs_pegawai = $koneksi->Execute($select_pegawai);
if ($rs_pegawai->recordCount() > 0) {
	while (!$rs_pegawai->EOF) {
		$nama_pegawai = $rs_pegawai->fields[2];
		$rs_pegawai->MoveNext();
	}
}

$select_berkas = "SELECT berkas_pak.id_berkas, rubrik.aspek_rubrik, rubrik.kegiatan_rubrik, berkas_pak.bukti_berkas, berkas_pak.volume, berkas_pak.poin_akhir, berkas_pak.status_berkas, berkas_pak.id_berkas, berkas_pak.catatan_berkas FROM berkas_pak INNER JOIN rubrik ON berkas_pak.kode_rubrik=rubrik.kode_rubrik WHERE id_pengajuan='$id_pengajuan'";
$rs_berkas = $koneksi->Execute($select_berkas);
if ($rs_berkas->recordCount() > 0) {
	while (!$rs_berkas->EOF) {
		$data_berkas[] = $rs_berkas->fields;
		$rs_berkas->MoveNext();
	}
}

$select_poin = "SELECT SUM(poin_akhir) FROM berkas_pak WHERE id_pengajuan='$id_pengajuan'";
$rs_poin = $koneksi->Execute($select_poin);
if ($rs_poin->recordCount() > 0) {
	while (!$rs_poin->EOF) {
		$total_poin = $rs_poin->fields[0];
		$rs_poin->MoveNext();
	}
}

$total_poin = isset($total_poin) && is_numeric($total_poin) ? (float) $total_poin : 0;
// total_pak_akhir dijaga trigger database pada tabel berkas_pak (tidak ada tulis saat halaman dibuka)

$select_pengajuan = "SELECT pengajuan.tanggal_pengajuan, dosen.nip_dosen, dosen.nama_dosen, pengajuan.jabatan_asal, pengajuan.tanggal_sk, pengajuan.jabatan_tujuan, pengajuan.dokumen_pendukung, pengajuan.status_pengajuan, syarat_kum.total_pak, pengajuan.total_pak_akhir FROM pengajuan INNER JOIN syarat_kum ON pengajuan.id_kum=syarat_kum.id_kum INNER JOIN dosen ON pengajuan.nip_dosen=dosen.nip_dosen WHERE id_pengajuan='$id_pengajuan'";
$rs_pengajuan = $koneksi->Execute($select_pengajuan);
if ($rs_pengajuan->recordCount() > 0) {
	while (!$rs_pengajuan->EOF) {
		$tanggal_pengajuan	= $rs_pengajuan->fields[0];
		$nip_dosen			= $rs_pengajuan->fields[1];
		$nama_dosen			= $rs_pengajuan->fields[2];
		$jabatan_asal		= $rs_pengajuan->fields[3];
		$tanggal_sk			= $rs_pengajuan->fields[4];
		$jabatan_tujuan		= $rs_pengajuan->fields[5];
		$dokumen_pendukung	= $rs_pengajuan->fields[6];
		$status_pengajuan	= $rs_pengajuan->fields[7];
		$syarat_pak			= $rs_pengajuan->fields[8];
		$total_pak_akhir	= $rs_pengajuan->fields[9];
		$rs_pengajuan->MoveNext();
	}
}
include_once("../include/nx_kelayakan.php");
include_once("../include/nx_publikasi_card.php");
$nx_kl = nx_kelayakan($koneksi, $id_pengajuan);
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
	<link href="../asset/css/nexus.css" rel="stylesheet">
</head>

<body>
	<div class="d-flex" id="wrapper">
		<div class="bg-light border-right" id="sidebar-wrapper">
			<div class="sidebar-heading"><b>Main Menu</b></div>
			<div class="list-group list-group-flush">
				<a href="pegawai_beranda.php?nip_pegawai=<?php echo nx_e($nip_pegawai) ?>" class="list-group-item list-group-item-action bg-light">Beranda</a>
				<a href="pegawai_statistik.php?nip_pegawai=<?php echo nx_e($nip_pegawai) ?>" class="list-group-item list-group-item-action bg-light">Statistik</a>
				<a href="pegawai_data_penilai.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>" class="list-group-item list-group-item-action bg-light">Data Penilai</a>
				<a href="pegawai_data_pengajuan.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>" class="list-group-item list-group-item-action bg-info text-light">Data Pengajuan</a>
				<a href="pegawai_aturan.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>" class="list-group-item list-group-item-action bg-light">Aturan Jabatan</a>
				<a href="pegawai_akun.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>" class="list-group-item list-group-item-action bg-light">Kelola Akun</a>
				<a href="pegawai_pengaturan.php?nip_pegawai=<?php echo nx_e($nip_pegawai); ?>" class="list-group-item list-group-item-action bg-light">Pengaturan</a>
			</div>
		</div>
		<div id="page-content-wrapper">
			<?php include "../include/navbar_pegawai.php" ?>
			<div class="container-fluid">
				<h1></h1>
				<div class="card">
					<div class="card-header bg-primary text-light"><b>DATA PENGAJUAN</b></div>
					<div class="card-body">
						<div class="table-responsive">
							<table class="table table-sm table-borderless" width="100%" cellspacing="0">
								<tr>
									<td>Tanggal Pengajuan</td>
									<td><?php echo nx_e($tanggal_pengajuan); ?></td>
								</tr>
								<tr>
									<td>NIDN Dosen</td>
									<td><b><?php echo nx_e($nip_dosen); ?></b></td>
								</tr>
								<tr>
									<td>Nama Dosen</td>
									<td><?php echo nx_e($nama_dosen); ?></td>
								</tr>
								<tr>
									<td>Jabatan</td>
									<td><?php echo nx_e($jabatan_asal); ?></td>
								</tr>
								<tr>
									<td>Tanggal SK</td>
									<td><?php echo nx_e($tanggal_sk); ?></td>
								</tr>
								<tr>
									<td>Jabatan Tujuan</td>
									<td><?php echo nx_e($jabatan_tujuan); ?></td>
								</tr>
								<tr>
									<td>Dokumen Pendukung</td>
									<td><a target="_blank" href="<?php echo nx_e($dokumen_pendukung) ?>"><?php echo nx_e($dokumen_pendukung) ?></a></td>
								</tr>
								<tr>
									<td>Syarat PAK</td>
									<td><?php echo nx_e($syarat_pak); ?></td>
								</tr>
								<tr>
									<td>Total PAK</td>
									<td><?php echo nx_e($total_pak_akhir); ?></td>
								</tr>
							</table>
						</div>
					</div>
				</div>
				<h1></h1>
				<?php nx_kelayakan_panel($nx_kl, 'pegawai'); ?>
				<?php if ($nx_kl && $nx_kl['ganti_jenjang']) { nx_publikasi_card($koneksi, '', $id_pengajuan, $nx_kl['jenjang'], false); } ?>
				<?php include_once "../include/nx_riwayat.php"; nx_riwayat_panel($koneksi, $id_pengajuan); ?>
				<h1></h1>
				<div class="card">
					<div class="card-header bg-primary text-light"><b>DATA BERKAS</b></div>
					<div class="card-body">
						<div class="table-responsive">
							<table class="table table-bordered" width="100%" cellspacing="0" id="example" class="display">
								<thead>
									<tr>
										<th width="10">
											<center>No</center>
										</th>
										<th>
											<center>Aspek</center>
										</th>
										<th>
											<center>Kegiatan</center>
										</th>
										<th width="80">
											<center>Bukti</center>
										</th>
										<th width="55">
											<center>Volume</center>
										</th>
										<th width="55">
											<center>Poin</center>
										</th>
										<th>
											<center>Status</center>
										</th>
										<th width="90">
											<center>Action</center>
										</th>
								</thead>
								<tbody>
									<?php
									$count = 0;
									foreach ($data_berkas as $value_berkas) :
										$count++; ?>
										<tr>
											<td>
												<center><?php echo nx_e($count); ?></center>
											</td>
											<td><?php echo nx_e($value_berkas[1]); ?></td>
											<td><?php echo nx_e($value_berkas[2]); ?></td>
											<td><a target="_blank" href="<?php echo nx_e($value_berkas[3]); ?>">Lihat Berkas</a></td>
											<td>
												<center><?php echo nx_e($value_berkas[4]); ?></center>
											</td>
											<td>
												<center><?php echo nx_e($value_berkas[5]); ?></center>
											</td>
											<td>
												<center><b><?php echo nx_e($value_berkas[6]); ?></b></center>
											</td>
											<td>
												<!-- Button trigger modal -->
												<button type="button" class="btn btn-danger btn-sm" data-toggle="modal" data-target="#exampleModal-<?php echo nx_e($value_berkas[7]); ?>">
													Tolak
												</button>

												<!-- Modal -->
												<div class="modal" id="exampleModal-<?php echo nx_e($value_berkas[7]); ?>" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
													<div class="modal-dialog" role="document">
														<div class="modal-content">
															<div class="card-header bg-primary text-light">
																<b>MASUKKAN CATATAN BERKAS</b>
															</div>
															<div class="modal-body">
																<form action="pegawai_berkas_tolak_code.php?nip_pegawai=<?php echo nx_e($nip_pegawai) ?>&id_pengajuan=<?php echo nx_e($id_pengajuan) ?>&id_berkas=<?php echo nx_e($value_berkas[7]); ?>" method="POST">
																	<div class="form-group">
																		<div class="col-sm-12">
																			<textarea rows="3" class="form-control" name="catatan_berkas" placeholder="Catatan untuk berkas" required="required"><?php echo nx_e($value_berkas[8]); ?></textarea>
																		</div>
																	</div>
																	<input type="submit" name="simpan" value="Simpan" style="margin: 0 0 0 80%;" class="btn btn-success">
																</form>
															</div>
														</div>
													</div>
												</div>
												<form action="pegawai_berkas_valid_code.php?nip_pegawai=<?php echo nx_e($nip_pegawai) ?>&id_pengajuan=<?php echo nx_e($id_pengajuan) ?>&id_berkas=<?php echo nx_e($value_berkas[7]); ?>" method="post" class="nx-inline-form"><button type="submit" class="btn btn-sm btn-success">Valid</button></form>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<div class="table-responsive">
							<table class="table">
								<tr>
									<td width="700">
										<p><b>Total PAK</b></p>
									</td>
									<td width="50">
										<p><b><?php echo nx_e($total_pak_akhir); ?></b></p>
									</td>
									<td width="215">
										<center>
											<form action="pegawai_pengajuan_periksa_return_control.php?nip_pegawai=<?php echo nx_e($nip_pegawai) ?>&id_pengajuan=<?php echo nx_e($id_pengajuan); ?>" method="post" class="nx-inline-form"><button type="submit" class="btn btn-danger" data-confirm-title="Kembalikan ke dosen?" data-confirm-text="Pengajuan dikembalikan agar dosen memperbaiki berkas yang ditolak." data-confirm-label="Kembalikan" data-confirm-tone="danger">RETURN</button></form>
											<form action="pegawai_pengajuan_periksa_accept_control.php?nip_pegawai=<?php echo nx_e($nip_pegawai) ?>&id_pengajuan=<?php echo nx_e($id_pengajuan); ?>" method="post" class="nx-inline-form"><button type="submit" class="btn btn-primary" data-confirm-title="Terima berkas pengajuan?" data-confirm-text="Pastikan semua berkas sudah diperiksa. Lanjut ke penentuan penilai." data-confirm-label="Terima" data-confirm-tone="primary">ACCEPT</button></form>
										</center>
									</td>
								</tr>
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