# Anuin Aja

Aplikasi web berbasis Laravel dan React. Laravel menangani routing, autentikasi, dan akses database. Inertia.js menghubungkan rute Laravel dengan halaman React di `resources/js/pages`.

Jika proyek sudah terpasang, langsung ke [Menjalankan aplikasi](#menjalankan-aplikasi).

## Tech stack

| Bagian                      | Teknologi                                          |
| --------------------------- | -------------------------------------------------- |
| Backend                     | PHP 8.3+, Laravel 13, Eloquent ORM                 |
| Autentikasi                 | Laravel Fortify, Laravel Passkeys                  |
| Frontend                    | React 19, TypeScript 5.9, Inertia.js 3             |
| Tampilan                    | Tailwind CSS 4, shadcn/ui, Radix UI, Lucide React  |
| Routing                     | Laravel Wayfinder                                  |
| Database                    | MySQL di Laragon atau SQLite sesuai `.env.example` |
| Dependensi dan build        | Composer, npm, Vite+                               |
| Pengujian dan kualitas kode | Pest, Laravel Pint, Larastan, TypeScript           |

## Setup awal

Siapkan PHP 8.3 atau lebih baru yang kompatibel dengan `composer.lock`, Composer 2, Node.js 24.11+ seri 24, dan npm. Aktifkan ekstensi PHP `pdo_mysql` untuk MySQL dan `pdo_sqlite` untuk SQLite serta pengujian.

Jalankan perintah berikut dari folder proyek yang berisi file `artisan`. Contoh di Windows menggunakan PowerShell.

### 1. Instal dependensi

```powershell
composer install
npm ci
```

### 2. Siapkan konfigurasi lokal

Untuk instalasi baru, salin konfigurasi contoh dan buat kunci aplikasi. Lewati langkah ini jika `.env` sudah memiliki `APP_KEY`. Mengganti kunci dapat membuat data terenkripsi lama tidak terbaca.

```powershell
if (!(Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
```

Simpan kredensial lokal di `.env` dan jangan masukkan file tersebut ke Git.

### 3. Pilih database

**MySQL dengan Laragon**

Jalankan MySQL di Laragon. Buat database kosong bernama `anuinaja` jika belum ada. Di `.env`, ganti `DB_CONNECTION=sqlite` dan aktifkan baris pengaturan MySQL dengan menghapus tanda `#`. Sesuaikan nama pengguna dan kata sandi dengan instalasi lokal.

```dotenv
APP_URL=http://anuin-aja.test
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=anuinaja
DB_USERNAME=root
DB_PASSWORD=
```

**SQLite**

Pertahankan `DB_CONNECTION=sqlite` dari `.env.example`. Biarkan `DB_DATABASE` dalam bentuk komentar agar Laravel memakai lokasi bawaan. Buat file database jika belum ada.

```powershell
if (!(Test-Path database/database.sqlite)) { New-Item database/database.sqlite -ItemType File }
```

### 4. Buat tabel dan build aset

```powershell
php artisan migrate --seed
npm run build
```

Migrasi juga membuat tabel untuk sesi, cache, dan antrean pekerjaan yang digunakan konfigurasi bawaan.

### 5. Siapkan akses sekolah

Seeder menyiapkan tiga peran tanpa akun contoh. Buat admin pertama sekali saja dengan mengganti alamat dan nama berikut.

```powershell
php artisan school:admin admin@example.org "Admin Sekolah"
```

Masukkan kata sandi minimal 15 karakter saat diminta. Saat masuk pertama kali di `/login`, admin wajib memasang autentikator, mengonfirmasi kode, dan menyimpan kode pemulihan. Semua admin, termasuk akun lama dan pengguna yang dipromosikan, wajib memiliki 2FA aktif. Opsi ingat saya tidak berlaku untuk admin.

Di **Akun dan izin**, gunakan **Tambah akun** atau **Reset kata sandi**. Sampaikan kata sandi secara pribadi setelah memastikan identitas pengguna. Kata sandi langsung berlaku tanpa kewajiban menggantinya. Untuk akun lama yang belum memiliki kata sandi yang diketahui, gunakan reset. Admin mengganti kata sandinya sendiri melalui pengaturan keamanan.

Passkey dinonaktifkan secara default dengan `AUTH_PASSKEYS_ENABLED=false`. Login dan konfirmasi menggunakan kata sandi. Kredensial passkey lama tetap tersimpan. Untuk mengaktifkan kembali, sesuaikan `APP_URL` dengan alamat HTTPS aplikasi, atur `AUTH_PASSKEYS_ENABLED=true` di `.env`, dan perbarui cache konfigurasi serta rute jika digunakan. Login admin dengan passkey tetap meminta kode 2FA.

Verifikasi email dan pemulihan melalui email dinonaktifkan secara default. Setelah SMTP siap dan alamat pengguna diperiksa, atur `AUTH_EMAIL_ENABLED=true` dan perbarui cache konfigurasi. Akun dengan alamat yang belum diverifikasi akan diminta melakukan verifikasi. Registrasi publik tetap ditutup.

Izin guru atau petugas mengikuti kelas dan semester kelas tersebut. Semester harus aktif dan tanggal WIB harus berada dalam rentang semester. Centang **Daftar siswa** untuk memberi akses ke daftar kelas. Tanpa izin aktif atau untuk OSIS, pengguna melihat petunjuk menghubungi admin. Portal wali hanya menampilkan nama anak yang terhubung. Pengelolaan kelas, siswa dan hubungan keluarga dijadwalkan pada tahap 2.

### Kebijakan keamanan

Kata sandi baru minimal 15 karakter atau 12 karakter bila 2FA sudah dikonfirmasi, maksimal 72 byte. Perubahan akun, template izin dan reset memerlukan kata sandi admin. Untuk perubahan email sendiri, masukkan kata sandi saat ini. Sesi berakhir setelah 15 menit tanpa aktivitas untuk admin, 30 menit untuk guru atau petugas, dan 60 menit untuk orang tua.

Jalankan `php artisan migrate` sebelum memakai versi ini agar tabel `security_events` tersedia. Lihat [PRD autentikasi](docs/prd/01-authentication.md) untuk aturan sesi, pemulihan, dan audit.

### Pemulihan kata sandi admin

Jika admin lupa kata sandi, jalankan perintah ini dari folder proyek di terminal server. Ganti alamat contoh dengan email admin aktif.

```powershell
php artisan school:reset-admin admin@example.org
```

Masukkan kata sandi baru minimal 12 karakter dua kali. Input disembunyikan. Perintah ini menghapus sesi database, token ingat saya, dan tautan pemulihan lama milik admin tersebut. Autentikasi dua faktor tetap berlaku.

### Reset 2FA guru, petugas dan orang tua

2FA bersifat opsional untuk peran ini. Jika akses autentikator dan kode pemulihan hilang, verifikasi identitas pengguna. Di **Akun dan izin**, periksa kolom **2FA**, pilih **Reset 2FA** pada akun terkait, lalu masukkan kata sandi admin sendiri. Tindakan dicatat di log akses. Sesi database, autentikator, dan kode pemulihan lama dicabut. Pengguna dapat masuk dengan kata sandi semula dan mengaktifkan kembali 2FA di pengaturan keamanan.

### Pemulihan autentikasi dua faktor admin

Jika autentikator dan kode pemulihan hilang, verifikasi identitas admin sebelum menjalankan perintah ini di terminal server.

```powershell
php artisan school:reset-admin-2fa admin@example.org
```

Periksa alamat email sebelum mengonfirmasi. Perintah ini hanya berlaku bagi admin aktif dengan 2FA terkonfirmasi. Reset mencabut konfigurasi 2FA, kode pemulihan, sesi database dan token lama serta mencatat tindakan di `access_logs`. Kata sandi dan data passkey tidak berubah. Saat masuk, pasangkan autentikator baru dan konfirmasikan kode enam digit sebelum membuka data sekolah. Simpan kode pemulihan baru melalui pengaturan keamanan.

## Menjalankan aplikasi

Pilih salah satu cara berikut. Jika menggunakan MySQL, pastikan layanannya aktif.

### Dengan Laragon

1. Pastikan folder proyek berada di `C:\laragon\www\anuin-aja` dan virtual host `anuin-aja.test` mengarah ke folder `public`.
2. Klik **Start All** di Laragon. Gunakan **Reload** jika virtual host baru dibuat.
3. Pastikan `APP_URL=http://anuin-aja.test` di `.env`.
4. Buka [http://anuin-aja.test](http://anuin-aja.test).

Aset hasil build sudah bisa digunakan. Saat mengedit React atau CSS, jalankan perintah berikut agar perubahan langsung muncul di browser.

```powershell
npm run dev
```

Untuk pemberitahuan wali dengan `QUEUE_CONNECTION=database`, jalankan `php artisan queue:listen --tries=1` di terminal terpisah selama aplikasi digunakan. Jika worker berhenti, pesan tetap berstatus **Dalam antrean** hingga worker berjalan kembali.

Admin dapat membuka **Pemberitahuan wali → Gagal**, memeriksa kontak siswa, lalu mengonfirmasi penerima sebelum mengirim ulang. Wali membaca pesan melalui **Portal anak → Pesan**.

### Dengan server bawaan Laravel

Atur `APP_URL=http://localhost:8000` di `.env`, lalu jalankan dari folder proyek.

```powershell
composer run dev
```

Perintah ini menjalankan server Laravel, pemroses antrean, dan Vite secara bersamaan. Buka [http://localhost:8000](http://localhost:8000). Tekan **Ctrl+C** di terminal untuk menghentikannya.

## Verifikasi

| Perintah                     | Fungsi                                        |
| ---------------------------- | --------------------------------------------- |
| `php artisan migrate:status` | Memeriksa status migrasi database aktif       |
| `php artisan test`           | Menjalankan pengujian dengan SQLite di memori |
| `npm run types:check`        | Memeriksa tipe TypeScript                     |
| `npm run check`              | Memeriksa format dan lint frontend            |
| `composer run lint:check`    | Memeriksa format kode PHP                     |

Jika perubahan `.env` belum terbaca, jalankan `php artisan config:clear` lalu mulai ulang proses pengembangan.
