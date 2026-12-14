import re, subprocess
import os, sys
HERE = os.path.dirname(os.path.abspath(__file__))
exec(open(os.path.join(HERE, 'lib', 'prelude.py'), encoding='utf-8').read())
DOS='195812311986031025'; PEG='199905042019102001'
sd,_=login('dosen',DOS,'12345'); sp,_=login('pegawai',PEG,'12345')
ok=fail=0
def check(n,c,x=''):
    global ok,fail
    print(('  PASS ' if c else '  FAIL ')+n,x if not c else ''); ok+=bool(c); fail+=(not c)
def tok(s,role='dosen'):
    n=DOS if role=='dosen' else PEG
    r=s.get(f'{B}/{role}/{role}_beranda.php?nip_{role}={n}',allow_redirects=False); m=re.search(r'csrf-token" content="([^"]+)"',r.text); return m.group(1) if m else ''
def post(s,url,data=None,role='dosen'):
    d={'_csrf':tok(s,role)}; d.update(data or {}); return s.post(B+url,data=d,allow_redirects=False)
def loc(r): return r.headers.get('Location','')
def page(s,url): return s.get(B+url).text
print('[A. kenaikan jenjang: Asisten Ahli -> Lektor Kepala (pengajuan 26)]')
ID='26'; P=f'nip_dosen={DOS}&id_pengajuan={ID}'
sql("update dosen set ak_kumulatif=0,ak_penelitian_kumulatif=0")
t=page(sd,f'/dosen/dosen_pengajuan_tambah_berkas.php?{P}')
check('panel memuat syarat masa di jabatan','Masa di jabatan Asisten Ahli' in t)
check('panel memuat syarat publikasi ke Lektor Kepala','Syarat khusus publikasi ke Lektor Kepala' in t)
check('kartu publikasi tampil dengan form','id="publikasi"' in t and 'dosen_publikasi_input_code.php' in t)
# AK dicukupi, tetapi publikasi belum ada -> tetap ditolak
sql("update berkas_pak set poin_akhir=poin_akhir+1000 where id_pengajuan=26 limit 1")
r=post(sd,f'/dosen/dosen_pengajuan_periksa_code.php?{P}')
check('AK cukup tapi publikasi belum ada: kirim ditolak','kirim_gagal' in loc(r),loc(r))
PUB=lambda **k: dict({'judul':'Analisis kekuatan struktur baja ringan','jenis':'jurnal_internasional','peringkat':'Q2','peran':'pertama_korespondensi','tautan':'https://example.org/a'},**k)
r=post(sd,f'/dosen/dosen_publikasi_input_code.php?{P}',PUB(peringkat='Sinta 2'))
check('peringkat tak sesuai jenis ditolak server',sql("select count(*) from publikasi")=='0')
r=post(sd,f'/dosen/dosen_publikasi_input_code.php?{P}',PUB(tautan='javascript:alert(1)'))
check('tautan berbahaya ditolak',sql("select count(*) from publikasi")=='0')
r=post(sd,f'/dosen/dosen_publikasi_input_code.php?{P}',PUB(peringkat='Q4'))
check('publikasi Q4 tersimpan',sql("select count(*) from publikasi where peringkat='Q4'")=='1')
r=post(sd,f'/dosen/dosen_pengajuan_periksa_code.php?{P}')
check('Q4 belum memenuhi syarat Lektor Kepala (butuh Q3+): kirim ditolak','kirim_gagal' in loc(r),loc(r))
r=post(sd,f'/dosen/dosen_publikasi_input_code.php?{P}',PUB(peringkat='Q2',judul='Studi pembebanan dinamis jembatan'))
check('publikasi Q2 tersimpan',sql("select count(*) from publikasi where peringkat='Q2'")=='1')
PID=sql("select id_publikasi from publikasi where peringkat='Q4'")
# kepemilikan: id_pengajuan lain dengan id_publikasi ini ditolak
r=post(sd,f'/dosen/dosen_publikasi_hapus_code.php?nip_dosen={DOS}&id_pengajuan=21&id_publikasi={PID}')
check('hapus publikasi lewat pengajuan lain ditolak (403)',r.status_code==403 and sql("select count(*) from publikasi where id_publikasi="+PID)=='1',r.status_code)
r=post(sd,f'/dosen/dosen_publikasi_hapus_code.php?{P}&id_publikasi={PID}')
check('hapus publikasi milik sendiri berhasil',sql("select count(*) from publikasi where id_publikasi="+PID)=='0')
t=page(sd,f'/dosen/dosen_pengajuan_tambah_berkas.php?{P}')
check('panel: syarat publikasi terpenuhi (1 / 1)','1 / 1 memenuhi' in t)
# masa di jabatan: SK baru -> blokir
sql("update pengajuan set tanggal_sk=DATE_SUB(CURRENT_DATE, INTERVAL 6 MONTH) where id_pengajuan=26")
r=post(sd,f'/dosen/dosen_pengajuan_periksa_code.php?{P}')
check('masa di jabatan < 2 tahun: kirim ditolak','kirim_gagal' in loc(r),loc(r))
sql("update pengajuan set tanggal_sk='2019-11-27' where id_pengajuan=26")
r=post(sd,f'/dosen/dosen_pengajuan_periksa_code.php?{P}')
check('semua syarat wajib terpenuhi: kirim berhasil','kirim_sukses' in loc(r),loc(r))
check('status TERKIRIM',sql("select status_pengajuan from pengajuan where id_pengajuan=26")=='TERKIRIM')
r=post(sd,f'/dosen/dosen_publikasi_input_code.php?{P}',PUB())
check('publikasi tak bisa ditambah setelah terkirim',sql("select count(*) from publikasi where id_pengajuan=26")=='1')
t=page(sp,f'/pegawai/pegawai_pengajuan_periksa.php?nip_pegawai={PEG}&id_pengajuan=26')
check('pegawai melihat panel dan daftar publikasi (tanpa tombol hapus)','Kelayakan Pengajuan' in t and 'Studi pembebanan dinamis jembatan' in t and 'dosen_publikasi_hapus_code' not in t)

