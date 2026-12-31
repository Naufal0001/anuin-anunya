# 14 Rencana pengujian black-box

[Indeks dan peta jurnal](README.md) · [Aturan bersama](00-product-overview.md)

**Status** — Rencana uji untuk bagian 3.4 draf jurnal. Seluruh kasus BB di bawah belum dijalankan. Kolom hasil yang diharapkan adalah acuan penguji. Isi bukti dan hasil aktual setelah fitur dapat dijalankan.

## Bukti awal dari repositori

Pada pemeriksaan awal, `php artisan test --compact --no-ansi` dengan SQLite di memori menghasilkan **43 pengujian lulus dan 162 asersi**. [Uji relasi](../../tests/Feature/SchoolRelationshipsTest.php) membuat data contoh melalui model dan memeriksa keterkaitan objek sekolah. [Uji dashboard](../../tests/Feature/DashboardTest.php) memeriksa pengalihan tamu dan akses pengguna terautentikasi. Pengujian tersebut belum menguji alur kerja sekolah melalui antarmuka, koneksi mesin, pengiriman eksternal atau penerimaan oleh mitra.

## Data simulasi

Semua identitas, jadwal dan ambang berikut fiktif. Gunakan lingkungan pengujian terpisah dengan pengiriman eksternal dimatikan. Siapkan ulang kondisi awal setiap kasus, kecuali langkah yang secara eksplisit meminta hasil kasus lain.

| Objek       | Nilai uji                                                                                                                                                            |
| ----------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Periode     | 2026/2027 Ganjil, 1 Juli–31 Desember 2026, aktif. Tanggal uji D = Senin, 3 Agustus 2026, waktu sekolah WIB                                                           |
| Petugas     | A sebagai administrator. G sebagai guru dengan izin verifikasi, pencatatan, pembinaan dan laporan VII A. X sebagai akun nonaktif. Semua email uji sudah diverifikasi |
| VII A       | Ayu, NIS 001, ID M01. Bima, 002, M02. Citra, 003, M03. Semua aktif dan sudah ditempatkan sejak 1 Juli                                                                |
| VII B       | Danu, 004, M04, aktif. Tidak ada siswa bernomor 999                                                                                                                  |
| Wali        | W1 kontak utama Ayu dan Bima. W2 kontak utama Danu. Citra belum memiliki kontak utama                                                                                |
| Waktu       | Jadwal 07.00, toleransi nol. Sebelum pengujian tidak ada presensi atau kejadian kecuali data prasyarat                                                               |
| Kategori    | D1 selama 1–10 menit tanpa pesan, D2 mulai 11 menit tanpa pesan, F3 minimal 3 kali dalam 7 hari dengan pesan. F3 diprioritaskan atas D1 dan D2                       |
| Pelanggaran | P1 atribut tidak lengkap dengan pesan. P2 pelanggaran tata tertib tanpa pesan. Kedua kategori aktif                                                                  |
| Masukan     | Gunakan blok CSV simulasi pada [Perangkat dan impor presensi](07-biometric-device.md). Simpan sebagai UTF-8. Nomor baris dimulai dari header sebagai baris 1         |

### Keadaan acuan untuk rekonsiliasi

Gunakan urutan berikut jika kasus menyebut **data acuan**. Seluruh waktu berada pada D.

1. Impor CSV simulasi. Verifikasi Ayu pukul 07.10 dan Bima pukul 07.00. Catat Citra sakit dengan keterangan, lalu verifikasi. Biarkan Danu tanpa presensi.
2. Lengkapi catatan Ayu dengan alasan simulasi “Kendala perjalanan” dan kategori otomatis D1. Jangan tambahkan riwayat tanggal sebelumnya.
3. Catat P1 pukul 07.15 dan P2 pukul 09.00 untuk Ayu. Biarkan keduanya berstatus tercatat. Proses antrean pemberitahuan.

| Siswa VII A | Tepat waktu | Terlambat | Sakit | Izin  | Alpa  | Menit tercatat | Kasus | Pesan baru |
| ----------- | ----------- | --------- | ----- | ----- | ----- | -------------- | ----- | ---------- |
| Ayu         | 0           | 1         | 0     | 0     | 0     | 10             | 2     | 1          |
| Bima        | 1           | 0         | 0     | 0     | 0     | 0              | 0     | 0          |
| Citra       | 0           | 0         | 1     | 0     | 0     | 0              | 0     | 0          |
| **Total**   | **1**       | **1**     | **1** | **0** | **0** | **10**         | **2** | **1**      |

Hadir total 2 hari-siswa dari 3 presensi terverifikasi. Linimasa Ayu berisi P2, P1 dan D1 dalam urutan terbaru. Hanya P1 menghasilkan pesan untuk W1. Danu tidak otomatis masuk alpa.

## Kasus lintas modul

