# PRD Anuin Aja

**Sistem Pencatatan Kedisiplinan dan Rekapitulasi Presensi Siswa Terintegrasi Berbasis Web**  
SMP Marhas Margahayu Bandung · Draf 0.1 untuk validasi bersama sekolah

Mulai dari [Gambaran produk](00-product-overview.md) untuk memahami masalah, batas MVP, hak akses dan keputusan yang belum disepakati. Dokumen per fitur merinci alur dan kriteria penerimaan. [Rencana pengujian black-box](14-black-box-testing.md) menyediakan data simulasi dan lembar pencatatan hasil.

## Cara membaca

- **Kondisi saat ini** merujuk ke berkas yang ada di ruang kerja saat peninjauan, termasuk model dan migrasi yang belum masuk Git. Bagian ini tidak menyatakan status instalasi di sekolah.
- **Rancangan** merujuk ke jurnal, use case, diagram aktivitas atau ERD akademik. **Usulan** menandai keputusan tambahan untuk membuat perilaku produk dapat diuji. Alur layar dan kriteria penerimaan merupakan spesifikasi target yang diusulkan.
- **Lanjutan** menunjukkan bagian yang ditunda dari MVP, termasuk bila sudah tergambar dalam diagram. Semua baris lain menjadi cakupan uji MVP yang diusulkan.
- Kode seperti `PRS-02` menandai kebutuhan. `PRS-AC02` menandai skenario penerimaan dalam modul yang sama. Satu skenario dapat menguji beberapa kebutuhan.

## Peta pengembangan

| Tahap usulan    | Dokumen                                                                                                                                                                                                 | Hasil yang dapat didemonstrasikan                                         |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| 1. Akses        | [Autentikasi dan sesi](01-authentication.md) · [Akun dan hak akses](02-user-and-role-management.md)                                                                                                     | Akun aktif masuk ke ruang kerja yang sesuai dengan izinnya                |
| 2. Data sekolah | [Tahun ajaran dan semester](03-academic-year.md) · [Kelas dan wali kelas](04-class-management.md) · [Data siswa](05-student-management.md) · [Relasi wali dan portal keluarga](06-parent-management.md) | Admin menyiapkan satu kelas beserta siswa dan hubungan keluarga           |
| 3. Presensi     | [Perangkat dan impor presensi](07-biometric-device.md) · [Presensi harian dan verifikasi](08-attendance.md)                                                                                             | Admin mengimpor data contoh dan guru memverifikasi presensi harian        |
| 4. Pembinaan    | [Keterlambatan dan klasifikasi](09-tardiness.md) · [Pelanggaran dan pembinaan](10-violation.md) · [Pemberitahuan wali](11-parent-notification.md)                                                       | Guru mencatat kejadian dan wali yang berhak menerima pesan dalam aplikasi |
| 5. Pemantauan   | [Dashboard kedisiplinan](12-dashboard.md) · [Riwayat, rekapitulasi dan laporan](13-reports.md) · [Relasi wali dan portal keluarga](06-parent-management.md)                                             | Sekolah menelusuri angka hingga detail dan wali memeriksa riwayat anak    |
| 6. Evaluasi     | [Rencana pengujian black-box](14-black-box-testing.md)                                                                                                                                                  | Tim mencatat hasil aktual, bukti dan temuan untuk pengujian ulang         |

## Keterlacakan terhadap Tabel 1 jurnal

Kesembilan fitur jurnal dipetakan ke 13 modul agar data pendukung dan pembatasan akses memiliki kriteria uji tersendiri. Nomor UC mengacu pada `rancangan/use_case.puml` versi lengkap. Kolom aktivitas mengikuti nomor berkas di `rancangan/activity/`.

