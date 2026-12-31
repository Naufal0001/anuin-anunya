# 03 Tahun ajaran dan semester

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC02 · Data pendukung aktivitas 02 dan 05

> Sebagai administrator, saya ingin memilih semester kerja agar semua transaksi dan rekap mengacu ke periode yang tepat.

## Kondisi saat ini

[AcademicYear](../../app/Models/AcademicYear.php) dan [migrasinya](../../database/migrations/2026_12_31_000002_create_academic_years_table.php) menyimpan nama, semester `odd` atau `even`, tanggal awal dan akhir serta `is_active`. Kombinasi nama dan semester unik. Belum ada batas database untuk satu periode aktif.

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
