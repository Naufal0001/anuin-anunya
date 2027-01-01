# 01 Autentikasi dan sesi

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC01 · Aktivitas 01

> Sebagai pengguna sekolah, saya ingin masuk dengan akun yang diberikan sekolah, memulihkan akses jika perangkat hilang, dan menjaga data siswa saat komputer dipakai bersama.

## Cakupan dan keputusan produk

Sekolah mengelola akun melalui **Akun dan izin**. Registrasi publik dan penghapusan akun lewat profil ditutup. Identitas login adalah email unik yang dinormalisasi menjadi huruf kecil. Kolom `username` bersifat opsional.

| Peran             | Autentikasi dua faktor (2FA)                 | Batas tanpa aktivitas | Tujuan setelah masuk                                                    |
| ----------------- | -------------------------------------------- | --------------------- | ----------------------------------------------------------------------- |
| Admin             | Wajib, termasuk admin lama dan hasil promosi | 15 menit              | Dashboard                                                               |
| Guru atau petugas | Opsional                                     | 30 menit              | Dashboard jika ada izin kelas aktif, selebihnya halaman tanpa penugasan |
| Orang tua         | Opsional                                     | 60 menit              | Portal anak yang terhubung                                              |
| Akun tanpa peran  | Tidak membuka data sekolah                   | 15 menit              | Halaman tanpa penugasan                                                 |

## Kebutuhan fungsional

| ID     | Perilaku sistem                                                                                                                                                                                                                |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| AUT-01 | Verifikasi email login, kata sandi, status akun, dan faktor kedua yang berlaku. Setelah autentikasi selesai, catat `last_login_at` dan arahkan sesuai hak akses.                                                               |
| AUT-02 | Batasi percobaan login hingga lima kali per menit per kombinasi email dan IP, serta tantangan 2FA hingga lima kali per menit per akun yang sedang masuk. Gunakan pesan kegagalan umum.                                         |
| AUT-03 | Tolak pendaftaran mandiri. Periksa izin pada server untuk setiap permintaan data, termasuk tujuan yang diminta sebelum login.                                                                                                  |
| AUT-04 | Tolak akun nonaktif. Cabut sesi database saat penonaktifan dan promosi menjadi admin. Logout mengakhiri sesi yang sedang digunakan.                                                                                            |
| AUT-05 | Wajibkan pemasangan dan konfirmasi autentikator untuk admin yang belum menyelesaikan 2FA. Blokir akses sekolah dan penonaktifan 2FA oleh admin sendiri.                                                                        |
| AUT-06 | Minta kata sandi pelaku saat menyimpan akun, termasuk pembuatan, perubahan peran, status, izin kelas, template izin, reset kata sandi dan reset 2FA. Minta kata sandi saat pengguna mengubah email atau kata sandinya sendiri. |
| AUT-07 | Terapkan batas sesi di server, tampilkan peringatan dua menit sebelum berakhir dan sediakan pilihan **Lanjutkan sesi** atau **Keluar**.                                                                                        |
| AUT-08 | Terapkan kebijakan kata sandi pada pembuatan, penggantian dan pemulihan. Cabut sesi lain saat pengguna mengganti kata sandi.                                                                                                   |
| AUT-09 | Catat peristiwa keamanan tanpa menyimpan isi formulir, kata sandi, kode autentikator, kunci rahasia, token atau kode pemulihan.                                                                                                |

## Alur masuk dan pemasangan 2FA

