# 13 Riwayat, rekapitulasi dan laporan

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC07, UC11, UC13, UC13a, UC15, UC16 · Aktivitas 05 dan 06

> Sebagai guru BK, saya ingin melihat urutan kejadian seorang siswa dan membandingkannya dengan rekap kelas agar tindak lanjut didasarkan pada catatan yang dapat diperiksa.

## Kondisi saat ini

Menu **Laporan dan riwayat** di `/reports` menyediakan rekap dan ekspor PDF serta Excel untuk admin dan petugas dengan izin `reports`. Izin `history` membuka linimasa internal secara terpisah. Jika cakupan kedua izin berbeda, linimasa dari rekap hanya memuat kejadian di kelas dengan kedua izin. Pilih **Riwayat siswa** untuk melihat seluruh kelas dengan izin riwayat. Portal wali menampilkan ringkasan yang disetujui untuk anak tertaut.

Rekap memakai penempatan pada tanggal kejadian. Unduhan menghitung ulang semua halaman sesuai filter dan memeriksa kembali izin pengguna. Atur nama sekolah melalui `SCHOOL_NAME`. Jalankan `php artisan test --filter=ReportTest` untuk menguji rekap, batas waktu WIB, perpindahan kelas, hak akses, dan ekspor.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                                                           |
| ------ | --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| LAP-01 | Rancangan | Tampilkan laporan presensi, keterlambatan, pelanggaran atau gabungan per siswa, kelas atau sekolah sesuai izin. Saring semester dan rentang tanggal.                                               |
| LAP-02 | Rancangan | Satukan riwayat keterlambatan dan pelanggaran per siswa dalam linimasa berisi waktu, kategori dan tindak lanjut. Portal memakai cakupan dan kolom khusus wali.                                     |
| LAP-03 | Usulan    | Tampilkan unit hitung, pilihan filter, ringkasan dan rincian berpaginasi. Jumlah keseluruhan mengikuti semua hasil yang memenuhi filter. Validasi ulang akses saat membuka detail.                 |
| LAP-04 | Usulan    | Gunakan kelas saat tanggal kejadian dan presensi yang sudah terverifikasi. Hitung setiap sumber secara terpisah sebelum menggabungkan hasil. Tandai catatan terlambat yang masih perlu dilengkapi. |
| LAP-05 | Lanjutan  | Sediakan PDF siap cetak dan Excel dengan identitas sekolah, periode, cakupan, waktu pembuatan serta hasil sesuai filter. Periksa izin saat membuat dan mengunduh berkas.                           |

## Alur layar dan aturan bisnis

### Alur penelusuran

Pilih jenis laporan → pilih semester dan tanggal awal sampai akhir → tentukan cakupan → tampilkan → buka baris siswa → telusuri linimasa. Pertahankan filter saat kembali. Jika tanggal terbalik atau melewati semester, tampilkan kesalahan spesifik. Jika hasil kosong, tampilkan pilihan untuk mengubah filter.

| Tampilan      | Isi                                                                                                                                                                       |
| ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Presensi      | Hari-siswa untuk tiap status, hadir total, jumlah terverifikasi dan draf terpisah bagi petugas                                                                            |
| Keterlambatan | Hari terlambat terverifikasi, jumlah catatan, kategori, total menit dari catatan dan jumlah belum dilengkapi                                                              |
| Pelanggaran   | Jumlah kasus per kelompok, tingkat dan status pembinaan                                                                                                                   |
| Gabungan      | Satu baris per siswa dalam cakupan kelas, dengan kolom terpisah untuk presensi dan kedua jenis kejadian                                                                   |
| Linimasa      | Urutkan berdasarkan waktu lokal terbaru. Gunakan jam tiba untuk keterlambatan dan jam kejadian untuk pelanggaran. Jika sama, urutkan berdasarkan jenis dan ID agar stabil |

Hindari penggandaan ketika satu hari memiliki beberapa pelanggaran. Jumlah baris presensi per status harus sama dengan total terverifikasi. Hitung hadir total hanya dari tepat waktu dan terlambat. Jangan menjumlahkan kolom subtotal ke total kedua kali. Riwayat memuat satu entri per kejadian, tanpa membuat entri tambahan dari status `late`. Tidak ada persentase kehadiran terhadap hari belajar sampai kalender efektif disepakati.

**Uji lanjutan ekspor.** Dengan filter yang sama, cocokkan seluruh jumlah dan urutan dengan layar, termasuk halaman kedua. Periksa pemenggalan saat cetak dan pastikan NIS 001 tetap berupa teks. Setelah izin dicabut, unduhan lama harus ditolak.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                                                   | Hasil yang diharapkan                                                                          |
| -------- | -------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| LAP-AC01 | Satu siswa memiliki satu presensi terlambat, satu catatan 10 menit dan dua pelanggaran | Rekap menghitung 1 hari hadir, 1 terlambat, 10 menit, 2 kasus dan 3 entri linimasa.            |
| LAP-AC02 | Rentang mencakup dua tanggal batas dan satu kejadian sesudahnya                        | Kedua batas disertakan, kejadian setelah akhir tidak dihitung.                                 |
| LAP-AC03 | Guru mengakses siswa di luar cakupannya lewat filter atau detail                       | Tidak ada identitas, angka ringkasan atau rincian yang terungkap.                              |
| LAP-AC04 | Pengguna berpindah halaman hasil                                                       | Total tetap, urutan stabil dan filter tidak berubah.                                           |
| LAP-AC05 | Wali membuka riwayat anak terkait                                                      | Hanya ringkasan yang diizinkan ditampilkan, tanpa catatan internal dan kontrol ekspor sekolah. |

**Modul terkait** · [Data siswa](05-student-management.md) · [Relasi wali dan portal keluarga](06-parent-management.md) · [Presensi harian dan verifikasi](08-attendance.md) · [Keterlambatan dan klasifikasi](09-tardiness.md) · [Pelanggaran dan pembinaan](10-violation.md) · [Dashboard kedisiplinan](12-dashboard.md)
