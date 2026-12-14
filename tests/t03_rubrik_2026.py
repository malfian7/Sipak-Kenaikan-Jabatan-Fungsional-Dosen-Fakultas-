import re, subprocess
import os, sys
HERE = os.path.dirname(os.path.abspath(__file__))
exec(open(os.path.join(HERE, 'lib', 'prelude.py'), encoding='utf-8').read())
DOS='195812311986031025'; PEG='199905042019102001'; P1='195312101987021001'
sd,_=login('dosen',DOS,'12345'); sp,_=login('pegawai',PEG,'12345'); s1,_=login('penilai',P1,'12345')
ok=fail=0
def check(n,c,x=''):
    global ok,fail
    print(('  PASS ' if c else '  FAIL ')+n,x if not c else ''); ok+=bool(c); fail+=(not c)
def tok(s,role,nip):
    r=s.get(f'{B}/{role}/{role}_beranda.php?nip_{role}={nip}',allow_redirects=False); m=re.search(r'csrf-token" content="([^"]+)"',r.text); return m.group(1) if m else ''
def post(s,url,data=None,role='dosen',nip=DOS):
    d={'_csrf':tok(s,role,nip)}; d.update(data or {}); return s.post(B+url,data=d,allow_redirects=False)
def page(s,url): return s.get(B+url).text
print('[rubrik juknis 2026]')
check('49 rubrik penelitian lama dinonaktifkan',sql("select count(*) from rubrik where kode_rubrik between 49 and 103 and aktif=0")=='55')
check('49 rubrik juknis baru aktif (152-200)',sql("select count(*) from rubrik where kode_rubrik between 152 and 200 and aktif=1 and versi='Juknis 39/2026'")=='49')
check('rubrik pendidikan/pengabdian/penunjang lama tetap aktif',sql("select count(*) from rubrik where aktif=1 and kode_rubrik<=151")=='96')
ID='26'; P=f'nip_dosen={DOS}&id_pengajuan={ID}'
t=page(sd,f'/dosen/dosen_berkas.php?{P}')
check('pemilih rubrik memuat Scopus Q1 dan tidak memuat rubrik penelitian lama','Scopus Q1' in t and 'berfaktor dampak' not in t)
t=page(sd,f'/dosen/dosen_berkas_input.php?{P}&kode_rubrik=156')
check('form penelitian memuat pilihan pembagian penulis','name="bagian"' in t and 'nx-bagian-wrap' in t)
t=page(sd,f'/dosen/dosen_berkas_input.php?{P}&kode_rubrik=2')
check('form unsur lain tidak memuat pembagian penulis','name="bagian"' not in t)
U=f'/dosen/dosen_berkas_input_code.php?{P}'
n0=int(sql("select count(*) from berkas_pak where id_pengajuan=26"))
r=post(sd,U+'&kode_rubrik=156',{'bukti_berkas':'https://x.id/a','volume':'1','bagian':'60'})
row=sql("select poin_akhir,persen_bagian,poin_1 from berkas_pak where id_pengajuan=26 order by id_berkas desc limit 1")
check('Q2 (38) bagian 60% = 22,8 poin',row=='22.8\t60.00\t22.8',row)
BID=sql("select max(id_berkas) from berkas_pak")
r=post(sd,U+'&kode_rubrik=157',{'bukti_berkas':'https://x.id/b','volume':'2','bagian':'lain','bagian_lain':'33.33'})
check('bagian kustom 33,33% pada Q3 x2 = 23,33',sql("select poin_akhir from berkas_pak order by id_berkas desc limit 1")=='23.33')
for bad in [{'bagian':'0'},{'bagian':'lain','bagian_lain':'150'},{'bagian':'lain','bagian_lain':'abc'},{'bagian':'77'}]:
    post(sd,U+'&kode_rubrik=155',dict({'bukti_berkas':'https://x.id/c','volume':'1'},**bad))
check('bagian tidak valid ditolak (tidak ada berkas Q1 masuk)',sql("select count(*) from berkas_pak where id_pengajuan=26 and kode_rubrik=155")=='0')
post(sd,U+'&kode_rubrik=53',{'bukti_berkas':'https://x.id/d','volume':'1'})
check('rubrik lama (nonaktif) tidak bisa dipakai lagi',sql("select count(*) from berkas_pak where id_pengajuan=26 and kode_rubrik=53")=='0')
post(sd,U+'&kode_rubrik=2',{'bukti_berkas':'https://x.id/e','volume':'1','bagian':'40'})
check('unsur non-penelitian mengabaikan pembagian (100%)',sql("select persen_bagian from berkas_pak where id_pengajuan=26 and kode_rubrik=2 order by id_berkas desc limit 1")=='100.00')
# edit
r=post(sd,f'/dosen/dosen_berkas_edit_code.php?{P}&id_berkas={BID}',{'bukti_berkas':'https://x.id/a2','volume':'1','bagian':'100'})
check('edit bagian ke 100% -> poin 38',sql(f"select poin_akhir,persen_bagian from berkas_pak where id_berkas={BID}")=='38\t100.00',sql(f"select poin_akhir,persen_bagian from berkas_pak where id_berkas={BID}"))
t=page(sd,f'/dosen/dosen_berkas_edit.php?{P}&id_berkas={BID}')
check('form edit menampilkan pilihan terpilih 100%','name="bagian"' in t and 'value="100" selected' in t)
r=post(sd,f'/dosen/dosen_berkas_edit_code.php?{P}&id_berkas={BID}',{'bukti_berkas':'https://x.id/a2','volume':'1','bagian':'60'})
# kelayakan menghitung rubrik baru pada unsur penelitian
t=page(sd,f'/dosen/dosen_pengajuan_tambah_berkas.php?{P}')
m=re.search(r'Unsur penelitian.{0,200}?([\d.,]+) / 280 AK',t,re.S)
check('panel kelayakan menghitung penelitian dari rubrik baru (22,8 + 23,33 = 46,13)',m is not None and m.group(1)=='46,13',m.group(1) if m else None)
# penilai: batas = rubrik x volume x bagian
sql("update pengajuan set status_pengajuan='BERKAS DITERIMA', nip_penilai_1='"+P1+"' where id_pengajuan=22")
sql(f"insert into berkas_pak (id_pengajuan,kode_rubrik,bukti_berkas,status_berkas,volume,poin_1,poin_2,poin_akhir,catatan_berkas,persen_bagian) values (22,156,'https://x.id','VALID',1,22.8,22.8,22.8,'',60)")
B2=sql("select max(id_berkas) from berkas_pak")
r=post(s1,f'/penilai/penilai_nilai1_code.php?nip_penilai={P1}&id_pengajuan=22&id_berkas={B2}',{'poin_1':'30'},role='penilai',nip=P1)
check('penilai tidak bisa melebihi poin x bagian (30 > 22,8)',sql(f"select poin_1 from berkas_pak where id_berkas={B2}")=='22.8')
r=post(s1,f'/penilai/penilai_nilai1_code.php?nip_penilai={P1}&id_pengajuan=22&id_berkas={B2}',{'poin_1':'20'},role='penilai',nip=P1)
check('penilai boleh menilai di bawah batas (20)',sql(f"select poin_1 from berkas_pak where id_berkas={B2}")=='20')
t=page(sp,f'/pegawai/pegawai_persetujuan.php?nip_pegawai={PEG}&id_pengajuan=22')
check('halaman persetujuan pegawai tetap tampil',  'Persetujuan' in t or 'PERSETUJUAN' in t or 'penelitian' in t.lower())
print(f'\nHASIL: {ok} lulus, {fail} gagal')