1. Masukkan email dan kata sandi. Pengguna yang lupa kata sandi menghubungi admin sekolah.
2. Jika 2FA aktif, masukkan kode enam digit dari aplikasi autentikator atau satu kode pemulihan yang belum dipakai. Kode pemulihan yang dipakai tidak berlaku lagi.
3. Admin tanpa 2FA masuk ke tahap pemasangan. Konfirmasikan kata sandi, pindai QR, lalu masukkan kode autentikator. Selama tahap ini, server membatasi akses ke pemasangan, konfirmasi identitas, pengelolaan waktu sesi dan logout.
4. Setelah konfirmasi, simpan delapan kode pemulihan di tempat aman. Guru dan orang tua dapat mengelola 2FA melalui pengaturan keamanan. Admin tidak dapat mematikan 2FA melalui antarmuka atau permintaan langsung.
5. Server memeriksa peran, penugasan dan periode aktif. Sesi admin tidak menggunakan **Ingat saya**.

## Kata sandi dan konfirmasi identitas

- Akun baru dan akun tanpa 2FA terkonfirmasi memerlukan minimal 15 karakter. Jika 2FA telah terkonfirmasi, batasnya 12 karakter. Spasi di tengah frasa diperbolehkan. Batas bcrypt adalah 72 byte, sehingga karakter multibyte dapat memakai lebih dari satu byte.
- Tolak kata sandi yang sama dengan kata sandi saat ini, pola berulang dan kata sandi umum yang terdaftar. Di produksi, Laravel juga memeriksa kebocoran melalui Pwned Passwords dengan sebagian hash. Jika layanan tidak tersedia, aturan lokal tetap berjalan.
- Kebijakan berlaku saat kata sandi ditetapkan. Kata sandi lama tetap berlaku sampai diganti. Tidak ada kata sandi sementara, kewajiban ganti saat masuk atau rotasi berkala.
- Konfirmasi kata sandi untuk halaman keamanan dan pengaturan 2FA berlaku 10 menit. Tindakan pada AUT-06 meminta kata sandi langsung pada formulir. Perpanjangan sesi tidak memperbarui waktu konfirmasi.

## Sesi dan pemulihan

Aktivitas dihitung dari permintaan pengguna yang diterima server. Mengetik draf tanpa mengirimnya tidak memperpanjang sesi. Pemeriksaan sisa waktu tidak menghitung sebagai aktivitas. Saat batas tercapai, permintaan berikutnya ditolak dan pengguna harus masuk kembali. Konfigurasi masa sesi global dapat memperpendek batas per peran.

| Kejadian                                                       | Tindakan dan hasil                                                                                                                                                                         |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Membuat admin pertama                                          | Jalankan `php artisan school:admin admin@example.org "Admin Sekolah"` setelah seeding. Kata sandi dimasukkan secara tersembunyi.                                                           |
| Pengguna lupa kata sandi                                       | Setelah memeriksa identitas, admin memilih **Reset kata sandi** pada akun lain, menetapkan kata sandi baru, dan menyampaikannya secara pribadi. 2FA tetap berlaku.                         |
| Admin kehilangan kata sandi                                    | Operator server menjalankan `php artisan school:reset-admin admin@example.org`. Hanya admin aktif yang dapat dipulihkan.                                                                   |
| Guru atau orang tua kehilangan autentikator dan kode pemulihan | Admin memeriksa identitas, memilih **Reset 2FA**, lalu mengonfirmasi dengan kata sandinya sendiri. Pengguna dapat masuk dengan kata sandi semula dan memasang kembali 2FA secara opsional. |
| Admin kehilangan kedua akses 2FA                               | Operator memverifikasi identitas dan mengonfirmasi `php artisan school:reset-admin-2fa admin@example.org`. Admin wajib memasang kembali 2FA.                                               |

Reset oleh admin atau operator mencabut sesi database dan token lama milik target. Reset 2FA membatalkan konfigurasi dan kode pemulihan lama tanpa mengubah kata sandi. Perubahan kata sandi mandiri memperbarui sesi saat ini dan mencabut sesi perangkat lain.

## Audit dan konfigurasi

