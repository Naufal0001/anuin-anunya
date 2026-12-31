# 01 Autentikasi dan sesi

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC01 · Aktivitas 01

> Sebagai pengguna sekolah, saya ingin masuk dengan akun yang diberikan dan langsung melihat halaman yang sesuai dengan tugas saya.

## Kondisi saat ini

[Fortify](../../config/fortify.php) memakai email, mengaktifkan registrasi, reset kata sandi, verifikasi email, autentikasi dua faktor dan passkey. [Penyedia Fortify](../../app/Providers/FortifyServiceProvider.php) membatasi percobaan masuk. [Rute dashboard](../../routes/web.php) menggunakan `auth` dan `verified`. Diagram 01 menyebut username. Kolom `username` pada [User](../../app/Models/User.php) bersifat opsional dan belum dipakai sebagai identitas login.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                          |
| ------ | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| AUT-01 | Rancangan | Validasi kredensial, status aktif dan peran. Setelah autentikasi tuntas, catat `last_login_at` dan arahkan ke halaman sesuai peran.                               |
| AUT-02 | Usulan    | D01 memakai email dan kata sandi. Pertahankan pemulihan akun, passkey dan tantangan dua faktor bila aktif. Semua jalur masuk mematuhi pemeriksaan akun yang sama. |
| AUT-03 | Usulan    | Tutup registrasi publik pada mode sekolah, termasuk rute pengiriman formulir. Akun tanpa peran tidak dapat mengakses data sekolah.                                |
| AUT-04 | Usulan    | Verifikasi email wajib sebelum membaca data sekolah. Saat akun dinonaktifkan, tolak sesi lama pada permintaan berikutnya. Logout mengakhiri sesi.                 |

## Alur layar dan aturan bisnis

1. Pengguna membuka halaman masuk. Tampilkan email, kata sandi, opsi masuk yang tersedia dan tautan pemulihan. Setelah kegagalan, tampilkan pesan umum tanpa mengungkap keberadaan akun.
2. Selesaikan tantangan tambahan jika aktif. Akun yang belum memverifikasi email melihat instruksi dan opsi kirim ulang. Akun tanpa penugasan melihat petunjuk menghubungi admin.
3. Admin dan petugas berizin masuk ke dashboard. Wali menuju portal anak. Periksa kembali tujuan yang semula diminta sebelum mengarahkan pengguna ke sana.

Ketika mode sekolah diaktifkan, sesuaikan [uji registrasi](../../tests/Feature/Auth/RegistrationTest.php) dan [uji dashboard](../../tests/Feature/DashboardTest.php) untuk membedakan akun sekolah berizin dari akun umum.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                                                | Hasil yang diharapkan                                       |
| -------- | ----------------------------------------------------------------------------------- | ----------------------------------------------------------- |
| AUT-AC01 | Wali aktif terverifikasi masuk dengan benar                                         | Portal terbuka dan waktu masuk diperbarui satu kali.        |
| AUT-AC02 | Petugas memasukkan kata sandi benar tetapi belum menyelesaikan tantangan dua faktor | Data sekolah belum tersedia dan login sukses belum dicatat. |
| AUT-AC03 | Akun nonaktif mencoba masuk atau menggunakan sesi lama                              | Akses ditolak, termasuk melalui jalur passkey.              |
| AUT-AC04 | Tamu mengirim formulir registrasi pada mode sekolah                                 | Akun tidak terbentuk.                                       |
| AUT-AC05 | Pengguna keluar lalu membuka kembali URL terlindungi                                | Sistem meminta login kembali.                               |

**Modul terkait** · [Akun dan hak akses](02-user-and-role-management.md) · [Relasi wali dan portal keluarga](06-parent-management.md) · [Dashboard kedisiplinan](12-dashboard.md)
