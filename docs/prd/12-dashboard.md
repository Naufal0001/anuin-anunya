# 12 Dashboard kedisiplinan

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC12 · Aktivitas 01–05

> Sebagai guru piket, saya ingin mengetahui kelas yang belum selesai diverifikasi dan menelusuri siswa yang memerlukan tindak lanjut dari satu layar.

## Kondisi saat ini

[Rute dashboard](../../routes/web.php) digunakan oleh akun yang masuk dan terverifikasi. [Halaman React](../../resources/js/pages/dashboard.tsx) masih berisi `PlaceholderPattern`. [Pengujian dashboard](../../tests/Feature/DashboardTest.php) memeriksa akses dasar. Angka kedisiplinan dan pembatasan cakupan per peran belum tersedia.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                                                    |
| ------ | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| DSB-01 | Rancangan | Admin dan petugas melihat ringkasan visual presensi, keterlambatan dan pelanggaran. Arahkan wali ke portal keluarga.                                                                        |
| DSB-02 | Usulan    | Gunakan hari ini menurut waktu sekolah sebagai tampilan awal, dengan filter periode, tanggal dan kelas yang diizinkan. Jika hari ini di luar periode, minta pengguna memilih tanggal valid. |
| DSB-03 | Usulan    | Pisahkan pekerjaan tertunda dari hasil terverifikasi. Kartu ringkasan membuka daftar sumber dengan cakupan dan filter yang sama.                                                            |
| DSB-04 | Usulan    | Tampilkan tren harian untuk rentang beberapa hari, tabel angka pendamping dan waktu pembaruan. Ambil ulang data setelah perubahan tersimpan atau pengguna memuat ulang.                     |

## Alur layar dan aturan bisnis

### Susunan layar dan definisi angka

Baris pertama memuat periode, tanggal dan kelas. Lanjutkan dengan kartu ringkasan, pekerjaan petugas, grafik per hari serta tautan ke rincian. Untuk layar sempit, susun kartu secara vertikal. Tampilkan pesan terpisah untuk tanpa data, tanpa penugasan, sedang memuat dan gagal memuat.

| Indikator               | Cara menghitung                                                                                              |
| ----------------------- | ------------------------------------------------------------------------------------------------------------ |
| Hadir total             | Jumlah baris `present` + `late` terverifikasi. Tampilkan pecahan tepat waktu dan terlambat                   |
| Izin, sakit dan alpa    | Masing-masing jumlah baris terverifikasi dengan status terkait                                               |
| Belum tercatat dan draf | Pada tampilan satu tanggal, hitung siswa terdaftar tanpa baris dan baris belum terverifikasi secara terpisah |
| Perlu catatan terlambat | Presensi `late` terverifikasi tanpa catatan keterlambatan                                                    |
| Catatan keterlambatan   | Jumlah catatan keterlambatan tersimpan berdasarkan tanggal kejadian                                          |
| Pelanggaran             | Jumlah kasus berdasarkan waktu kejadian lokal. Kasus terbuka adalah `recorded` + `under_guidance`            |

Untuk rentang beberapa hari, labeli presensi dengan satuan **hari-siswa**. Satu siswa yang hadir pada dua hari menyumbang dua hari-siswa. Tampilkan angka pekerjaan harian hanya pada tanggal tunggal karena kalender hari efektif belum tersedia. Hari tanpa data diberi penanda tersendiri. Gunakan definisi agregasi yang sama dengan laporan.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                               | Hasil yang diharapkan                                                          |
| -------- | ------------------------------------------------------------------ | ------------------------------------------------------------------------------ |
| DSB-AC01 | Satu hadir tepat waktu, satu terlambat terverifikasi dan satu draf | Hadir total 2, terlambat 1 dan draf 1. Tidak ada penghitungan ganda.           |
| DSB-AC02 | Guru melengkapi satu catatan keterlambatan                         | Pekerjaan tertunda turun satu, catatan naik satu dan hadir total tetap.        |
| DSB-AC03 | Satu siswa memiliki dua kasus lalu satu diselesaikan               | Pelanggaran 2 dan terbuka 1.                                                   |
| DSB-AC04 | Petugas memilih kelas dan membuka kartu terlambat                  | Daftar hanya memuat baris terverifikasi sesuai filter dengan jumlah yang sama. |
| DSB-AC05 | Rentang tidak memiliki data                                        | Tampil keterangan kosong tanpa persentase atau grafik yang menyesatkan.        |

**Modul terkait** · [Akun dan hak akses](02-user-and-role-management.md) · [Presensi harian dan verifikasi](08-attendance.md) · [Keterlambatan dan klasifikasi](09-tardiness.md) · [Pelanggaran dan pembinaan](10-violation.md) · [Riwayat, rekapitulasi dan laporan](13-reports.md)
