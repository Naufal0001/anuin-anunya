# 07 Perangkat dan impor presensi

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC05, UC05a · Aktivitas 02

> Sebagai administrator, saya ingin memasukkan log mesin dan mengetahui baris mana yang perlu diperbaiki agar guru dapat memverifikasi data yang tepat.

## Kondisi saat ini

Admin membuka **Perangkat biometrik** di menu samping untuk mengelola perangkat, mengunduh templat dan mengimpor CSV. [Pengolah CSV](../../app/Actions/AttendanceImport.php) menerima maksimal 1 MB dan 1.000 baris data per berkas. Sumber boleh dikosongkan atau dipilih dari perangkat aktif, termasuk yang luring. Semester aktif dan penempatan kelas pada tanggal presensi wajib tersedia.

[Pratinjau](../../app/Http/Controllers/BiometricDeviceController.php) disimpan terenkripsi di cache selama 15 menit dan hanya bisa dikonfirmasi sekali oleh admin pembuatnya. Bila hasil pemeriksaan berubah, unggah ulang berkas. Riwayat menyimpan nomor baris, alasan gagal, penanda dilewati dan referensi presensi tanpa menyimpan isi CSV. Waktu masuk setelah `ATTENDANCE_ARRIVAL_CUTOFF` (nilai simulasi `07:00` WIB) menghasilkan draf terlambat.

Guru dengan izin `attendance.verify` membuka [antrean per kelas](../../resources/js/pages/attendance-queue.tsx) dari dashboard. Aksi verifikasi mengikuti PRD 08. Excel, API dan SDK menunggu D03. Jalankan `php artisan test --filter=BiometricDeviceTest` untuk menguji alur MVP.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                                                                |
| ------ | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| IMP-01 | Rancangan | Admin mendaftarkan perangkat dengan kode unik dan nama, melihat status aktif, koneksi serta riwayat proses. Izinkan unggah CSV tanpa koneksi langsung.                                                  |
| IMP-02 | Usulan    | Sebelum menyimpan, tampilkan pratinjau hasil pemetaan dan kesalahan bernomor baris. Minta konfirmasi. Periksa ulang data saat konfirmasi agar hasil pratinjau yang kedaluwarsa tidak menimpa data baru. |
| IMP-03 | Rancangan | Petakan log ke siswa berdasarkan ID mesin atau NIS, simpan hasil proses beserta jumlah berhasil dan gagal, lalu teruskan presensi ke antrean verifikasi.                                                |
| IMP-04 | Usulan    | Simpan baris valid sebagai draf `file_import` dengan `sync_log_id`. Tolak identitas ambigu, siswa tidak aktif, konflik waktu dan tanggal di luar periode. Jangan menimpa data yang sudah ada.           |
| IMP-05 | Lanjutan  | Tambahkan impor Excel dan konektor `api_sync` atau `sdk_pull` setelah D03. Uji kesetaraan hasil terhadap berkas contoh sebelum mengaktifkan penjadwalan.                                                |

## Alur layar dan aturan bisnis

Daftar perangkat → pilih sumber atau impor tanpa perangkat → unggah → pratinjau → konfirmasi → ringkasan dan tautan ke presensi. Tampilkan hasil impor terpisah dari status koneksi. Impor berkas tidak membuktikan mesin sedang daring.

### Kontrak CSV simulasi

Satu baris mewakili satu siswa per hari. Gunakan UTF-8, koma, tanggal YYYY-MM-DD dan waktu lokal HH:mm. Wajibkan minimal satu pengenal. Jika keduanya ada, keduanya harus cocok dengan siswa yang sama. Jam masuk wajib dan jam pulang opsional tidak boleh mendahului jam masuk. Header keliru menghentikan proses sebelum penyimpanan. Berkas mentah berisi banyak pemindaian memerlukan pemetaan tersendiri setelah D03.

```csv
student_number,biometric_user_id,attendance_date,check_in_time,check_out_time
001,M01,2026-08-03,07:10,14:00
002,M02,2026-08-03,07:00,
999,M99,2026-08-03,06:55,
```

### Rekonsiliasi hasil

- Draf yang identik dengan masukan dihitung sebagai berhasil tanpa perubahan. Laporkan jumlah dilewati sebagai bagian dari jumlah berhasil. Pertahankan tautan ke proses asal. Jika berbeda, laporkan konflik dan arahkan ke pemeriksaan manual.
- Untuk kunci siswa dan tanggal berulang dalam berkas, satukan baris identik dan hitung salinannya sebagai dilewati. Jika jam berbeda, tolak seluruh baris yang saling bertentangan.
- Setelah konfirmasi, `total_records = success_records + failed_records` tanpa header. Semua berhasil menghasilkan `successful`, hasil campuran `partially_failed`, semua gagal `failed`. Tolak berkas kosong. Jangan menyimpan isi mentah atau pengenal lengkap di pesan galat umum.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                                               | Hasil yang diharapkan                                                                                     |
| -------- | ---------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| IMP-AC01 | Admin mempratinjau CSV di atas dengan hanya 001 dan 002 terdaftar lalu membatalkan | Tidak ada presensi baru.                                                                                  |
| IMP-AC02 | Admin mengonfirmasi contoh yang sama                                               | Log mencatat 3 baris, 2 berhasil, 1 gagal pada baris 4 termasuk header, status sebagian gagal dan 2 draf. |
| IMP-AC03 | Admin mengulang contoh sebelum verifikasi                                          | Dua baris dilewati, satu tetap gagal dan jumlah presensi tetap dua.                                       |
| IMP-AC04 | NIS dan ID mengarah ke dua siswa atau tanggal sama memuat jam masuk berbeda        | Baris konflik tidak menghasilkan perubahan dan penyebab dapat ditinjau.                                   |
| IMP-AC05 | Impor mencoba mengubah jam yang telah terverifikasi                                | Jam, sumber dan verifikator semula tetap tersimpan.                                                       |

**Modul terkait** · [Tahun ajaran dan semester](03-academic-year.md) · [Data siswa](05-student-management.md) · [Presensi harian dan verifikasi](08-attendance.md)
