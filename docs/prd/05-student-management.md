# 05 Data siswa

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC02 · Aktivitas 02–06

> Sebagai administrator, saya ingin memetakan satu identitas siswa ke kelas dan pengenal mesin agar log kehadiran tidak tertukar.

## Kondisi saat ini

[Student](../../app/Models/Student.php) memiliki kelas, NIS (`student_number`), NISN opsional (`national_student_number`), `biometric_user_id` opsional, nama, jenis kelamin dan status. [Migrasi](../../database/migrations/2026_12_31_000004_create_students_table.php) membuat ketiga pengenal unik secara terpisah. Satu `class_id` hanya menyatakan kelas saat ini.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                                                                                                                                               |
| ------ | --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| SIS-01 | Rancangan | Admin mencari berdasarkan NIS atau nama, menyaring kelas dan status, serta membuat dan memperbarui profil siswa.                                                                                                                                                                       |
| SIS-02 | Usulan    | Wajibkan nama maksimal 120 karakter, kelas, NIS maksimal 30 karakter dan jenis kelamin sesuai skema `male` atau `female`. Simpan NIS, NISN dan ID mesin sebagai teks agar nol di depan tetap ada. Batas NISN 20 karakter dan ID mesin 50 karakter. Nilai opsional kosong menjadi null. |
| SIS-03 | Usulan    | Kelola status `active`, `graduated`, `transferred` atau `inactive`. Hanya siswa aktif dengan penempatan sah dapat menerima catatan baru. Gunakan perubahan status untuk mempertahankan riwayat.                                                                                        |
| SIS-04 | Usulan    | Simpan riwayat penempatan efektif per tanggal sebelum mengizinkan perpindahan. Jangan mengubah kelas kejadian yang sudah dicatat. Jika dua pengenal impor menunjuk siswa berbeda, tolak baris.                                                                                         |

## Alur layar dan aturan bisnis

Admin membuka daftar, memilih siswa atau menambah profil, meninjau kelas dan pengenal mesin lalu menyimpan. Saat konflik identitas, tandai kolom terkait dan minta pemeriksaan. Siswa tanpa ID mesin masih dapat dicatat manual atau dipetakan lewat NIS yang tepat.

**Riwayat penempatan D05.** [Migrasi penempatan](../../database/migrations/2027_01_01_000021_create_student_placements.php) mengisi kelas yang diketahui untuk rentang semester kelas tersebut. Perpindahan sebelum migrasi tidak dapat disimpulkan. Admin memilih **Tempatkan siswa** pada kelas tujuan, lalu memasukkan NIS dan tanggal efektif paling lambat hari ini. [Proses perpindahan](../../app/Actions/PlaceStudent.php) menutup penempatan terdahulu paling lambat sehari sebelum tanggal efektif, membuat penempatan baru dan memperbarui `class_id` dalam satu transaksi. Perpindahan yang mengubah kelas transaksi lama ditolak. Daftar siswa dapat ditinjau berdasarkan tanggal.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                             | Hasil yang diharapkan                                                       |
| -------- | ------------------------------------------------ | --------------------------------------------------------------------------- |
| SIS-AC01 | Admin memasukkan NIS 001 dan mengosongkan NISN   | Detail tetap menampilkan 001, siswa lain juga boleh tanpa NISN.             |
| SIS-AC02 | Admin memakai ID mesin yang sudah terhubung      | Penyimpanan ditolak tanpa mengambil alih identitas siswa lain.              |
| SIS-AC03 | Petugas memilih siswa yang sudah pindah sekolah  | Input baru ditolak dan riwayat lama tetap tersedia bagi pengguna berwenang. |
| SIS-AC04 | Siswa pindah dari VII A ke VII B pada 10 Agustus | Rekap 9 Agustus tetap di VII A dan 10 Agustus hanya di VII B.               |

**Modul terkait** · [Tahun ajaran dan semester](03-academic-year.md) · [Kelas dan wali kelas](04-class-management.md) · [Relasi wali dan portal keluarga](06-parent-management.md) · [Perangkat dan impor presensi](07-biometric-device.md)