print('[B. Profesor: pendidikan, masa dosen tetap, pernyataan]')
sql(f"insert into pengajuan (id_kum,nip_dosen,nip_pegawai,nip_penilai_1,nip_penilai_2,tanggal_pengajuan,jabatan_asal,tanggal_sk,jabatan_tujuan,dokumen_pendukung,status_pengajuan,total_pak_akhir) values (8,'{DOS}','','','',CURRENT_DATE,'Lektor Kepala IV/c','2015-01-01','Guru Besar IV/d','https://x.id','BELUM DIKIRIM',0)")
ID2=sql("select max(id_pengajuan) from pengajuan"); P2=f'nip_dosen={DOS}&id_pengajuan={ID2}'
t=page(sd,f'/dosen/dosen_pengajuan_tambah_berkas.php?{P2}')
check('Profesor: pendidikan belum diisi dan ada tautan Lengkapi profil','Pendidikan terakhir' in t and 'belum diisi' in t and 'Lengkapi profil' in t)
check('Profesor: syarat tambahan tampil sebagai info','Syarat khusus tambahan Profesor' in t)
check('Profesor: sertifikat pendidik diminta','Sertifikat pendidik' in t)
PROF={'nama_dosen':'MUHAMMAD ALFIAN','unit_kerja_dosen':'Teknik','alamat_dosen':'Medan','telepon_dosen':'081100000','password_dosen':''}
r=post(sd,f'/dosen/dosen_profile_ubah_code.php?nip_dosen={DOS}',dict(PROF,pendidikan_terakhir='XX'))
check('profil: pendidikan tak dikenal ditolak',sql(f"select coalesce(pendidikan_terakhir,'') from dosen where nip_dosen='{DOS}'")=='')
r=post(sd,f'/dosen/dosen_profile_ubah_code.php?nip_dosen={DOS}',dict(PROF,pendidikan_terakhir='S2',tmt_dosen_tetap='2999-01-01'))
check('profil: tanggal masa depan ditolak',sql(f"select coalesce(tmt_dosen_tetap,'') from dosen where nip_dosen='{DOS}'")=='')
r=post(sd,f'/dosen/dosen_profile_ubah_code.php?nip_dosen={DOS}',dict(PROF,pendidikan_terakhir='S2',tmt_dosen_tetap='2016-01-01',ak_kumulatif='900',ak_penelitian_kumulatif='400',skp_baik='1',uji_kompetensi='1'))
check('profil tersimpan',sql(f"select pendidikan_terakhir,ak_kumulatif,skp_baik,sertifikat_pendidik from dosen where nip_dosen='{DOS}'")=='S2\t900\t1\t0')
t=page(sd,f'/dosen/dosen_pengajuan_tambah_berkas.php?{P2}')
check('Profesor dengan S2: syarat pendidikan S3 gagal','Jenjang Profesor mensyaratkan pendidikan S3' in t)
check('AK kumulatif dihitung (900 + berkas 0 >= 850)','Total angka kredit ke Guru Besar IV/d' in t and '900 / 850' in t)
check('masa dosen tetap > 10 tahun: terpenuhi',re.search(r'Masa kerja sebagai dosen tetap.{0,400}?(\d+) th',t,re.S) is not None)
r=post(sd,f'/dosen/dosen_profile_ubah_code.php?nip_dosen={DOS}',dict(PROF,pendidikan_terakhir='S3',tmt_dosen_tetap='2016-01-01',ak_kumulatif='900',ak_penelitian_kumulatif='400',skp_baik='1',uji_kompetensi='1',sertifikat_pendidik='1'))
t=page(sd,f'/dosen/dosen_pengajuan_tambah_berkas.php?{P2}')
check('S3: pendidikan terpenuhi','Jenjang Profesor mensyaratkan pendidikan' not in t)
check('kirim Profesor ditolak: berkas 0 dan publikasi 0 / 2', '0 / 2 memenuhi' in t)

