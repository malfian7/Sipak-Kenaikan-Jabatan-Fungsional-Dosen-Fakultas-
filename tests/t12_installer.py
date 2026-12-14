import re, subprocess, requests, os, shutil, time, signal
HERE = os.path.dirname(os.path.abspath(__file__))
exec(open(os.path.join(HERE, 'lib', 'prelude.py'), encoding='utf-8').read())
B=os.environ.get('TES_BASE2','http://127.0.0.1:8098'); ok=0; bad=0
def check(n,c,x=''):
    global ok,bad
    if c: ok+=1; print('  PASS',n)
    else: bad+=1; print('  FAIL',n,x)
def sql(q,db=None): return mysql_run(q,db).stdout.decode('utf-8','replace').strip()
def tok(h): m=re.search(r'name="(?:t|_csrf)" value="([^"]+)"',h); return m.group(1) if m else ''
SRC=os.environ['TES_SRC']; DST=os.path.join(TMPD,'sipak_tes_baru')
PORT2=B.rsplit(':',1)[1]
F1=DBN+'_baru'; F2=DBN+'_demo'
def fresh():
    shutil.rmtree(DST,ignore_errors=True); shutil.copytree(SRC,DST,ignore=shutil.ignore_patterns('terpasang.lock','config.php','logo-*','tests'))
sql(f"drop database if exists {F1}; drop database if exists {F2}")
# Installer sengaja menolak jalan bila database bernama "sipak" sudah berisi data SIPAK (perlindungan data produksi).
# Karena itu uji ini hanya bisa dijalankan di server yang TIDAK punya database "sipak".
if sql("show databases like 'sipak'", None) == 'sipak':
    print('DILEWATI: database "sipak" ada di server ini; installer menolak berjalan demi keamanan data (ini perilaku yang benar).')
    print('Untuk menguji installer, jalankan pada server lain/uji tanpa database "sipak".')
    sys.exit(0)
