# 02 Akun dan hak akses

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC01, UC03 · Aktivitas 01 dan 06

> Sebagai administrator, saya ingin memberikan kewenangan sesuai tugas dan mencabutnya ketika penugasan berakhir.

## Kondisi saat ini

[Role](../../app/Models/Role.php) memiliki kode unik dan `is_read_only`. [User](../../app/Models/User.php) memiliki satu `role_id` opsional, `officer_type`, `is_active` dan `last_login_at`. [Seeder](../../database/seeders/DatabaseSeeder.php) membuat pengguna contoh. [Uji relasi](../../tests/Feature/SchoolRelationshipsTest.php) memakai kode `teacher`. Tiga kode peran produksi, kebijakan akses dan cakupan tugas belum ditetapkan.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                                                                       |
| ------ | --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| AKS-01 | Rancangan | Admin membuat, mencari dan memperbarui akun, menetapkan satu peran serta mengaktifkan atau menonaktifkan akun. Terapkan matriks akses pada gambaran produk.                                                    |
| AKS-02 | Usulan    | Gunakan kode rancangan ERD `admin`, `guru_petugas` dan `orang_tua` setelah validasi. Jadikan peran wali hanya baca untuk data sekolah. Sediakan proses penyiapan admin pertama tanpa kredensial tetap di kode. |
| AKS-03 | Usulan    | Wajibkan nama, email unik dan peran saat akun sekolah dibuat. Kirim cara aktivasi melalui mekanisme penetapan kata sandi. Nama pengguna opsional harus unik bila diisi.                                        |
| AKS-04 | Usulan    | Terapkan izin tindakan dan cakupan kelas di server. Tolak akun tanpa cakupan. Perubahan profil pribadi tidak boleh menetapkan peran atau status.                                                               |
| AKS-05 | Usulan    | Cegah penghapusan akun sekolah lewat profil dan penonaktifan atau penurunan peran admin aktif terakhir. Catat perubahan izin dan cabut akses lama.                                                             |

## Alur layar dan aturan bisnis

Daftar akun menampilkan nama, peran, penugasan, status dan login terakhir. Admin menyaring akun, membuka detail, meninjau dampak perubahan lalu menyimpan. Tampilkan peringatan bila pengguna masih menjadi wali kelas atau kontak utama. Selesaikan penggantian kontak atau penugasan sebelum mengubah peran terkait.

`officer_type` terdiri dari `duty_teacher`, `counselor`, `student_council`, `homeroom_teacher` dan `student_affairs`. Hanya akun petugas boleh memiliki nilai ini. Jenis petugas tidak otomatis memberikan akses ke seluruh siswa. Untuk D02, usulkan relasi penugasan akun, kelas, tindakan dan periode karena skema sekarang hanya menunjuk wali kelas.

[Profil](../../app/Http/Controllers/Settings/ProfileController.php) saat ini mendukung penghapusan akun. Periksa juga [data bersama Inertia](../../app/Http/Middleware/HandleInertiaRequests.php) agar browser hanya menerima atribut yang diperlukan.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                 | Hasil yang diharapkan                                             |
| -------- | ---------------------------------------------------- | ----------------------------------------------------------------- |
| AKS-AC01 | Admin membuat akun dengan email yang sudah dipakai   | Formulir menandai email dan tidak membuat akun kedua.             |
| AKS-AC02 | Petugas dengan izin kelas VII A meminta daftar VII B | Permintaan ditolak tanpa data VII B.                              |
| AKS-AC03 | Wali mengirim perubahan peran lewat profil           | Peran tetap sama dan wali tidak dapat menulis data sekolah.       |
| AKS-AC04 | Admin mencoba menonaktifkan satu-satunya admin aktif | Operasi dibatalkan dengan penjelasan.                             |
| AKS-AC05 | Admin mencabut tugas petugas yang sedang masuk       | Permintaan berikutnya mengikuti izin baru dan perubahan tercatat. |

**Modul terkait** · [Autentikasi dan sesi](01-authentication.md) · [Kelas dan wali kelas](04-class-management.md) · [Relasi wali dan portal keluarga](06-parent-management.md)
