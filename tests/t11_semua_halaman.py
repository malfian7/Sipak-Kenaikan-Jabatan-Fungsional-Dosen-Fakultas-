import re, glob, os, sys, subprocess, requests
import os, sys
HERE = os.path.dirname(os.path.abspath(__file__))
exec(open(os.path.join(HERE, 'lib', 'prelude.py'), encoding='utf-8').read())
DOS='195812311986031025'; PEG='199905042019102001'; P1='195312101987021001'
bd=sql("select id_berkas from berkas_pak where id_pengajuan=21 limit 1")
rub=sql("select kode_rubrik from rubrik limit 1")
cfg={'dosen':(DOS,'12345'),'pegawai':(PEG,'12345'),'penilai':(P1,'12345')}
extra=f'&id_pengajuan=21&id_berkas={bd}&kode_rubrik=1&nip_penilai={P1}'
bad=0;total=0;rows=[]
for role,(nip,pw) in cfg.items():
    s,_=login(role,nip,pw)
    for f in sorted(glob.glob(os.path.join(WORK,role,'*.php'))):
        n=os.path.basename(f)
        if re.search(r'(_code|_control|_hapus|_submit_nilai[12]|_logout)\.php$',n) or re.search(r'_login(_gagal)?\.php$',n): continue
        total+=1
        r=s.get(f'{B}/{role}/{n}?nip_{role}={nip}{extra}',allow_redirects=False)
        err=re.findall(r'(Fatal error|Parse error|Uncaught|Warning:|Notice:|Deprecated:)',r.text)
        if r.status_code!=200 or err:
            bad+=1; rows.append((role+'/'+n,r.status_code,err[:2],r.headers.get('Location','')))
print('halaman diuji',total,'| bermasalah',bad)
for x in rows: print(x)
