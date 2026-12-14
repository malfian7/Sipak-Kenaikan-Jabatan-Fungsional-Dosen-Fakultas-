import re, html
import os, sys
HERE = os.path.dirname(os.path.abspath(__file__))
exec(open(os.path.join(HERE, 'lib', 'prelude_flow.py'), encoding='utf-8').read())
print('[S] statistik')
r=sp.get(f'{B}/pegawai/pegawai_statistik.php?nip_pegawai={PEG}',allow_redirects=False)
check('halaman statistik 200', r.status_code==200 and 'Statistik pengajuan' in r.text, r.status_code)
T=r.text
vals=re.findall(r'class="nx-stat-value"[^>]*>([^<]*)<',T)
tot=int(sql("select count(*) from pengajuan")); per=int(sql("select count(*) from pengajuan where status_pengajuan in ('TERKIRIM','TELAH REVISI')")); dlm=int(sql("select count(*) from pengajuan where status_pengajuan in ('BERKAS DITERIMA','PENILAIAN SELESAI')"))
dit=int(sql("select count(*) from pengajuan where status_pengajuan='DITERIMA'")); tol=int(sql("select count(*) from pengajuan where status_pengajuan='DITOLAK'"))
check('kartu: total, perlu diperiksa, dalam penilaian', vals[:3]==[str(tot),str(per),str(dlm)], vals)
check('kartu: tingkat diterima = %d%%'%round(100*dit/(dit+tol)), vals[3]=='%d%%'%round(100*dit/(dit+tol)), vals)
check('sidebar: Statistik aktif', re.search(r'bg-info text-light">Statistik</a>',T) is not None)
check('grafik: SVG dengan label aksesibel', '<svg class="nx-chart"' in T and 'role="img"' in T)
bars=[int(x) for x in re.findall(r'<title>[^<]*: (\d+) pengajuan</title>',T)]
last=sql("select date_format(max(tanggal_pengajuan),'%Y-%m') from pengajuan")
want=int(sql(f"select count(*) from pengajuan where date_format(tanggal_pengajuan,'%Y-%m') between date_format(date_sub('{last}-01',interval 11 month),'%Y-%m') and '{last}'"))
check('grafik: jumlah batang = pengajuan 12 bulan terakhir (%d)'%want, sum(bars)==want, bars)
sec=T.split('Lama proses rata-rata')[1].split('</section>')[0]
check('tahap: 4 baris, durasi bukan "-" untuk pengajuan uji', sec.count('<li')==4 and re.search(r'<b>(\d+|\d+,\d+) (menit|jam|hari)</b>',sec) is not None, sec[:300])
jn=re.findall(r'<li><span>([^<]+)<small>(\d+) diterima, (\d+) ditolak</small></span><b>(\d+)</b>',T)
exp=[(a,b) for a,b in [x.split('|') for x in sql("select concat(jabatan_tujuan,'|',count(*)) from pengajuan group by jabatan_tujuan").split('\n')]]
check('per jabatan tujuan cocok dengan SQL', sorted((html.unescape(a),d) for a,_,_,d in jn)==sorted(exp), jn)
pn=re.findall(r'NIP (\d+)</small></span><b>(\d+) / (\d+)</b>',T)
ok_pn=True
for nip,m,s in pn:
    em=sql(f"select count(*) from pengajuan where status_pengajuan='BERKAS DITERIMA' and (nip_penilai_1='{nip}' or nip_penilai_2='{nip}')"); es=sql(f"select count(*) from pengajuan where nip_penilai_1='{nip}V' or nip_penilai_2='{nip}V'")
    if (m,s)!=(em,es): ok_pn=False
check('beban penilai cocok dengan SQL (%d penilai)'%len(pn), ok_pn and len(pn)==int(sql("select count(*) from penilai")), pn)
ant=re.findall(r'<li><span>#(\d+) · ',T)
check('antrean berisi hanya TERKIRIM/TELAH REVISI', all(sql(f"select status_pengajuan from pengajuan where id_pengajuan={a}") in ('TERKIRIM','TELAH REVISI') for a in ant) and len(ant)==min(5,per), ant)
check('XSS: nama dosen di-escape', '<script>alert' not in T)
r=sd.get(f'{B}/pegawai/pegawai_statistik.php?nip_pegawai={PEG}',allow_redirects=False); check('dosen tak bisa membuka statistik', r.status_code in (302,303,403), r.status_code)
r=requests.get(f'{B}/pegawai/pegawai_statistik.php',allow_redirects=False); check('tanpa login ditolak', r.status_code in (302,303,403), r.status_code)
# statistik kosong
sql("create database if not exists x_kosong")
print('[G] panduan')
for role,s,nip,kata in [('dosen',sd,DOS,'Lengkapi profil'),('pegawai',sp,PEG,'Tugaskan dua penilai'),('penilai',s1,P1,'Nilai tiap berkas')]:
    r=s.get(f'{B}/{role}/{role}_panduan.php?nip_{role}={nip}',allow_redirects=False)
    check(f'panduan {role}: 200 + isi khas peran', r.status_code==200 and kata in r.text and 'Arti status pengajuan' in r.text and 'Pertanyaan umum' in r.text, r.status_code)
    check(f'panduan {role}: tombol cetak + tautan kembali', 'id="cetak"' in r.text and f'{role}_beranda.php' in r.text)
    nb=s.get(f'{B}/{role}/{role}_beranda.php?nip_{role}={nip}').text
    check(f'menu pengguna {role} memuat tautan Panduan', f'{role}_panduan.php' in nb)
r=requests.get(f'{B}/dosen/dosen_panduan.php',allow_redirects=False); check('panduan tanpa login ditolak', r.status_code in (302,303,403), r.status_code)
sql("drop database if exists x_kosong")
print(); print('HASIL:',ok,'lulus,',bad,'gagal')