Tabel `security_events` mencatat waktu, jenis peristiwa, hasil, ID pelaku dan sasaran bila diketahui, IP dan kategori perangkat. Perintah terminal ditandai sebagai `console`. Peristiwa mencakup login berhasil atau gagal, pemasangan admin yang tertunda, logout, sesi kedaluwarsa, kegagalan 2FA, konfirmasi atau penonaktifan 2FA, reset, perubahan kata sandi, email, peran, status dan izin. Detail akses sebelum dan sesudah perubahan tetap tersedia di `access_logs`. Akses data audit dibatasi melalui hak akses database.

| Konfigurasi                   | Nilai bawaan dan dampak                                                                                                                 |
| ----------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| `AUTH_EMAIL_ENABLED=false`    | Verifikasi email dan pemulihan lewat email nonaktif. Aktifkan setelah SMTP dan alamat pengguna siap.                                    |
| `AUTH_PASSKEYS_ENABLED=false` | Rute dan tombol passkey nonaktif. Data lama dipertahankan. Jika diaktifkan kembali, login passkey admin tetap memerlukan tantangan 2FA. |
| `AUTH_PASSWORD_TIMEOUT=600`   | Konfirmasi halaman keamanan berlaku 600 detik.                                                                                          |
| `SESSION_DRIVER=database`     | Mendukung pencabutan sesi berdasarkan akun.                                                                                             |

## Kriteria penerimaan MVP

| ID       | Pengujian                                                                            | Hasil                                                                   |
| -------- | ------------------------------------------------------------------------------------ | ----------------------------------------------------------------------- |
| AUT-AC01 | Wali aktif masuk dengan email yang belum diverifikasi pada konfigurasi bawaan        | Hanya portal anak terkait yang dapat dibuka.                            |
| AUT-AC02 | Pengguna masih menghadapi tantangan 2FA atau admin belum mengonfirmasi pemasangan    | Data sekolah tertutup dan waktu login sukses belum diperbarui.          |
| AUT-AC03 | Akun dinonaktifkan selama sesi atau tantangan                                        | Akses berikutnya ditolak.                                               |
| AUT-AC04 | Tamu mengirim formulir registrasi                                                    | Akun tidak terbentuk.                                                   |
| AUT-AC05 | Pengguna keluar lalu membuka URL terlindungi                                         | Sistem meminta login kembali.                                           |
| AUT-AC06 | Konfirmasi pelaku kosong atau salah                                                  | Perubahan sensitif ditolak dan data lama tetap berlaku.                 |
| AUT-AC07 | Simulasikan setiap batas waktu dan periksa status dua menit sebelumnya               | Tersisa 120 detik. Tanpa perpanjangan, sesi ditolak tepat pada batas.   |
| AUT-AC08 | Pengguna mengganti kata sandi dari satu perangkat                                    | Sesi lain dicabut, perangkat saat ini tetap masuk.                      |
| AUT-AC09 | Uji frasa 12 dan 15 karakter, kata sandi umum dan penggunaan ulang                   | Batas mengikuti status 2FA. Nilai umum dan kata sandi saat ini ditolak. |
| AUT-AC10 | Periksa log setelah kegagalan login, kegagalan faktor kedua, login sukses dan logout | Hasil dan sasaran dapat ditelusuri tanpa kredensial.                    |
| AUT-AC11 | Admin mencoba mereset 2FA sesama admin melalui menu akun                             | Server menolak. Pemulihan admin melalui terminal tetap tersedia.        |

**Rujukan implementasi** · [Fortify](../../config/fortify.php) · [Aturan kata sandi](../../app/PasswordPolicy.php) · [Pemeriksaan sesi](../../app/Http/Middleware/CheckSchoolSession.php) · [Uji keamanan](../../tests/Feature/AuthenticationSecurityTest.php) · [Uji akses](../../tests/Feature/SchoolAccessTest.php)

**Modul terkait** · [Akun dan hak akses](02-user-and-role-management.md) · [Relasi wali dan portal keluarga](06-parent-management.md) · [Dashboard kedisiplinan](12-dashboard.md)
