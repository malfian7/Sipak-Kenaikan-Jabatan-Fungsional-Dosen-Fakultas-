#!/usr/bin/env python3
"""Penjalan uji otomatis SIPAK.

Cara pakai (dari folder sipak/tests):
    python jalankan_tes.py                    # semua uji, XAMPP bawaan
    python jalankan_tes.py --user root --pass rahasia
    python jalankan_tes.py --hanya t01 t08    # sebagian uji (awalan nama berkas)

Yang dilakukan:
  1. Menyalin aplikasi ke folder sementara (data/berkas produksi tidak disentuh).
  2. Membuat database KHUSUS UJI bernama sipak_tes dari fixture/sipak_awal.sql.
     (Database produksi 'sipak' tidak pernah dipakai. Nama harus diawali sipak_tes.)
  3. Menjalankan server PHP sementara di 127.0.0.1:8099 dan semua berkas t*.py.
  4. Membersihkan database dan folder sementara, lalu menampilkan ringkasan.
Kebutuhan: Python 3.8+, paket 'requests' (pip install requests), PHP CLI, klien mysql.
"""
import argparse, glob, os, re, shutil, subprocess, sys, tempfile, time

HERE = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.dirname(HERE)

def cari(nama_exe, kandidat):
    for k in kandidat:
        if os.path.isfile(k):
            return k
    return shutil.which(nama_exe) or nama_exe

ap = argparse.ArgumentParser(description='Uji otomatis SIPAK')
ap.add_argument('--php'); ap.add_argument('--mysql')
ap.add_argument('--host', default='127.0.0.1'); ap.add_argument('--port', default='')
ap.add_argument('--user', default='root'); ap.add_argument('--pass', dest='pw', default='')
ap.add_argument('--db', default='sipak_tes'); ap.add_argument('--http-port', default='8099')
ap.add_argument('--hanya', nargs='*', help='awalan berkas uji, mis. t01 t08')
ap.add_argument('--multi', action='store_true', help='jalankan uji t01-t11 dalam mode multi-fakultas (satu fakultas terdaftar)')
ap.add_argument('--simpan', action='store_true', help='jangan hapus database & salinan sementara (untuk diperiksa)')
a = ap.parse_args()
if not a.db.startswith('sipak_tes'):
    sys.exit('Nama database uji harus diawali "sipak_tes".')
try:
    import requests  # noqa
except ImportError:
    sys.exit('Paket "requests" belum ada. Jalankan: pip install requests')

PHP = a.php or cari('php', [r'C:\xampp\php\php.exe', '/opt/lampp/bin/php', '/Applications/XAMPP/xamppfiles/bin/php'])
MYSQL = a.mysql or cari('mysql', [r'C:\xampp\mysql\bin\mysql.exe', '/opt/lampp/bin/mysql', '/Applications/XAMPP/xamppfiles/bin/mysql'])

def mysql(q=None, db=None, data=None):
    cmd = [MYSQL, '-h', a.host] + (['-P', a.port] if a.port else []) + ['-u', a.user] + (['-p' + a.pw] if a.pw else []) + ['--default-character-set=utf8mb4']
    if db: cmd.append(db)
    if q: cmd += ['-N', '-e', q]
    return subprocess.run(cmd, input=data, capture_output=True)

p = mysql('select 1')
if p.returncode != 0:
    sys.exit('Tidak bisa terhubung ke MySQL. Pastikan MySQL menyala dan periksa --user/--pass/--host/--port.\n' + p.stderr.decode(errors='replace'))
try:
    pv = subprocess.run([PHP, '-v'], capture_output=True, text=True).stdout.splitlines()[0]
except Exception:
    sys.exit('PHP tidak ditemukan. Berikan lokasinya dengan --php "C:\\xampp\\php\\php.exe"')
print('PHP    :', pv); print('MySQL  :', mysql('select version()').stdout.decode().strip().splitlines()[-1])

WORKROOT = tempfile.mkdtemp(prefix='sipak_tes_')
WORK = os.path.join(WORKROOT, 'app'); TMPD = os.path.join(WORKROOT, 'tmp'); os.makedirs(TMPD)
shutil.copytree(SRC, WORK, ignore=shutil.ignore_patterns('tests', 'terpasang.lock', 'config.php', 'logo-*', '*.log', '.git'))
def tulis_config():
    with open(os.path.join(WORK, 'koneksi', 'config.php'), 'w', encoding='utf-8') as f:
        f.write("<?php\nreturn array(\n 'host' => %r,\n 'user' => %r,\n 'pass' => %r,\n 'name' => %r,\n);\n" % (a.host, a.user, a.pw, a.db))

def aktifkan_multi():
    import json
    tulis = lambda f, d: open(os.path.join(WORK, 'koneksi', f), 'w', encoding='utf-8').write('<?php exit; ?>\n' + json.dumps(d))
    tulis('fakultas.php', {'utama': {'nama': 'Fakultas Uji', 'name': a.db, 'aktif': 1, 'domain': ''}})
    tulis('platform.php', {'user': 'superadmin', 'hash': '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012'})

def reset_db():
    mysql('drop database if exists `%s`; create database `%s` character set utf8mb4' % (a.db, a.db))
    r = mysql(None, a.db, open(os.path.join(HERE, 'fixture', 'sipak_awal.sql'), 'rb').read())
    if r.returncode != 0:
        sys.exit('Gagal memuat fixture: ' + r.stderr.decode(errors='replace'))
    for f in glob.glob(os.path.join(TMPD, 'sipak_lg_*')): os.remove(f)

