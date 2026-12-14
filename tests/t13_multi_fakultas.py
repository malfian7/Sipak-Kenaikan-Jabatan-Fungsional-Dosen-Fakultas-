import re, shutil, subprocess, time, requests
import os, sys
HERE = os.path.dirname(os.path.abspath(__file__))
exec(open(os.path.join(HERE, 'lib', 'prelude.py'), encoding='utf-8').read())
# SIPAK v2: mode multi-fakultas pada salinan terpisah (port sendiri, dua database uji)
B = os.environ.get('TES_BASE3', 'http://127.0.0.1:8097')
PORT3 = B.rsplit(':', 1)[1]
SRC = os.environ['TES_SRC']; DST = os.path.join(TMPD, 'sipak_tes_multi')
FA = DBN + '_fa'; FB = DBN + '_fb'
DOS = '195812311986031025'; PEG = '199905042019102001'
ADM_B = '198801012010011001'; PW_B = 'rahasiaB123'
def tulis_config():
    with open(DST + '/koneksi/config.php', 'w') as f:
        f.write("<?php return array('host'=>%r,'user'=>%r,'pass'=>%r,'name'=>%r);" % (os.environ.get('TES_HOST', '127.0.0.1'), os.environ.get('TES_USER', 'root'), os.environ.get('TES_PASS', ''), FA))
def inst(h):
    m = re.search(r'--nx-inst:"([^"]*)"', h); return m.group(1) if m else None
def R(s, path, **kw): return s.get(B + path, allow_redirects=False, **kw)
def loc(r): return r.headers.get('Location', '')
def plat_post(s, data, page='/platform/index.php'):
    t = tok(s.get(B + page, allow_redirects=False).text) or re.search(r'name="t" value="([^"]+)"', s.get(B + page).text).group(1)
    d = dict(data); d['t'] = t
    return s.post(B + page, data=d, allow_redirects=False)
def t_of(html):
    m = re.search(r'name="t" value="([^"]+)"', html); return m.group(1) if m else ''
def plat_act(s, data):
    h = s.get(B + '/platform/index.php').text; d = dict(data); d['t'] = t_of(h)
    r = s.post(B + '/platform/index.php', data=d, allow_redirects=False)
    return r, s.get(B + '/platform/index.php').text
def flash_text(html):
    m = re.search(r'class="flash[^"]*" role="status">([^<]*)<', html); return m.group(1) if m else ''