| No. | Fitur jurnal                 | Use case                      | Aktivitas  | Spesifikasi                                                                                                                                                                                                                                                                                                   | Uji lintas modul           |
| --- | ---------------------------- | ----------------------------- | ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------- |
| 1   | Dashboard kedisiplinan       | UC12                          | 01–05      | [Dashboard kedisiplinan](12-dashboard.md)                                                                                                                                                                                                                                                                     | BB-09                      |
| 2   | Rekapitulasi presensi siswa  | UC05, UC05a, UC06, UC07, UC15 | 02, 05, 06 | [Perangkat dan impor presensi](07-biometric-device.md) · [Presensi harian dan verifikasi](08-attendance.md) · [Relasi wali dan portal keluarga](06-parent-management.md)                                                                                                                                      | BB-03–05, BB-10            |
| 3   | Pencatatan keterlambatan     | UC08                          | 03         | [Keterlambatan dan klasifikasi](09-tardiness.md)                                                                                                                                                                                                                                                              | BB-06                      |
| 4   | Kategori keterlambatan       | UC04, UC09                    | 03         | [Keterlambatan dan klasifikasi](09-tardiness.md)                                                                                                                                                                                                                                                              | BB-06, BB-07               |
| 5   | Pencatatan pelanggaran siswa | UC04, UC10                    | 04         | [Pelanggaran dan pembinaan](10-violation.md)                                                                                                                                                                                                                                                                  | BB-08                      |
| 6   | Riwayat pelanggaran siswa    | UC11, UC16                    | 03–06      | [Riwayat, rekapitulasi dan laporan](13-reports.md) · [Relasi wali dan portal keluarga](06-parent-management.md)                                                                                                                                                                                               | BB-10, BB-11               |
| 7   | Rekapitulasi dan laporan     | UC13, UC13a                   | 05         | [Riwayat, rekapitulasi dan laporan](13-reports.md)                                                                                                                                                                                                                                                            | BB-11, BB-12               |
| 8   | Pemberitahuan orang tua/wali | UC14, UC17                    | 03, 04, 06 | [Pemberitahuan wali](11-parent-notification.md)                                                                                                                                                                                                                                                               | BB-08, BB-13               |
| 9   | Hak akses pengguna           | UC01, UC02, UC03, UC15–17     | 01, 06     | [Autentikasi dan sesi](01-authentication.md) · [Akun dan hak akses](02-user-and-role-management.md) · [Tahun ajaran dan semester](03-academic-year.md) · [Kelas dan wali kelas](04-class-management.md) · [Data siswa](05-student-management.md) · [Relasi wali dan portal keluarga](06-parent-management.md) | BB-01, BB-02, BB-10, BB-14 |

## Sumber dan batas bukti

| Acuan                                                                                                                                                         | Penggunaan                                                                                                  |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| `Informatika Terapan/jurnal v1.docx`, bagian 2, 3.1–3.4 dan Tabel 1                                                                                           | Masalah mitra, tiga peran, fitur, integrasi bertahap dan metode evaluasi                                    |
| `Informatika Terapan/rancangan/`, terutama `README.md`, `erd.dbml`, `use_case.puml` dan enam diagram aktivitas                                                | Alur, relasi, aktor dan pengecualian. Berkas akademik berada di ruang kerja kuliah terpisah dari repositori |
| [Model](../../app/Models/) dan [migrasi](../../database/migrations/)                                                                                          | Nama atribut, batas unik dan relasi aktual. Gunakan nama di kode bila istilah ERD berbeda                   |
| [Rute web](../../routes/web.php), [pengaturan](../../routes/settings.php), [halaman React](../../resources/js/pages/) dan [Fortify](../../config/fortify.php) | Batas fitur yang sudah tersedia                                                                             |
| [Uji relasi sekolah](../../tests/Feature/SchoolRelationshipsTest.php) dan [uji fitur](../../tests/Feature/)                                                   | Bukti pengujian otomatis yang tersedia. Hasil uji pengguna dicatat terpisah                                 |

## Panduan pengerjaan untuk pengembang dan Codex

1. Pilih satu ID kebutuhan dan skenario terkait. Baca aturan bersama, dependensi dan keputusan terbuka sebelum mengubah kode.
2. Ikuti [petunjuk proyek](../../README.md). Gunakan pola Laravel, Eloquent, Inertia dan React yang ada. Periksa migrasi sebelum mengusulkan kolom baru. Dokumentasikan perubahan skema yang diperlukan.
3. Uji perilaku server, cakupan data dan kondisi gagal. Periksa tampilan seluler, keadaan kosong dan hasil sesudah halaman dimuat ulang. Jalankan `php artisan test` dan, untuk perubahan frontend, `npm run types:check` serta `npm run check`.
4. Kaitkan bukti uji dengan ID terkait. Pindahkan klaim ke bagian kondisi saat ini setelah ada implementasi dan bukti. Jika sekolah mengubah aturan, perbarui aturan bersama, modul terdampak dan data uji secara bersamaan.