print('[C. aturan jabatan oleh pegawai]')
t=page(sp,f'/pegawai/pegawai_aturan.php?nip_pegawai={PEG}')
check('halaman aturan tampil dengan 3 jenjang','Lektor Kepala' in t and 'Profesor' in t and 'Sesuai juknis' in t)
r=post(sp,f'/pegawai/pegawai_aturan_ubah_code.php?nip_pegawai={PEG}',{'min_tahun_jabatan[Lektor]':'2','min_tahun_jabatan[Lektor Kepala]':'x','min_tahun_jabatan[Profesor]':'0','min_tahun_dosen_tetap[Lektor]':'0','min_tahun_dosen_tetap[Lektor Kepala]':'0','min_tahun_dosen_tetap[Profesor]':'10','jumlah_publikasi[Lektor]':'1','jumlah_publikasi[Lektor Kepala]':'1','jumlah_publikasi[Profesor]':'2'},role='pegawai')
check('isian bukan angka ditolak',sql("select min_tahun_jabatan from aturan_jabatan where jenjang='Lektor Kepala'")=='2')
r=post(sd,f'/pegawai/pegawai_aturan_ubah_code.php?nip_pegawai={PEG}',{'min_tahun_jabatan[Lektor]':'0'})
check('dosen tidak bisa mengubah aturan',sql("select min_tahun_jabatan from aturan_jabatan where jenjang='Lektor'")=='2' and r.status_code in (302,403))
d={f'{k}[{j}]':v for j,vals in {'Lektor':('2','0','1'),'Lektor Kepala':('2','0','1'),'Profesor':('0','10','2')}.items() for k,v in zip(('min_tahun_jabatan','min_tahun_dosen_tetap','jumlah_publikasi'),vals)}
d['wajib_publikasi[Lektor]']='1'; d['wajib_publikasi[Profesor]']='1'    # Lektor Kepala: publikasi tidak wajib lagi
r=post(sp,f'/pegawai/pegawai_aturan_ubah_code.php?nip_pegawai={PEG}',d,role='pegawai')
check('wajib_publikasi Lektor Kepala dimatikan, ditandai disesuaikan institusi',sql("select wajib_publikasi,sumber like '%diubah institusi%' from aturan_jabatan where jenjang='Lektor Kepala'")=='0\t1')
sql("delete from publikasi where id_pengajuan=26")
sql("insert into pengajuan (id_kum,nip_dosen,nip_pegawai,nip_penilai_1,nip_penilai_2,tanggal_pengajuan,jabatan_asal,tanggal_sk,jabatan_tujuan,dokumen_pendukung,status_pengajuan,total_pak_akhir) values (6,'"+DOS+"','','','',CURRENT_DATE,'Lektor III/d','2015-01-01','Lektor Kepala IV/b','https://x.id','BELUM DIKIRIM',0)")
ID3=sql("select max(id_pengajuan) from pengajuan")
sql(f"insert into berkas_pak (id_pengajuan,kode_rubrik,bukti_berkas,status_berkas,volume,poin_1,poin_2,poin_akhir,catatan_berkas) values ({ID3},1,'https://x.id','',1,10,10,10,'')")
t=page(sd,f'/dosen/dosen_pengajuan_tambah_berkas.php?nip_dosen={DOS}&id_pengajuan={ID3}')
check('publikasi tidak wajib: baris berlabel bukan Wajib dan tidak memblokir',re.search(r'Syarat khusus publikasi ke Lektor Kepala(?! <span class="nx-kl-tag">)',t) is not None)
print(f'\nHASIL: {ok} lulus, {fail} gagal')
