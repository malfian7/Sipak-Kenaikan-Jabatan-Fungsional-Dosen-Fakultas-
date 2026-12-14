<?php
/* Halaman Kelola Akun (pegawai): daftar semua akun, reset sandi, log tindakan. */
include_once __DIR__ . "/nx_akun.php"; include_once __DIR__ . "/nx_riwayat.php";

function nx_akun_halaman_render($db, $nip_pegawai)
{
	$p = nx_akun_peran();
	$baru = isset($_SESSION['nx_sandi_baru']) ? $_SESSION['nx_sandi_baru'] : null;
	unset($_SESSION['nx_sandi_baru']);
	$q = 'nip_pegawai=' . rawurlencode($nip_pegawai);
	if (is_array($baru)) : ?>
<div class="nx-sandi" role="status">
	<div><b>Sandi sementara untuk <?php echo nx_e($baru['peran'] . ' ' . $baru['nama']); ?> (<?php echo nx_e($baru['nip']); ?>)</b><br><code><?php echo nx_e($baru['sandi']); ?></code></div>
	<button type="button" class="btn btn-sm btn-light" id="nx-salin-sandi" data-sandi="<?php echo nx_e($baru['sandi']); ?>"><i class="fas fa-copy" aria-hidden="true"></i> Salin</button>
	<p>Catat dan sampaikan sekarang; sandi ini tidak akan ditampilkan lagi. Akun diwajibkan membuat sandi baru saat masuk pertama kali.</p>
</div>
<script nonce="<?php echo nx_nonce(); ?>">document.getElementById("nx-salin-sandi").addEventListener("click",function(){var b=this,t=b.getAttribute("data-sandi");(navigator.clipboard?navigator.clipboard.writeText(t):Promise.reject()).then(function(){b.textContent="Tersalin"}).catch(function(){b.textContent="Salin manual"})});</script>
<?php endif; ?>
<div class="card">
	<div class="card-header bg-primary text-light"><b>KELOLA AKUN</b></div>
	<div class="card-body">
		<p class="text-muted" style="font-size:13px">Atur ulang kata sandi dosen, penilai, atau pegawai lain yang lupa sandi. Sistem membuat sandi sementara acak; pemilik akun wajib menggantinya saat masuk. Sandi akun sendiri diubah lewat menu Profil.</p>
		<div class="table-responsive">
			<table class="table table-bordered" width="100%" cellspacing="0" id="example" class="display">
				<thead><tr><th>Peran</th><th>NIP</th><th>Nama</th><th>Unit kerja</th><th>Status sandi</th><th width="120"><center>Action</center></th></tr></thead>
				<tbody>
<?php foreach ($p as $peran => $t) :
	$rows = (array) $db->GetAll('SELECT ' . $t[1] . ', ' . $t[2] . ', ' . $t[3] . ', wajib_ganti_sandi FROM ' . $t[0] . ' ORDER BY ' . $t[2]);
	foreach ($rows as $r) :
		$diri = ($peran === 'pegawai' && (string) $r[0] === (string) $nip_pegawai); ?>
					<tr>
						<td><?php echo nx_e($t[5]); ?></td>
						<td><?php echo nx_e($r[0]); ?></td>
						<td><?php echo nx_e($r[1]); ?></td>
						<td><?php echo nx_e($r[2]); ?></td>
						<td><?php echo $r[3] ? '<span class="nx-badge nx-badge--revisi">Sementara</span>' : '<span class="nx-badge nx-badge--lulus">Normal</span>'; ?></td>
						<td><center><?php if ($diri) : ?><span class="text-muted">Akun Anda</span><?php else : ?>
							<form action="pegawai_akun_reset_code.php?<?php echo nx_e($q); ?>" method="post" class="nx-inline-form"><input type="hidden" name="peran" value="<?php echo nx_e($peran); ?>"><input type="hidden" name="nip" value="<?php echo nx_e($r[0]); ?>">
								<button type="submit" class="btn btn-sm btn-primary" data-confirm-title="Atur ulang sandi?" data-confirm-text="Sandi lama <?php echo nx_e($r[1]); ?> tidak berlaku lagi dan sandi sementara dibuat." data-confirm-label="Atur ulang">Reset sandi</button>
							</form><?php endif; ?></center></td>
					</tr>
<?php endforeach; endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>
<?php
	$log = (array) $db->GetAll('SELECT waktu, aktor, peran, nip, aksi, catatan FROM log_akun ORDER BY id_log DESC LIMIT 10');
	?>
<h1></h1>
<div class="card">
	<div class="card-header bg-primary text-light"><b>TINDAKAN TERAKHIR</b></div>
	<div class="card-body">
<?php if (!$log) : ?><p class="text-muted">Belum ada tindakan akun.</p><?php else : ?>
		<ul class="nx-lst">
<?php foreach ($log as $l) : ?>
			<li><span><?php echo nx_e($l[4] === 'reset_sandi' ? 'Reset sandi' : ($l[4] === 'ganti_sandi' ? 'Sandi diganti pemilik' : $l[4])); ?> · <?php echo nx_e($l[2] . ' ' . $l[3]); ?><small>oleh <?php echo nx_e(nx_nama_aktor($db, $l[1])); ?></small></span><b style="font-weight:500;color:var(--tinta-3);font-size:12px"><?php echo nx_e(date('d/m/Y H:i', strtotime($l[0]))); ?></b></li>
<?php endforeach; ?>
		</ul>
<?php endif; ?>
	</div>
</div>
<?php
}