sql('drop database if exists ' + FA, None); sql('drop database if exists ' + FB, None)
sql('create database ' + FA + ' character set utf8mb4', None)
mysql_run(None, FA, open(os.path.join(HERE, 'fixture', 'sipak_awal.sql'), 'rb').read())
shutil.rmtree(DST, ignore_errors=True)
shutil.copytree(SRC, DST, ignore=shutil.ignore_patterns('terpasang.lock', 'config.php', 'logo-*', 'tests', 'fakultas.php', 'platform.php', 'aktifkan.ok', '.git'))
tulis_config()
env = dict(os.environ, TMP=TMPD, TEMP=TMPD, TMPDIR=TMPD)
srv = subprocess.Popen([os.environ.get('TES_PHP', 'php'), '-S', '127.0.0.1:' + PORT3, '-t', DST], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
time.sleep(1.2)
try:
    print('[A] aktivasi mode multi')
    r = requests.get(B + '/platform/index.php', allow_redirects=False); check('panel platform 404 sebelum aktivasi', r.status_code == 404, r.status_code)
    r = requests.get(B + '/pilih_fakultas.php', allow_redirects=False); check('pilih_fakultas mengarah ke beranda saat belum multi', r.status_code == 302 and 'index.php' in loc(r), r.status_code)
    r = requests.get(B + '/dosen/dosen_login.php', allow_redirects=False); check('mode satu fakultas tetap normal (login 200)', r.status_code == 200, r.status_code)
    sPre = requests.Session(); h0 = sPre.get(B + '/dosen/dosen_login.php').text
    r = sPre.post(B + '/dosen/dosen_login_code.php', data={'_csrf': tok(h0), 'nip_dosen': DOS, 'password_dosen': '12345'}, allow_redirects=False); check('login dosen sebelum aktivasi', 'dosen_beranda' in loc(r), loc(r))
    sa = requests.Session(); h = sa.get(B + '/aktifkan_multi.php').text
    check('aktivasi menuntut berkas aktifkan.ok', 'Buat dulu berkas kosong' in h and 'disabled' in h)
    base = {'t': t_of(h), 'pengguna': 'superadmin', 'kode': 'fa', 'nama': 'Fakultas Teknik Uji', 'pw': 'superrahasia1', 'pw2': 'superrahasia1'}
    r = sa.post(B + '/aktifkan_multi.php', data=base, allow_redirects=False); check('POST tanpa berkas izin ditolak', 'belum dibuat' in r.text and not os.path.exists(DST + '/koneksi/platform.php'))
    open(DST + '/koneksi/aktifkan.ok', 'w').close()
    h = sa.get(B + '/aktifkan_multi.php').text; base['t'] = t_of(h)
    r = sa.post(B + '/aktifkan_multi.php', data=dict(base, pw='pendek', pw2='pendek')); check('sandi super admin < 10 ditolak', 'minimal 10' in r.text)
    r = sa.post(B + '/aktifkan_multi.php', data=dict(base, pw2='beda123456')); check('konfirmasi beda ditolak', 'tidak sama' in r.text)
    r = sa.post(B + '/aktifkan_multi.php', data=dict(base, kode='A;DROP')); check('kode fakultas berbahaya ditolak', 'Kode fakultas' in r.text)
    r = sa.post(B + '/aktifkan_multi.php', data=dict(base, t='salah')); check('token salah ditolak', 'kedaluwarsa' in r.text)
    r = sa.post(B + '/aktifkan_multi.php', data=base); check('aktivasi sukses', 'Mode multi-fakultas aktif' in r.text, r.text[-300:])
    check('fakultas.php + platform.php dibuat, izin dihapus', os.path.isfile(DST + '/koneksi/fakultas.php') and os.path.isfile(DST + '/koneksi/platform.php') and not os.path.exists(DST + '/koneksi/aktifkan.ok'))
    check('hash sandi super admin bukan teks polos', 'superrahasia1' not in open(DST + '/koneksi/platform.php').read())
    r = requests.get(B + '/aktifkan_multi.php', allow_redirects=False); check('halaman aktivasi terkunci (403)', r.status_code == 403, r.status_code)
    r = requests.post(B + '/aktifkan_multi.php', data=base, allow_redirects=False); check('POST aktivasi ulang ditolak (403)', r.status_code == 403)

    r = R(sPre, '/dosen/dosen_beranda.php?nip_dosen=x'); check('sesi lama (tanpa ikatan fakultas) ditolak setelah aktivasi', r.status_code == 302 and 'login' in loc(r), (r.status_code, loc(r)))
    print('[B] satu fakultas terdaftar: perilaku sama seperti biasa')
    sd = requests.Session(); r = sd.get(B + '/dosen/dosen_login.php'); check('login dosen tampil tanpa harus memilih', r.status_code == 200)
    r = sd.post(B + '/dosen/dosen_login_code.php', data={'_csrf': tok(r.text), 'nip_dosen': DOS, 'password_dosen': '12345'}, allow_redirects=False); check('login dosen berhasil', 'dosen_beranda' in loc(r), loc(r))
    r = R(sd, '/dosen/dosen_beranda.php?nip_dosen=x'); check('beranda dosen tampil', r.status_code == 200 and inst(r.text) is not None, r.status_code)
    INST_A = inst(r.text)

    print('[C] panel platform')
    sp = requests.Session(); r = sp.get(B + '/platform/index.php'); check('panel meminta login', 'Panel platform SIPAK' in r.text and 'name="pengguna"' in r.text)
    r, h = plat_act(sp, {'aksi': 'masuk', 'pengguna': 'superadmin', 'pw': 'salah-salah'}); check('login platform salah ditolak', 'salah' in flash_text(h) and 'Tambah fakultas baru' not in h)
    r = sp.post(B + '/platform/index.php', data={'aksi': 'masuk', 'pengguna': 'superadmin', 'pw': 'superrahasia1'}, allow_redirects=False); check('POST login tanpa token ditolak', 'Tambah fakultas baru' not in sp.get(B + '/platform/index.php').text)
    r, h = plat_act(sp, {'aksi': 'masuk', 'pengguna': 'superadmin', 'pw': 'superrahasia1'}); check('login platform benar', 'Tambah fakultas baru' in h and 'Fakultas Teknik Uji' in h and 'v2.0.0' in h)
    r = requests.post(B + '/platform/index.php', data={'aksi': 'tambah'}, allow_redirects=False); check('aksi platform tanpa sesi ditolak', r.status_code == 302)
    for i in range(6): plat_act(requests.Session(), {'aksi': 'masuk', 'pengguna': 'superadmin', 'pw': 'x' + str(i)})
    r, h = plat_act(requests.Session(), {'aksi': 'masuk', 'pengguna': 'superadmin', 'pw': 'superrahasia1'}); check('platform: pembatasan percobaan masuk', 'Terlalu banyak' in h and 'Tambah fakultas baru' not in h)
    for f in __import__('glob').glob(os.path.join(TMPD, 'sipak_pl_*')): os.remove(f)
    newf = {'aksi': 'tambah', 'kode': 'fb', 'nama': 'Fakultas Hukum Uji', 'domain': '', 'dbname': FB, 'nip': ADM_B, 'nama_admin': 'Admin Hukum', 'pw': PW_B}
    for bd, msg in [(dict(newf, kode='FB x'), 'Kode fakultas'), (dict(newf, kode='fa'), 'sudah dipakai'), (dict(newf, nama='<b>'), 'Nama fakultas'), (dict(newf, pw='pendek'), 'minimal 8'), (dict(newf, nip='1'), 'NIP admin'), (dict(newf, dbname='x;drop'), 'Nama database'), (dict(newf, domain='bukan domain!'), 'Domain tidak valid')]:
        r, h = plat_act(sp, bd); check('tambah fakultas ditolak: ' + msg, msg in flash_text(h) and not os.path.exists(DST + '/x'), flash_text(h))
    check('tidak ada database tercipta dari input buruk', sql("show databases like '" + FB + "'", None) == '')
    r, h = plat_act(sp, newf); check('fakultas baru dibuat', 'dibuat' in flash_text(h) and 'Fakultas Hukum Uji' in h, flash_text(h))
    check('database fakultas baru berisi tabel dasar + admin ter-hash', int(sql("select count(*) from information_schema.tables where table_schema='" + FB + "'", None)) >= 8 and sql("select password_pegawai from pegawai where nip_pegawai='" + ADM_B + "'", FB).startswith('$') and sql('select count(*) from dosen', FB) == '0')
    check('fakultas baru memakai logo netral, bukan logo fakultas lain', sql("select nilai from pengaturan where kunci='logo'", FB) == 'assets/img/logo/default.png' and sql("select nilai from pengaturan where kunci='institusi'", FB) == 'Fakultas Hukum Uji')
    r, h = plat_act(sp, dict(newf, kode='fc', dbname=FB)); check('nama database ganda ditolak', 'sudah dipakai' in flash_text(h), flash_text(h))

    print('[D] dua fakultas: wajib memilih')
    r = requests.get(B + '/index.php', allow_redirects=False); check('beranda tanpa pilihan -> pilih_fakultas', r.status_code == 302 and 'pilih_fakultas.php' in loc(r), (r.status_code, loc(r)))
    for role in ('dosen', 'pegawai', 'penilai'):
        r = requests.get(B + f'/{role}/{role}_login.php', allow_redirects=False); check(f'login {role} tanpa pilihan -> pilih', r.status_code == 302 and 'pilih_fakultas.php' in loc(r), loc(r))
    r = requests.get(B + '/dosen/dosen_beranda.php?nip_dosen=x', allow_redirects=False); check('halaman terkunci tanpa pilihan -> pilih (bukan login/DB acak)', 'pilih_fakultas' in loc(r), loc(r))
    s = requests.Session(); r = s.get(B + '/pilih_fakultas.php'); h = r.text
    check('halaman pilih memuat kedua fakultas', r.status_code == 200 and 'Fakultas Teknik Uji' in h and 'Fakultas Hukum Uji' in h)
    check('CSP halaman pilih: skrip hanya bernonce', "script-src 'self' 'nonce-" in r.headers.get('Content-Security-Policy', ''))
    r = s.post(B + '/pilih_fakultas.php', data={'fakultas': 'fb'}, allow_redirects=False); check('pilih tanpa token -> 419', r.status_code == 419, r.status_code)
    r = s.post(B + '/pilih_fakultas.php', data={'fakultas': 'tidak_ada', '_csrf': tok(h)}, allow_redirects=False); check('fakultas tak dikenal ditolak', 'pilih_fakultas' in loc(r) and 'sipak_fak' not in r.headers.get('Set-Cookie', ''))
    r = s.post(B + '/pilih_fakultas.php', data={'fakultas': "fb' OR '1", '_csrf': tok(h)}, allow_redirects=False); check('kode berisi SQL ditolak', 'sipak_fak' not in r.headers.get('Set-Cookie', ''))
    r = s.post(B + '/pilih_fakultas.php', data={'fakultas': 'fb', '_csrf': tok(h)}, allow_redirects=False); check('pilih fb: cookie diset (HttpOnly)', 'sipak_fak=fb' in r.headers.get('Set-Cookie', '') and 'httponly' in r.headers.get('Set-Cookie', '').lower(), r.headers.get('Set-Cookie'))
    r = R(s, '/index.php'); check('beranda memakai nama fakultas pilihan + tautan ganti', r.status_code == 200 and inst(r.text) == 'Fakultas Hukum Uji' and 'Ganti fakultas' in r.text, inst(r.text))

    print('[E] isolasi data')
    sB = s
    r = sB.get(B + '/dosen/dosen_login.php'); r = sB.post(B + '/dosen/dosen_login_code.php', data={'_csrf': tok(r.text), 'nip_dosen': DOS, 'password_dosen': '12345'}, allow_redirects=False); check('dosen fakultas A tidak bisa masuk lewat fakultas B', 'login_gagal' in loc(r), loc(r))
    r = sB.get(B + '/pegawai/pegawai_login.php'); r = sB.post(B + '/pegawai/pegawai_login_code.php', data={'_csrf': tok(r.text), 'nip_pegawai': PEG, 'password_pegawai': '12345'}, allow_redirects=False); check('pegawai A tidak bisa masuk di B', 'login_gagal' in loc(r), loc(r))
    r = sB.get(B + '/pegawai/pegawai_login.php'); r = sB.post(B + '/pegawai/pegawai_login_code.php', data={'_csrf': tok(r.text), 'nip_pegawai': ADM_B, 'password_pegawai': PW_B}, allow_redirects=False); check('admin B bisa masuk di B', 'pegawai_beranda' in loc(r), loc(r))
    r = R(sB, '/pegawai/pegawai_beranda.php?nip_pegawai=x'); check('beranda admin B tampil dengan nama B', r.status_code == 200 and inst(r.text) == 'Fakultas Hukum Uji', (r.status_code, inst(r.text)))
    r = R(sB, '/pegawai/pegawai_data_pengajuan.php?nip_pegawai=x'); check('B tidak melihat pengajuan A (daftar kosong)', r.status_code == 200 and 'MUHAMMAD ALFIAN' not in r.text.upper())
    r = R(sB, '/pegawai/pegawai_data_dosen.php?nip_pegawai=x') if os.path.exists(DST + '/pegawai/pegawai_data_dosen.php') else None
    if r is not None: check('B tidak melihat dosen A', r.status_code == 200 and DOS not in r.text)
    r = R(sB, '/pegawai/pegawai_pengajuan_periksa.php?nip_pegawai=x&id_pengajuan=21'); check('id pengajuan milik A -> ditolak di B', r.status_code in (403, 400), r.status_code)
    # tamper: cookie diganti ke A saat sesi terikat ke B
    sB.cookies.set('sipak_fak', 'fa', domain='127.0.0.1', path='/')
    r = R(sB, '/pegawai/pegawai_beranda.php?nip_pegawai=x'); check('cookie dipalsukan ke A: sesi tetap di B', r.status_code == 200 and inst(r.text) == 'Fakultas Hukum Uji', (r.status_code, inst(r.text)))
    sB.cookies.set('sipak_fak', 'fb', domain='127.0.0.1', path='/')
    # backup B tidak memuat data A
    r = sB.get(B + '/pegawai/pegawai_beranda.php?nip_pegawai=x'); tk = tok(r.text)
    r = sB.post(B + '/pegawai/pegawai_backup_code.php?nip_pegawai=x', data={'_csrf': tk}, allow_redirects=False); check('backup B hanya berisi data B', r.status_code == 200 and ADM_B in r.text and DOS not in r.text and PEG not in r.text, r.status_code)
    n_a = sql('select count(*) from pengajuan', FA); n_b = sql('select count(*) from pengajuan', FB)
    check('database B tetap kosong, A utuh', n_b == '0' and int(n_a) > 5, (n_a, n_b))
    # cookie sampah
    sx = requests.Session(); sx.cookies.set('sipak_fak', "fa'; DROP TABLE x", domain='127.0.0.1', path='/'); r = R(sx, '/index.php'); check('cookie sampah diabaikan -> pilih fakultas', r.status_code == 302 and 'pilih_fakultas' in loc(r))
    # masuk di A + ganti fakultas = keluar
    sA = requests.Session(); r = sA.get(B + '/pilih_fakultas.php'); sA.post(B + '/pilih_fakultas.php', data={'fakultas': 'fa', '_csrf': tok(r.text)}, allow_redirects=False)
    r = sA.get(B + '/pegawai/pegawai_login.php'); r = sA.post(B + '/pegawai/pegawai_login_code.php', data={'_csrf': tok(r.text), 'nip_pegawai': PEG, 'password_pegawai': '12345'}, allow_redirects=False); check('pegawai A masuk di A', 'pegawai_beranda' in loc(r), loc(r))
    r = R(sA, '/pegawai/pegawai_beranda.php?nip_pegawai=x'); check('beranda A memakai nama A', r.status_code == 200 and inst(r.text) == INST_A, inst(r.text))
    r = sA.get(B + '/pilih_fakultas.php'); sA.post(B + '/pilih_fakultas.php', data={'fakultas': 'fb', '_csrf': tok(r.text)}, allow_redirects=False)
    r = R(sA, '/pegawai/pegawai_beranda.php?nip_pegawai=x'); check('berpindah fakultas = keluar dari sesi sebelumnya', r.status_code == 302 and 'login' in loc(r), (r.status_code, loc(r)))
    # throttle terpisah
    sT = requests.Session(); sT.cookies.set('sipak_fak', 'fb', domain='127.0.0.1', path='/')
    for i in range(6):
        h = sT.get(B + '/dosen/dosen_login.php').text; sT.post(B + '/dosen/dosen_login_code.php', data={'_csrf': tok(h), 'nip_dosen': '197010122005011001', 'password_dosen': 'x'}, allow_redirects=False)
    sT2 = requests.Session(); sT2.cookies.set('sipak_fak', 'fa', domain='127.0.0.1', path='/'); h = sT2.get(B + '/dosen/dosen_login.php').text
    r = sT2.post(B + '/dosen/dosen_login_code.php', data={'_csrf': tok(h), 'nip_dosen': '197010122005011001', 'password_dosen': '12345'}, allow_redirects=False); check('blokir percobaan di B tidak memblokir akun yang sama di A', 'dosen_beranda' in loc(r), loc(r))
    h = sT.get(B + '/dosen/dosen_login.php').text; r = sT.post(B + '/dosen/dosen_login_code.php', data={'_csrf': tok(h), 'nip_dosen': '197010122005011001', 'password_dosen': '12345'}, allow_redirects=False); check('...tetapi di B tetap terblokir', 'login_gagal' in loc(r))

    print('[F] domain, nonaktif, admin fakultas')
    r, h = plat_act(sp, {'aksi': 'ubah', 'kode': 'fb', 'nama': 'Fakultas Hukum Uji', 'domain': 'fb.test'}); check('domain fakultas B disimpan', 'disimpan' in flash_text(h) and 'fb.test' in h)
    r, h = plat_act(sp, {'aksi': 'ubah', 'kode': 'fa', 'nama': 'Fakultas Teknik Uji', 'domain': 'FB.test'}); check('domain ganda ditolak', 'sudah dipakai' in flash_text(h), flash_text(h))
    r = requests.get(B + '/index.php', headers={'Host': 'fb.test'}, allow_redirects=False); check('nama domain memilih fakultas tanpa cookie', r.status_code == 200 and inst(r.text) == 'Fakultas Hukum Uji', (r.status_code, inst(r.text)))
    sH = requests.Session(); sH.cookies.set('sipak_fak', 'fa', domain='127.0.0.1', path='/')
    r = sH.get(B + '/pegawai/pegawai_login.php'); sH.post(B + '/pegawai/pegawai_login_code.php', data={'_csrf': tok(r.text), 'nip_pegawai': PEG, 'password_pegawai': '12345'}, allow_redirects=False)
    r = sH.get(B + '/pegawai/pegawai_beranda.php?nip_pegawai=x', headers={'Host': 'fb.test'}, allow_redirects=False); check('sesi A tidak berlaku di domain fakultas B', r.status_code == 302 and 'login' in loc(r), (r.status_code, loc(r)))
    r, h = plat_act(sp, {'aksi': 'aktif', 'kode': 'fb', 'nilai': '0'}); check('fakultas B dinonaktifkan', 'dinonaktifkan' in flash_text(h))
    r = sB.get(B + '/pegawai/pegawai_beranda.php?nip_pegawai=x', allow_redirects=False); check('sesi di fakultas nonaktif ditolak (kembali ke login)', r.status_code == 302 and 'login' in loc(r), (r.status_code, loc(r)))
    r = requests.get(B + '/index.php', allow_redirects=False); check('tinggal satu fakultas aktif -> otomatis (tanpa memilih)', r.status_code == 200 and inst(r.text) == INST_A, (r.status_code, loc(r)))
    r = requests.get(B + '/index.php', headers={'Host': 'fb.test'}, allow_redirects=False); check('domain fakultas nonaktif tidak lagi memilihnya', r.status_code == 200 and inst(r.text) == INST_A)
    r, h = plat_act(sp, {'aksi': 'aktif', 'kode': 'fb', 'nilai': '1'}); check('fakultas B diaktifkan kembali', 'diaktifkan' in flash_text(h))
    r, h = plat_act(sp, {'aksi': 'admin', 'kode': 'fb', 'nip': ADM_B, 'nama_admin': 'Admin Hukum', 'pw': 'sandiBaruB99'}); check('admin fakultas diatur ulang', 'diatur' in flash_text(h), flash_text(h))
    sN = requests.Session(); sN.cookies.set('sipak_fak', 'fb', domain='127.0.0.1', path='/')
    r = sN.get(B + '/pegawai/pegawai_login.php'); r = sN.post(B + '/pegawai/pegawai_login_code.php', data={'_csrf': tok(r.text), 'nip_pegawai': ADM_B, 'password_pegawai': PW_B}, allow_redirects=False); check('sandi lama admin B tak berlaku', 'login_gagal' in loc(r))
    r = sN.get(B + '/pegawai/pegawai_login.php'); r = sN.post(B + '/pegawai/pegawai_login_code.php', data={'_csrf': tok(r.text), 'nip_pegawai': ADM_B, 'password_pegawai': 'sandiBaruB99'}, allow_redirects=False); check('sandi baru berlaku', 'pegawai_beranda' in loc(r), loc(r))
    r = R(sN, '/pegawai/pegawai_beranda.php?nip_pegawai=x'); check('admin yang direset wajib ganti sandi', r.status_code == 302 and 'ganti_sandi' in loc(r), (r.status_code, loc(r)))
    r, h = plat_act(sp, {'aksi': 'ubah', 'kode': 'tidak_ada', 'nama': 'x', 'domain': ''}); check('ubah fakultas tak dikenal ditolak', 'tidak ditemukan' in flash_text(h))
    r, h = plat_act(sp, {'aksi': 'keluar'}); check('keluar dari panel platform', 'Panel platform SIPAK' in sp.get(B + '/platform/index.php').text and 'name="pengguna"' in sp.get(B + '/platform/index.php').text)
    r = sp.get(B + '/platform/index.php'); check('CSP panel: tanpa skrip inline', "script-src 'self'" in r.headers.get('Content-Security-Policy', '') and 'nonce' not in r.headers.get('Content-Security-Policy', '').split('script-src')[1].split(';')[0])
finally:
    srv.terminate()
    sql('drop database if exists ' + FA, None); sql('drop database if exists ' + FB, None)
print(); print('HASIL:', ok, 'lulus,', bad, 'gagal')
sys.exit(1 if bad else 0)
