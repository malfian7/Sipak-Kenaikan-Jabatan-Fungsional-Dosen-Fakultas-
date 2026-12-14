import re, struct, zlib, io, subprocess, os
import os, sys
HERE = os.path.dirname(os.path.abspath(__file__))
exec(open(os.path.join(HERE, 'lib', 'prelude_flow.py'), encoding='utf-8').read())
def png(w=8,h=8):
    raw=b''.join(b'\x00'+b'\xff\x00\x00'*w for _ in range(h))
    def ch(t,d): c=struct.pack('>I',len(d))+t+d; return c+struct.pack('>I',zlib.crc32(t+d)&0xffffffff)
    return b'\x89PNG\r\n\x1a\n'+ch(b'IHDR',struct.pack('>IIBBBBB',w,h,8,2,0,0,0))+ch(b'IDAT',zlib.compress(raw))+ch(b'IEND',b'')
def post(s,url,data,files=None):
    t=tok(s.get(f'{B}/pegawai/pegawai_beranda.php?nip_pegawai=x',allow_redirects=False).text)
    d=dict(data); d['_csrf']=t
    return s.post(B+url,data=d,files=files,allow_redirects=False)
print('[P] pengaturan institusi')
U=f'/pegawai/pegawai_pengaturan_code.php?nip_pegawai={PEG}'
base={'app':'SIPAK-X','institusi':'Universitas Contoh','unit':'Fakultas Ilmu','pimpinan_jabatan':'Rektor','pimpinan_nama':'Prof. Budi'}
r=sp.get(f'{B}/pegawai/pegawai_pengaturan.php?nip_pegawai={PEG}',allow_redirects=False); check('halaman pengaturan tampil', r.status_code==200 and 'PENGATURAN INSTITUSI' in r.text and 'BACKUP DATABASE' in r.text, r.status_code)
r=sd.get(f'{B}/pegawai/pegawai_pengaturan.php?nip_pegawai={PEG}',allow_redirects=False); check('dosen tak bisa buka pengaturan pegawai', r.status_code in (302,303,403), r.status_code)
r=post(sd,U,base); check('dosen tak bisa menyimpan pengaturan', r.status_code in (302,303,403,419) and sql("select count(*) from pengaturan where kunci='app'")=='0', loc(r))
r=post(sp,U,dict(base,app='')); check('nama aplikasi kosong ditolak', sql("select count(*) from pengaturan where kunci='app'")=='0')
r=post(sp,U,dict(base,institusi='<script>alert(1)</script>')); check('karakter < > ditolak', sql("select count(*) from pengaturan where kunci='institusi'")=='0')
r=post(sp,U,base); check('simpan berhasil', 'pengaturan.php' in loc(r) and sql("select nilai from pengaturan where kunci='institusi'")=='Universitas Contoh', loc(r))
h=requests.get(B+'/index.php').text; check('halaman depan memakai nama baru', 'Universitas Contoh' in h and 'Fakultas Teknik UHAMKA' not in h)
h=sp.get(f'{B}/pegawai/pegawai_beranda.php?nip_pegawai={PEG}').text; check('CSS merek: nama aplikasi di sidebar', '--nx-app:"SIPAK-X"' in h)
r=sd.get(f'{B}/dosen/dosen_login.php'); check('halaman masuk memakai nama baru', 'SIPAK-X' in r.text)
# logo
r=post(sp,U,base,files={'logo':('x.png',b'ini bukan gambar','image/png')}); check('berkas palsu (bukan gambar) ditolak', 'custom' not in sql("select coalesce(group_concat(nilai),'') from pengaturan where kunci='logo'") and sql("select count(*) from pengaturan where kunci='logo'")=='0')
r=post(sp,U,base,files={'logo':('shell.php',b'<?php echo 1;','image/png')}); check('php berkedok png ditolak', sql("select count(*) from pengaturan where kunci='logo'")=='0')
r=post(sp,U,base,files={'logo':('logo.png',png(),'image/png')}); lg=sql("select nilai from pengaturan where kunci='logo'")
check('logo PNG diterima & nama diacak', bool(re.match(r'^assets/img/logo/logo-[0-9a-f]{12}\.png$',lg)), lg)
check('berkas logo ada di disk', os.path.isfile(WORK+'/'+lg))
h=sp.get(f'{B}/pegawai/pegawai_beranda.php?nip_pegawai={PEG}').text; check('CSS merek menunjuk logo baru', lg in h)
lg_img=requests.get(B+'/'+lg); check('logo bisa diunduh sebagai image/png', lg_img.status_code==200 and 'image/png' in lg_img.headers.get('Content-Type',''))
r=post(sp,U,base,files={'logo':('logo2.png',png(16,16),'image/png')}); lg2=sql("select nilai from pengaturan where kunci='logo'")
check('logo kedua mengganti & logo lama terhapus', lg2!=lg and not os.path.isfile(WORK+'/'+lg))
r=post(sp,U,dict(base,logo_reset='1')); check('reset ke logo bawaan', sql("select nilai from pengaturan where kunci='logo'")==('assets/img/logo/default.png' if os.path.exists(WORK+'/koneksi/fakultas.php') else 'assets/img/logo/FT.png') and not os.path.isfile(WORK+'/'+lg2))
# cetak
ID=sql("select max(id_pengajuan) from pengajuan"); h=sp.get(f'{B}/pegawai/pegawai_pengajuan_cetak.php?nip_pegawai={PEG}&id_pengajuan={ID}').text
check('lembar cetak: institusi & penandatangan', 'Universitas Contoh' in h and 'Rektor' in h and 'Prof. Budi' in h)
print('[B] backup')
r=sp.get(f'{B}/pegawai/pegawai_backup_code.php?nip_pegawai={PEG}',allow_redirects=False); check('GET backup ditolak (405)', r.status_code==405, r.status_code)
r=post(sd,f'/dosen/dosen_beranda.php?nip_dosen={DOS}',{}) 
r=sd.post(f'{B}/pegawai/pegawai_backup_code.php?nip_pegawai={PEG}',allow_redirects=False); check('dosen tak bisa backup', r.status_code in (302,303,403,419), r.status_code)
r=post(sp,f'/pegawai/pegawai_backup_code.php?nip_pegawai={PEG}',{})
check('backup: 200 + attachment sql', r.status_code==200 and 'attachment' in r.headers.get('Content-Disposition','') and r.text.startswith('-- Backup SIPAK'), r.status_code)
RST=DBN+'_restore'; sql('drop database if exists '+RST,None); sql('create database '+RST+' character set utf8mb4',None)
p=mysql_run(None,RST,r.content); check('backup bisa diimpor ke database kosong', p.returncode==0, p.stderr.decode()[:200])
tabs=sql("select table_name from information_schema.tables where table_schema='"+DBN+"' and table_type='BASE TABLE'").split('\n')
same=all(sql(f"select count(*) from {DBN}.`{t}`")==sql(f"select count(*) from {RST}.`{t}`") for t in tabs)
check(f'jumlah baris sama di {len(tabs)} tabel', same)
check('hash sandi ikut (bukan teks polos)', sql(f"select count(*) from {RST}.pegawai where password_pegawai like '$%'")!='0')
sql("drop database "+RST,None)
print(); print('HASIL:',ok,'lulus,',bad,'gagal')
