# 03 Tahun ajaran dan semester

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC02 · Data pendukung aktivitas 02 dan 05

> Sebagai administrator, saya ingin memilih semester kerja agar semua transaksi dan rekap mengacu ke periode yang tepat.

## Kondisi saat ini

Admin membuka [Tahun ajaran](../../resources/js/pages/academic-years.tsx) dari dashboard atau menu samping. [Pengelola periode](../../app/Http/Controllers/AcademicYearController.php) memeriksa rentang, melindungi periode terpakai dan mengalihkan semester dalam transaksi. [Migrasi periode](../../database/migrations/2027_01_01_000019_enforce_academic_periods.php) membatasi satu semester aktif dan memeriksa tanggal saat presensi, keterlambatan atau pelanggaran ditambah atau diperbarui di MySQL dan SQLite.

Pilih semester untuk memuat kelas dan rekap jumlah transaksi pada semester tersebut. Periksa daftar siswa berdasarkan tanggal penempatan. Jika belum ada kelas atau ada kelas tanpa siswa aktif, admin harus menandai konfirmasi tambahan sebelum aktivasi. Perubahan semester tercatat di `academic_year_events` bersama ID admin dan keadaan sebelum serta sesudah perubahan. Laporan terperinci mengikuti [modul laporan](13-reports.md).

[Migrasi perlindungan riwayat](../../database/migrations/2027_01_01_000020_protect_academic_history.php) menolak rentang bertumpuk, penyempitan yang mengeluarkan transaksi dan pemindahan transaksi antarsemester. Jalankan `php tests/Integration/mysql-academic-years.php` untuk menguji dua aktivasi paralel di skema MySQL sementara. Akun pengujian memerlukan izin membuat dan menghapus skema tersebut.

## Kebutuhan fungsional

| ID    | Dasar     | Perilaku yang diharapkan                                                                                                                                                                      |
| ----- | --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| TA-01 | Rancangan | Kelola tahun ajaran dan semester sebagai acuan kelas, presensi dan kejadian.                                                                                                                  |
| TA-02 | Usulan    | Nama wajib maksimal 20 karakter. Tanggal awal tidak melewati akhir. Rentang antarsemester tidak boleh beririsan, termasuk tanggal batas.                                                      |
| TA-03 | Usulan    | Izinkan satu periode aktif di sekolah. Buat periode baru dalam keadaan nonaktif. Saat aktivasi, nonaktifkan periode lama dalam satu transaksi.                                                |
| TA-04 | Usulan    | Batasi pencatatan pada tanggal di periode aktif. Pertahankan akses baca periode lama. Lindungi periode yang sudah dirujuk dari penghapusan atau perubahan yang membatalkan tanggal transaksi. |

## Alur layar dan aturan bisnis

Daftar menampilkan tahun, Ganjil atau Genap, rentang tanggal dan penanda aktif. Admin menambah semester, menyiapkan kelas dan meninjau kesiapan daftar siswa sebelum mengonfirmasi peralihan. Tampilkan nama periode yang akan diganti.

Tanpa periode aktif, tampilkan petunjuk aktivasi dan nonaktifkan input presensi serta insiden. Filter laporan tetap dapat memilih periode lampau. Aktivasi tidak memindahkan siswa secara otomatis. Koordinasikan penempatan siswa sebelum membuka pencatatan periode baru.

## Kriteria penerimaan MVP

| ID      | Kondisi dan tindakan                                            | Hasil yang diharapkan                                                            |
| ------- | --------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| TA-AC01 | Admin mengulang nama dan semester yang sama                     | Sistem menolak duplikasi meskipun tanggal diubah.                                |
| TA-AC02 | Admin mengisi akhir lebih awal dari awal atau tanggal bertumpuk | Periode tidak disimpan dan konflik ditunjukkan.                                  |
| TA-AC03 | Dua aktivasi diproses bersamaan                                 | Setelah proses selesai paling banyak satu periode aktif.                         |
| TA-AC04 | Petugas mencatat pada hari terakhir lalu satu hari setelahnya   | Tanggal terakhir diterima dan tanggal berikutnya ditolak untuk periode tersebut. |
| TA-AC05 | Admin mengaktifkan semester baru                                | Data lama tetap dapat direkap pada semester asal.                                |

**Modul terkait** · [Kelas dan wali kelas](04-class-management.md) · [Presensi harian dan verifikasi](08-attendance.md) · [Riwayat, rekapitulasi dan laporan](13-reports.md)