fresh()
srv=subprocess.Popen([os.environ.get('TES_PHP','php'),'-S','127.0.0.1:'+PORT2,'-t',DST],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL); time.sleep(1.2)
try:
    print('[I] belum terpasang')
    r=requests.get(B+'/index.php',allow_redirects=False)
    check('halaman depan mengarah ke installer', r.status_code==302 and 'install.php' in r.headers.get('Location',''), (r.status_code,r.headers.get('Location')))
    r=requests.get(B+'/dosen/dosen_login.php',allow_redirects=False)
    check('halaman masuk (folder peran) juga mengarah', 'install.php' in r.headers.get('Location','') or r.status_code==200, r.status_code)
    r=requests.get(B+'/install.php'); check('installer tampil + pemeriksaan siap', r.status_code==200 and 'Pemeriksaan lingkungan' in r.text and 'Perlu diperbaiki' not in r.text)
    check('CSP installer', "script-src 'self' 'nonce-" in r.headers.get('Content-Security-Policy',''))
    r=requests.get(B+'/install/schema.sql'); print('   (catatan: .htaccess tidak berlaku di server bawaan PHP) status schema.sql =',r.status_code)
    s=requests.Session(); h=s.get(B+'/install.php').text; t=tok(h)
    base={'t':t,'host':os.environ.get('TES_HOST','127.0.0.1'),'dbuser':os.environ.get('TES_USER','root'),'dbpass':os.environ.get('TES_PASS',''),'dbname':F1,'app':'SIMJAB','unit':'Fakultas Hukum','institusi':'Fakultas Hukum Universitas Contoh','nip':'198001012005011001','nama':'Admin Contoh','pw':'rahasia123','pw2':'rahasia123'}
    def go(d): return s.post(B+'/install.php',data=d,allow_redirects=False)
    r=go(dict(base,t='salah')); check('token salah ditolak', 'kedaluwarsa' in r.text and not os.path.exists(DST+'/koneksi/config.php'))
    r=go(dict(base,pw='pendek',pw2='pendek')); check('sandi < 8 karakter ditolak', 'minimal 8' in r.text)
    r=go(dict(base,pw2='beda12345')); check('konfirmasi beda ditolak', 'tidak sama' in r.text)
    r=go(dict(base,dbname='x;drop database mysql')); check('nama database berbahaya ditolak', 'Nama database' in r.text)
    r=go(dict(base,dbpass='salah-sandi',dbuser='bukan_user')); check('kredensial salah -> pesan jelas', 'Tidak bisa terhubung' in r.text and not os.path.exists(DST+'/koneksi/config.php'), r.text[-300:])
    r=go(dict(base,institusi='<b>x</b>')); check('institusi memuat < > ditolak', 'wajib diisi' in r.text)
    print('[I] pasang tanpa data contoh')
    r=go(base); check('pemasangan sukses', r.status_code==200 and 'Pemasangan selesai' in r.text, r.text[-400:])
    check('config.php + lock dibuat', os.path.isfile(DST+'/koneksi/config.php') and os.path.isfile(DST+'/koneksi/terpasang.lock'))
    check('database & tabel dasar dibuat', sql("select count(*) from information_schema.tables where table_schema='"+F1+"'")=='8', sql("select count(*) from information_schema.tables where table_schema='"+F1+"'"))
    check('rubrik + syarat_kum terisi, data contoh tidak', int(sql("select count(*) from rubrik",F1))>100 and int(sql("select count(*) from syarat_kum",F1))>0 and sql("select count(*) from dosen",F1)=='0' and sql("select count(*) from pengajuan",F1)=='0')
    check('sandi admin ter-hash', sql("select password_pegawai from pegawai where nip_pegawai='198001012005011001'",F1).startswith('$'))
    check('pengaturan tersimpan', sql("select nilai from pengaturan where kunci='institusi'",F1)=='Fakultas Hukum Universitas Contoh')
    r=requests.get(B+'/install.php',allow_redirects=False); check('installer terkunci (403)', r.status_code==403)
    r=requests.post(B+'/install.php',data=base,allow_redirects=False); check('POST ke installer terkunci juga ditolak', r.status_code==403)
    r=requests.get(B+'/index.php',allow_redirects=False); check('halaman depan tampil & memakai nama baru', r.status_code==200 and 'Fakultas Hukum Universitas Contoh' in r.text, r.status_code)
    print('[L] masuk sebagai admin')
    s2=requests.Session(); h=s2.get(B+'/pegawai/pegawai_login.php').text
    f=re.search(r'<form[^>]*action="([^"]+)"',h); print('   form action =',f.group(1) if f else None)
    nm=re.findall(r'name="([^"]+)"',h); print('   fields =',nm)
    d={'nip_pegawai':'198001012005011001','password_pegawai':'rahasia123','_csrf':tok(h)}
    r=s2.post(B+'/pegawai/'+f.group(1),data=d,allow_redirects=True)
    check('login admin berhasil ke beranda pegawai', 'pegawai_beranda' in r.url, r.url)
    check('beranda tampil tanpa galat', r.status_code==200 and 'Admin Contoh' in r.text.upper().replace('ADMIN CONTOH','Admin Contoh') or 'ADMIN CONTOH' in r.text.upper())
    check('trigger & tabel fase 2-3 dibuat saat login', int(sql("select count(*) from information_schema.triggers where trigger_schema='"+F1+"'"))==5, sql("select count(*) from information_schema.triggers where trigger_schema='"+F1+"'"))
    check('semua tabel utf8mb4', sql("select count(*) from information_schema.tables where table_schema='"+F1+"' and table_type='BASE TABLE' and table_collation not like 'utf8mb4%'")=='0')
    check('rubrik 2026 ikut terpasang', int(sql("select count(*) from rubrik where aktif=1 and kode_rubrik>=152",F1))==49, sql("select count(*) from rubrik where aktif=1 and kode_rubrik>=152",F1))
    r=s2.get(B+'/pegawai/pegawai_pengaturan.php?nip_pegawai=x'); check('menu pengaturan memakai nilai instalasi', 'Fakultas Hukum Universitas Contoh' in r.text and 'SIMJAB' in r.text)
    r=s2.get(B+'/pegawai/pegawai_statistik.php?nip_pegawai=x'); check('statistik pada database kosong tampil tanpa galat', r.status_code==200 and 'Statistik pengajuan' in r.text and 'Warning' not in r.text and 'Fatal' not in r.text and 'Tidak ada pengajuan yang menunggu' in r.text, r.status_code)
    r=s2.get(B+'/pegawai/pegawai_panduan.php?nip_pegawai=x'); check('panduan tampil di instalasi baru', r.status_code==200 and 'Panduan Pegawai' in r.text and 'SIMJAB' in r.text)
    print('[D] pasang dengan data contoh + proteksi database terisi')
    fresh(); sql(f"drop database if exists {F2}")
    s=requests.Session(); t=tok(s.get(B+'/install.php').text)
    r=s.post(B+'/install.php',data=dict(base,t=t,dbname=F2,demo='1'),allow_redirects=False); check('pemasangan dgn data contoh sukses', 'Pemasangan selesai' in r.text, r.text[-300:])
    check('data contoh dimuat', int(sql("select count(*) from dosen",F2))>=5 and int(sql("select count(*) from pengajuan",F2))>=10)
    check('sandi akun contoh ter-hash', sql("select count(*) from dosen where password_dosen not like '$%'",F2)=='0')
    fresh(); s=requests.Session(); t=tok(s.get(B+'/install.php').text)
    r=s.post(B+'/install.php',data=dict(base,t=t,dbname=F2),allow_redirects=False); check('database yang sudah berisi ditolak', 'sudah berisi tabel' in r.text and not os.path.exists(DST+'/koneksi/config.php'))
finally:
    srv.terminate(); sql(f"drop database if exists {F1}; drop database if exists {F2}")
print(); print('HASIL:',ok,'lulus,',bad,'gagal')
