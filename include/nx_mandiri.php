<?php
/* Kerangka halaman mandiri (di luar aplikasi utama): dipakai aktifkan_multi.php dan panel platform. Menuntut $nonce global. */
function nx_m_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function nx_m_halaman($judul, $isi, $kode = 200, $lebar = '640px')
{
	global $nonce;
	http_response_code($kode);
	echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . nx_m_e($judul) . '</title>';
	echo '<style nonce="' . nx_m_e($nonce) . '">:root{--w:' . $lebar . '}*{box-sizing:border-box}body{margin:0;min-height:100vh;background:#f3f4f9;color:#15172e;font:14px/1.55 "Segoe UI",system-ui,-apple-system,Arial,sans-serif;display:grid;place-items:start center;padding:32px 16px}.c{width:100%;max-width:var(--w,640px);background:#fff;border:1px solid rgba(21,23,46,.1);border-radius:18px;padding:28px 32px;box-shadow:0 18px 40px -12px rgba(21,23,46,.18)}h1{font-size:22px;margin:0 0 4px}.m{color:#4a4e69;margin:0 0 18px}h2{font-size:12px;letter-spacing:.1em;text-transform:uppercase;color:#3b2db0;margin:24px 0 8px}label{display:block;font-weight:600;margin:12px 0 4px}input[type=text],input[type=password]{width:100%;padding:10px 12px;border:1px solid rgba(21,23,46,.18);border-radius:10px;font:inherit}input:focus{outline:2px solid #5646e0;outline-offset:1px}small{color:#62667f;display:block;margin-top:3px}.row{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}@media(max-width:560px){.row{grid-template-columns:1fr}.c{padding:22px 18px}}ul.k{list-style:none;padding:0;margin:0}ul.k li{display:flex;justify-content:space-between;gap:12px;padding:5px 0;border-bottom:1px dotted #cfd2e2}.ok{color:#08724d;font-weight:600}.no{color:#b92a2f;font-weight:600}button{margin-top:22px;padding:12px 22px;border:0;border-radius:12px;background:#5646e0;color:#fff;font:inherit;font-weight:700;cursor:pointer}button:disabled{opacity:.5;cursor:not-allowed}.err{background:#fdeced;color:#b92a2f;border-radius:10px;padding:10px 14px;margin:0 0 14px}a.t{display:inline-block;margin-top:18px;padding:12px 22px;border-radius:12px;background:#5646e0;color:#fff;text-decoration:none;font-weight:700}.w{background:#fff3d9;color:#855000;border-radius:10px;padding:10px 14px;margin-top:14px}.chk{display:flex;gap:10px;align-items:flex-start;font-weight:500}.chk input{margin-top:4px}';
	echo 'h1 small{font-size:13px;font-weight:500;margin-left:6px}table.t{width:100%;border-collapse:collapse;font-size:13px}table.t th,table.t td{padding:8px 10px;border-bottom:1px solid #e3e5f0;text-align:left;vertical-align:top}table.t th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#5d6080}.mini{margin:0;padding:6px 12px;font-size:12px;border-radius:8px}.mini.n{background:#fff;color:#15172e;border:1px solid #cfd2e2}.dg{border:1px solid #e3e5f0;border-radius:12px;padding:6px 18px 18px;margin:16px 0}.dg summary{cursor:pointer;font-weight:700;padding:10px 0}.bdg{display:inline-block;padding:2px 9px;border-radius:99px;font-size:12px;font-weight:700}.bdg.on{background:#dff5ea;color:#08724d}.bdg.off{background:#eee;color:#555}.flash{padding:10px 14px;border-radius:10px;margin:14px 0;background:#e9f6ef;color:#08724d}.flash.e{background:#fdecec;color:#a11d1d}form.i{display:inline}';
	echo '</style></head><body><div class="c">' . $isi . '</div></body></html>';
	exit;
}
function nx_m_csp()
{
	global $nonce;
	$nonce = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
	header('X-Frame-Options: SAMEORIGIN'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('Cache-Control: no-store');
	header("Content-Security-Policy: default-src 'self'; style-src 'self' 'nonce-$nonce'; img-src 'self' data:; script-src 'self'; form-action 'self'; frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
}