env = dict(os.environ)
env.update(TES_BASE='http://127.0.0.1:' + a.http_port, TES_BASE2='http://127.0.0.1:' + str(int(a.http_port) - 1), TES_BASE3='http://127.0.0.1:' + str(int(a.http_port) - 2),
           TES_DB=a.db, TES_WORK=WORK, TES_SRC=SRC, TES_TMP=TMPD, TES_MYSQL=MYSQL, TES_PHP=PHP,
           TES_HOST=a.host, TES_PORT=a.port, TES_USER=a.user, TES_PASS=a.pw,
           TMP=TMPD, TEMP=TMPD, TMPDIR=TMPD, PYTHONIOENCODING='utf-8')

server = None
hasil = []
if os.path.exists(os.path.join(HERE, 'laporan_terakhir.txt')): os.remove(os.path.join(HERE, 'laporan_terakhir.txt'))
try:
    tulis_config()
    if a.multi: aktifkan_multi(); print('MODE MULTI-FAKULTAS (satu fakultas terdaftar)')
    reset_db()
    # server uji: PHP bawaan, dokumen akar = salinan aplikasi
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:' + a.http_port, '-t', WORK], env=env,
                              stdout=subprocess.DEVNULL, stderr=open(os.path.join(WORKROOT, 'php.log'), 'wb'))
    import requests
    for _ in range(40):
        try:
            requests.get(env['TES_BASE'] + '/dosen/dosen_login.php', timeout=2); break
        except Exception:
            time.sleep(0.3)
    else:
        sys.exit('Server PHP uji tidak bisa dijalankan (port %s dipakai?). Coba --http-port 8200' % a.http_port)

    uji = sorted(glob.glob(os.path.join(HERE, 't[0-9][0-9]_*.py')))
    if a.multi:
        uji = [u for u in uji if os.path.basename(u)[:3] not in ('t12', 't13')]
    if a.hanya:
        uji = [u for u in uji if any(os.path.basename(u).startswith(h) for h in a.hanya)]
    mulai = time.time()
    RESET = ('t01', 't02', 't03', 't04')   # berdiri sendiri: mulai dari fixture segar; t05-t11 memakai data hasil t04
    for u in uji:
        nama = os.path.basename(u)
        if nama[:3] in RESET and not (a.hanya and len(uji) == 1 and False):
            reset_db()
        elif nama[:3] in ('t05',) and not any(os.path.basename(x)[:3] == 't04' for x in uji):
            reset_db(); print('  (menyiapkan data alur: menjalankan t04 lebih dulu)'); subprocess.run([sys.executable, os.path.join(HERE, 't04_alur_pengajuan.py')], env=env, capture_output=True)
        print('\n=== %s ===' % nama, flush=True)
        t0 = time.time()
        p = subprocess.run([sys.executable, u], env=env, capture_output=True)
        out = p.stdout.decode('utf-8', 'replace')
        gagal = [l for l in out.splitlines() if l.strip().startswith('FAIL')]
        dilewati = [l for l in out.splitlines() if l.startswith('DILEWATI')]
        mm = re.search(r'halaman diuji (\d+) \| bermasalah (\d+)', out)
        if mm:
            lulus_c = int(mm.group(1)) - int(mm.group(2)); gagal = ['FAIL halaman bermasalah: ' + mm.group(2)] if int(mm.group(2)) else []
        lulus = sum(1 for l in out.splitlines() if l.strip().startswith('PASS'))
        if mm: lulus = lulus_c
        if p.returncode != 0 and not gagal:
            gagal = ['(berhenti dengan galat)'] + p.stderr.decode('utf-8', 'replace').splitlines()[-8:]
        if dilewati and not gagal:
            print('  ' + dilewati[0]); hasil.append((nama, -1, 0)); continue
        for l in gagal: print('  ', l)
        print('  %d lulus, %d gagal  (%.1f dtk)' % (lulus, len([g for g in gagal if g.strip().startswith('FAIL')]) or (1 if gagal else 0), time.time() - t0))
        hasil.append((nama, lulus, len(gagal)))
        if gagal:
            with open(os.path.join(HERE, 'laporan_terakhir.txt'), 'a', encoding='utf-8') as f:
                f.write('=== %s ===\n%s\n%s\n' % (nama, out, p.stderr.decode('utf-8', 'replace')))
finally:
    if server: server.terminate()
    if not a.simpan:
        mysql('drop database if exists `%s`' % a.db)
        shutil.rmtree(WORKROOT, ignore_errors=True)
    else:
        print('\nDisimpan: database %s dan folder %s' % (a.db, WORKROOT))

print('\n' + '=' * 50)
tl = sum(max(h[1], 0) for h in hasil); tg = sum(h[2] for h in hasil)
for n, l, g in hasil:
    print('  DILEWATI %s' % n if l < 0 else (('  OK   ' if not g else '  GAGAL') + ' %-42s %d lulus' % (n, l)))
print('TOTAL: %d pemeriksaan lulus, %d bermasalah' % (tl, tg))
if tg: print('Rincian kegagalan ada di tests/laporan_terakhir.txt')
sys.exit(1 if tg else 0)
