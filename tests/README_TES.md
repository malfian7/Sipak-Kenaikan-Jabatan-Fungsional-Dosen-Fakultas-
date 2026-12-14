# Uji otomatis SIPAK

Paket ini berisi 13 kelompok uji (sekitar 420 pemeriksaan) yang menjalankan aplikasi sungguhan lewat HTTP dan memeriksa database. Gunakan setelah mengubah kode, memindahkan server, atau sebelum menyerahkan ke pembeli.

## Aman untuk data produksi
- Aplikasi disalin ke folder sementara; folder asli tidak diubah.
- Database yang dipakai bernama `sipak_tes` (nama harus diawali `sipak_tes`), dibuat dari `fixture/sipak_awal.sql` lalu dihapus setelah selesai. Database `sipak` produksi tidak pernah disentuh.
- Server PHP sementara berjalan di `127.0.0.1:8099` dan mati sendiri.

## Kebutuhan
- Python 3.8 atau lebih baru dan paket `requests` (`pip install requests`)
- PHP CLI dan klien `mysql` (sudah ada di XAMPP: `C:\xampp\php\php.exe`, `C:\xampp\mysql\bin\mysql.exe`; dicari otomatis)
- MySQL/MariaDB menyala, akun yang boleh membuat database (root XAMPP cukup)

## Cara menjalankan
Windows + XAMPP: nyalakan MySQL, klik dua kali `jalankan_tes.bat`.
Atau dari terminal di folder `tests`:

    python jalankan_tes.py
    python jalankan_tes.py --user root --pass KATASANDI       # bila root memakai sandi
    python jalankan_tes.py --php "D:\php\php.exe" --mysql "D:\mysql\bin\mysql.exe"
    python jalankan_tes.py --hanya t01 t08                    # sebagian uji (awalan nama berkas)
    python jalankan_tes.py --http-port 8200                   # bila port 8099 dipakai
    python jalankan_tes.py --multi                            # t01-t11 dalam mode multi-fakultas (satu fakultas terdaftar)
    python jalankan_tes.py --simpan                           # jangan hapus database/salinan, untuk diperiksa

Hasil akhir: `TOTAL: N pemeriksaan lulus, 0 bermasalah` dan kode keluar 0. Bila ada yang gagal, barisnya ditampilkan dan rincian lengkap ditulis ke `laporan_terakhir.txt`.

## Isi uji
| Berkas | Yang diperiksa |
|---|---|
| t01_keamanan | login, SQL injection, IDOR, metode + CSRF, kepemilikan data, pembatasan percobaan masuk |
| t02_kenaikan_jenjang | syarat angka kredit dan jabatan, Profesor, aturan jabatan |
| t03_rubrik_2026 | rubrik juknis 2026, pembagian antarpenulis, batas nilai penilai |
| t04_alur_pengajuan | alur dosen, pegawai, dua penilai, keputusan akhir |
| t05_riwayat_notifikasi_ekspor | riwayat status, notifikasi, ekspor CSV, lembar usulan |
| t06_pengerasan | utf8mb4, kunci asing, trigger total poin |
| t07_statistik_panduan | halaman Statistik dan Panduan |
| t08_reset_sandi | Kelola Akun, sandi sementara, wajib ganti sandi, log |
| t09_ekspor_filter_cetak_penilai | filter ekspor per status/tanggal, lembar penilaian penilai |
| t10_pengaturan_backup | pengaturan institusi, logo, backup dan pemulihan |
| t11_semua_halaman | membuka semua halaman tiap peran, mencari galat PHP |
| t12_installer | pemasangan baru lewat install.php (lihat catatan) |
| t13_multi_fakultas | SIPAK v2: aktivasi, panel platform, isolasi data antar fakultas, sesi/cookie/domain, nonaktif fakultas, admin fakultas |

## Catatan dan batas
- **t12_installer dilewati otomatis** bila server MySQL sudah punya database bernama `sipak`. Installer sengaja menolak berjalan di atas database SIPAK yang sudah berisi (perlindungan data). Untuk menjalankannya, pakai server/MySQL uji tanpa database `sipak`.
- Urutan penting: t01-t04 mulai dari data segar; t05-t11 memakai data hasil t04. Jangan menjalankan `--hanya t05` tanpa t04 kecuali Anda biarkan penjalan menyiapkannya (otomatis).
- Uji tampilan di peramban (pemeriksaan CSP dan layar sempit) tidak ikut karena butuh Playwright.
- Data uji di `fixture/sipak_awal.sql` adalah data contoh yang sama dengan `install/demo.sql`. Ubah nilai tetap di berkas uji (NIP contoh, nomor pengajuan) bila fixture diganti.
- Skrip diuji di Linux (PHP 8.3, MariaDB 10.11). Belum dicoba langsung di Windows/XAMPP; bila ada masalah jalur, berikan lokasi `--php` dan `--mysql` secara eksplisit.
