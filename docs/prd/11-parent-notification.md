# 11 Pemberitahuan wali

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC14, UC17 · Aktivitas 03, 04 dan 06

> Sebagai wali, saya ingin mengetahui kejadian yang perlu ditindaklanjuti. Sebagai admin, saya perlu membedakan pesan yang terbaca, tertunda dan gagal.

## Kondisi saat ini

[ParentNotification](../../app/Models/ParentNotification.php) menyimpan siswa, akun penerima, tautan kejadian opsional, jenis, kanal, judul, pesan, status dan waktu. [Migrasi](../../database/migrations/2026_12_31_000013_create_parent_notifications_table.php) mewajibkan `parent_user_id`. Belum ada batas unik pengiriman, antrean khusus, kotak masuk atau pelacakan kegagalan tanpa penerima.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                                                                          |
| ------ | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| NTF-01 | Rancangan | Evaluasi `notify_parent` ketika catatan keterlambatan atau pelanggaran baru berhasil disimpan. Tabel 1 menekankan keterlambatan, aktivitas 04 juga mencakup pelanggaran. Riwayat tetap tersedia bila pemicu mati. |
| NTF-02 | Usulan    | Pilih satu wali utama aktif yang masih terhubung. Gunakan kanal `in_app` untuk MVP. Tanpa penerima yang pasti, simpan kejadian dan tampilkan masalah kontak kepada admin.                                         |
| NTF-03 | Usulan    | Untuk `tardiness` wajib ada satu referensi keterlambatan saja. Untuk `violation` wajib ada satu referensi pelanggaran saja. Pastikan siswa sama. Cegah duplikasi per jenis, ID kejadian, penerima dan kanal.      |
| NTF-04 | Rancangan | Sediakan kotak pesan, detail dan penanda dibaca. Rekam waktu kirim serta waktu pertama dibaca.                                                                                                                    |
| NTF-05 | Usulan    | Admin memantau antrean dan mengulangi pengiriman gagal setelah memeriksa penyebab. Periksa ulang relasi penerima sebelum mengirim dan sebelum membuka pesan.                                                      |
| NTF-06 | Lanjutan  | Evaluasi WhatsApp, email, SMS dan `attendance_summary` setelah kebijakan, biaya dan penyedia disepakati. Bedakan konfirmasi layanan dari bukti pesan dibaca.                                                      |

## Alur layar dan aturan bisnis

### Siklus pesan

| Kondisi                                     | Perilaku usulan                                                                                                                                           |
| ------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Pemicu mati                                 | Tampilkan konfirmasi catatan tersimpan tanpa membuat pesan                                                                                                |
| Kontak utama kosong, tidak aktif atau ganda | Tampilkan tugas perbaikan kontak di daftar pengecualian. Jangan memilih penerima acak. Setelah diperbaiki, admin meninjau dan memicu pengiriman satu kali |
| `queued`                                    | Simpan pesan dan pemicu secara konsisten, lalu proses setelah transaksi kejadian selesai                                                                  |
| `sent`                                      | Pesan tersedia di kotak masuk penerima dan `sent_at` terisi                                                                                               |
| `failed`                                    | Catat penyebab operasional terbatas, sembunyikan dari kotak masuk, izinkan proses ulang dengan identitas pesan sama jika penerima masih sah               |
| `read`                                      | Penerima membuka detail, `read_at` terisi sekali. Menampilkan daftar saja tidak menandai pesan dibaca                                                     |

Judul maksimal 150 karakter. Isi contoh “Terdapat catatan keterlambatan pada 3 Agustus. Buka riwayat anak untuk melihat tindak lanjut.” Hindari kronologi sensitif. Tautan meminta autentikasi dan pemeriksaan hubungan keluarga. Jika kontak berubah saat antre, hentikan pengiriman lama dan minta tinjauan admin.

Tambahkan pencatatan pengecualian tanpa penerima, identitas unik pengiriman dan riwayat percobaan bila diperlukan. Jangan memasukkan penerima fiktif agar lolos validasi tabel.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                | Hasil yang diharapkan                                                                    |
| -------- | --------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| NTF-AC01 | Kategori aktif memicu pesan dan ada satu wali utama | Setelah diproses, satu pesan terkirim, terlihat oleh kontak utama saja.                  |
| NTF-AC02 | Kategori tidak memicu pesan                         | Kejadian ada di riwayat tanpa tambahan notifikasi.                                       |
| NTF-AC03 | Siswa tidak memiliki kontak utama                   | Kejadian tersimpan, masalah kontak terlihat oleh admin dan tidak ada pesan salah alamat. |
| NTF-AC04 | Pemrosesan gagal lalu admin mencoba ulang dua kali  | Riwayat kejadian utuh, hanya satu pesan tersedia setelah berhasil.                       |
| NTF-AC05 | Wali membuka detail dua kali                        | Waktu baca pertama tetap dan jumlah belum dibaca turun satu kali.                        |
| NTF-AC06 | Hubungan wali dicabut sesudah pesan diantrekan      | Pengiriman dihentikan dan detail tidak dapat diakses.                                    |

**Modul terkait** · [Relasi wali dan portal keluarga](06-parent-management.md) · [Keterlambatan dan klasifikasi](09-tardiness.md) · [Pelanggaran dan pembinaan](10-violation.md)