| ID    | Acuan                         | Tindakan penguji                                                                                                                                                             | Hasil yang diharapkan                                                                                                                                   |
| ----- | ----------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| BB-01 | AUT-01, AKS-01                | Login terpisah sebagai A, G, W1 dan X                                                                                                                                        | A dan G melihat dashboard sesuai cakupan, W1 masuk portal, X ditolak                                                                                    |
| BB-02 | TA-03, KLS-02, SIS-02, WAL-01 | A membentuk data awal, mencoba duplikasi VII A dan NIS 001 lalu menautkan W1 ke dua anak                                                                                     | Satu semester aktif, duplikasi ditolak, W1 memiliki dua pilihan anak                                                                                    |
| BB-03 | IMP-02, IMP-03                | A mengunggah CSV, memeriksa pratinjau lalu menyetujui                                                                                                                        | Ada dua draf dan satu kegagalan baris 4, pemicu A dan ringkasan proses dapat dilihat                                                                    |
| BB-04 | IMP-04, PRS-02                | Setelah BB-03 ulangi berkas yang sama lalu buka daftar VII A sebagai G                                                                                                       | Dua draf tanpa duplikasi, Citra belum tercatat dan jumlah alpa nol                                                                                      |
| BB-05 | PRS-03, PRS-04, PRS-05        | Setelah BB-03 bandingkan rekap W1 sebelum dan sesudah langkah 1 data acuan                                                                                                   | Draf tidak tampil di portal. Setelah verifikasi, Ayu terlambat, Bima tepat waktu, Citra sakit hanya terlihat di daftar G. Satu tugas pelengkapan muncul |
| BB-06 | TLT-03, TLT-04                | Kerjakan langkah 1 dan 2 data acuan. Ulangi simpan untuk presensi Ayu                                                                                                        | D1, 10 menit, satu catatan, tanpa pesan dan tugas pelengkapan selesai                                                                                   |
| BB-07 | TLT-01, TLT-05, NTF-01        | Uji terpisah dengan presensi terlambat Ayu terverifikasi 27, 28 Juli dan 31 Juli. Tambah dan verifikasi 3 Agustus pukul 07.05, lengkapi catatan terakhir lalu proses antrean | Tanggal 27 Juli di luar jendela. Frekuensi 3, F3 mengungguli D1, satu pesan baru untuk kejadian 3 Agustus                                               |
| BB-08 | PLG-02, PLG-04, NTF-03        | Gunakan data acuan, G memulai pembinaan P1 dan menyelesaikannya dengan hasil                                                                                                 | Dua kasus tetap ada, satu terbuka, satu selesai. Perubahan status tidak membuat pesan tambahan                                                          |
| BB-09 | DSB-02, DSB-03                | Dengan data acuan, G memilih D dan VII A lalu membuka rincian setiap kartu                                                                                                   | Nilai cocok dengan tabel, dua kasus terbuka, tidak ada draf atau tugas pelengkapan, VII B tidak muncul                                                  |
| BB-10 | WAL-03, WAL-04, LAP-02        | Dengan data acuan, W1 melihat Ayu, berganti ke Bima, mencoba membuka Danu dan mengubah presensi                                                                              | Ayu punya tiga entri, Bima tanpa entri, data Danu dan aksi tulis ditolak                                                                                |
| BB-11 | LAP-01, LAP-04                | Dengan data acuan, A memilih laporan gabungan VII A pada D, membuka Ayu dan membandingkan hasil dengan dashboard                                                             | Tiga baris siswa, angka sesuai tabel acuan, satu hari hadir untuk Ayu dan tiga entri berurutan P2, P1, D1                                               |
| BB-12 | LAP-03, NFR-02                | Dengan data acuan tambahkan satu P2 untuk Bima pada 4 Agustus 00.05 WIB. Bandingkan laporan tanggal 3 dan 4, kemudian balik tanggal awal dan akhir                           | Tanggal 3 tetap dua kasus, tanggal 4 satu kasus. Rentang terbalik ditolak                                                                               |
| BB-13 | NTF-02, NTF-04, NTF-05        | Dengan data acuan, W1 membuka pesan P1 dua kali. Catat P1 terpisah untuk Citra tanpa wali utama                                                                              | Waktu baca pertama tetap, pesan W1 tidak bertambah. Kasus Citra tersimpan dan peringatan kontak muncul bagi A                                           |
| BB-14 | AKS-04, WAL-04, NFR-01        | Dengan data acuan, A mencabut hubungan W1 dengan Ayu saat sesi aktif. W1 memuat ulang detail, riwayat dan pesan Ayu. G meminta laporan VII B                                 | W1 tidak memperoleh data Ayu, akses Bima tetap ada. G tidak memperoleh data VII B                                                                       |

## Pencatatan hasil dan evaluasi

Salin satu baris untuk setiap percobaan. Catat versi kode, tanggal, penguji, lingkungan, perangkat, ukuran layar dan kondisi data. Gunakan akun dan gambar anonim. Uji ulang semua kasus gagal pada versi perbaikan dengan tetap menyimpan hasil awal.

| ID dan percobaan | Versi dan tanggal | Penguji dan peran | Hasil aktual | Status      | Bukti anonim | Temuan dan tindak lanjut |
| ---------------- | ----------------- | ----------------- | ------------ | ----------- | ------------ | ------------------------ |
| BB-01 / 1        | —                 | —                 | —            | Belum diuji | —            | —                        |

- **Lulus** berarti semua hasil yang diharapkan teramati. **Gagal** berarti ada selisih. **Terhalang** berarti prasyarat tidak tersedia. Pisahkan kasus belum diuji dan terhalang dari persentase lulus.
- Laporkan jumlah lulus dibagi jumlah kasus yang sudah memiliki hasil lulus atau gagal, gunakan hasil terakhir tiap ID. Sertakan cakupan kasus yang dieksekusi dari total rencana. Bila belum ada eksekusi, tulis “belum diukur”.
- Lengkapi 14 kasus lintas modul dengan kriteria penerimaan setiap PRD dan NFR-01 sampai NFR-07. Untuk uji pengguna, catat tugas, durasi, kebutuhan bantuan dan umpan balik per peran. Pisahkan pengamatan dari saran perbaikan.
- Usulan syarat penerimaan MVP adalah seluruh kasus wajib lulus, bukti dapat ditelusuri dan tidak ada kebocoran data, kehilangan riwayat atau selisih rekap yang belum diselesaikan. Laporkan fitur lanjutan secara terpisah.
- Untuk jurnal, sertakan tangkapan layar yang diizinkan, hasil aktual, keterbatasan pengujian dan keputusan mitra. Tandai integrasi sebagai simulasi sampai tersedia pengujian pada perangkat sekolah.
