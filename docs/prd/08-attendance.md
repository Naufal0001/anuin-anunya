# 08 Presensi harian dan verifikasi

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC06, UC07, UC15 · Aktivitas 02, 05 dan 06

> Sebagai guru piket, saya ingin membandingkan daftar kelas dengan log masuk, melengkapi data yang kurang dan mengesahkan presensi hari itu.

## Kondisi saat ini

[Attendance](../../app/Models/Attendance.php) dan [migrasi presensi](../../database/migrations/2026_12_31_000008_create_attendances_table.php) membatasi satu baris per siswa dan tanggal. Terdapat jam masuk dan pulang opsional, sumber, status, catatan serta penanda verifikasi. Belum ada daftar kelas harian, perhitungan jam masuk atau aksi verifikasi.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                                                       |
| ------ | --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PRS-01 | Rancangan | Petugas memilih tanggal dan kelas, memeriksa data impor, mencatat manual atau memperbaiki status beserta keterangan. Sumber meliputi `file_import`, `manual_input` dan kelak `biometric_sync`. |
| PRS-02 | Usulan    | Bentuk daftar dari siswa yang terdaftar pada tanggal tersebut. Bedakan belum ada catatan, draf dan terverifikasi. Ketiadaan log tidak menetapkan alpa.                                         |
| PRS-03 | Usulan    | Gunakan aturan jam masuk D04 yang sama dengan modul keterlambatan. Validasi tanggal, penempatan, status dan waktu di server. Pertahankan sumber asli ketika draf impor dikoreksi.              |
| PRS-04 | Rancangan | Saat diverifikasi, isi `is_verified`, `verified_by` dan `verified_at`. Sediakan rekap per periode untuk sekolah dan wali sesuai cakupan.                                                       |
| PRS-05 | Usulan    | Kunci baris terverifikasi. Hanya baris terverifikasi masuk rekap resmi. Tampilkan presensi terlambat yang belum dilengkapi catatan sebagai pekerjaan petugas.                                  |

## Alur layar dan aturan bisnis

Petugas memilih periode, tanggal dan kelas. Setiap baris memperlihatkan nama, NIS, jam, sumber, status dan keadaan verifikasi. Tampilkan jumlah belum tercatat, draf dan selesai. Saat memilih beberapa baris, tampilkan ringkasan sebelum konfirmasi. Periksa ulang seluruh pilihan sebelum menulis. Jika ada baris berubah sejak dibuka, batalkan kelompok tersebut dan minta pemuatan ulang.

| Status                                            | Ketentuan usulan                                                          |
| ------------------------------------------------- | ------------------------------------------------------------------------- |
| Hadir tepat waktu (`present`)                     | Jam masuk wajib, paling lambat pada batas masuk                           |
| Terlambat (`late`)                                | Jam masuk melewati batas dan dipakai untuk mencatat durasi                |
| Izin (`excused`), sakit (`sick`), alpa (`absent`) | Pilihan eksplisit dengan keterangan wajib dan tanpa jam masuk atau pulang |

Koreksi draf memerlukan alasan. Jika log masuk hendak diganti menjadi izin, minta konfirmasi pengosongan waktu dan simpan nilai semula di riwayat perubahan. Sumber manual ditetapkan oleh server untuk baris baru. Koreksi hasil final memerlukan prosedur D05 yang juga mengatur catatan terkait dan pemberitahuan. Selama prosedur belum disepakati, tampilkan jalur menghubungi penanggung jawab dan blokir penimpaan.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                                     | Hasil yang diharapkan                                                                                   |
| -------- | ------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------- |
| PRS-AC01 | Siswa terdaftar tidak punya log                                          | Daftar menunjukkan belum tercatat, rekap alpa tidak bertambah.                                          |
| PRS-AC02 | Dengan batas 07.00, siswa datang 07.00 dan siswa lain 07.01              | Draf pertama hadir tepat waktu dan kedua terlambat.                                                     |
| PRS-AC03 | Petugas memilih sakit tanpa alasan atau jam pulang lebih awal dari masuk | Formulir menunjukkan letak kesalahan dan tidak memverifikasi data.                                      |
| PRS-AC04 | Guru memverifikasi dua draf sah                                          | Kedua baris memiliki waktu dan identitas verifikator, masuk rekap dan dapat dibaca wali yang terhubung. |
| PRS-AC05 | Dua petugas mengesahkan versi draf yang sama                             | Verifikasi pertama dipertahankan, petugas kedua mendapat informasi bahwa data sudah berubah.            |
| PRS-AC06 | Guru memverifikasi keterlambatan tanpa catatan pembinaan                 | Satu hari terlambat terhitung dan satu tugas pelengkapan muncul tanpa pesan otomatis.                   |

**Modul terkait** · [Tahun ajaran dan semester](03-academic-year.md) · [Data siswa](05-student-management.md) · [Perangkat dan impor presensi](07-biometric-device.md) · [Keterlambatan dan klasifikasi](09-tardiness.md) · [Riwayat, rekapitulasi dan laporan](13-reports.md)
