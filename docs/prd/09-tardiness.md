# 09 Keterlambatan dan klasifikasi

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC04, UC08, UC09 · Aktivitas 03

> Sebagai guru piket, saya ingin mencatat alasan kedatangan terlambat dan melihat dasar penentuan kategorinya agar pembinaan konsisten.

## Kondisi saat ini

Setelah migrasi, admin membuka **Aturan keterlambatan** untuk mengatur jadwal per semester dan kategori lintas semester. Tidak ada jadwal atau kategori bawaan. Tanggal berlaku terbaru yang tidak melebihi tanggal presensi menentukan jadwal. Memperbarui tanggal berlaku yang sama mengganti pengaturan untuk draf. Verifikasi menyimpan jam asli dan batas masuk. Presensi lama yang hanya menyimpan batas masuk membutuhkan jadwal dengan batas yang sama.

Petugas membuka **Keterlambatan** dari dashboard kelas, mencari NIS atau nama, kemudian memilih **Catat alasan**. [Klasifikasi](../../app/Actions/ClassifyTardiness.php) dihitung ulang sebelum penyimpanan. Bila hasil berubah, petugas harus meninjau ulang. [Catatan](../../app/Models/TardinessRecord.php) menyimpan jumlah kejadian per jendela yang digunakan. Untuk mengganti kategori yang sudah dipakai, nonaktifkan kategori lama dan tambahkan kategori dengan kode baru.

Jika pemicu aktif, satu pesan dikirim lewat portal kepada wali utama aktif tanpa menyertakan alasan dan tindak lanjut internal. Bila penerima tidak pasti, petugas mendapat informasi untuk menghubungi admin. Jalankan `php artisan test --filter=tardiness` untuk menguji alur ini.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                                                         |
| ------ | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| TLT-01 | Rancangan | Admin mengelola kode unik, nama, jenis kriteria, batas menit, frekuensi minimum, jumlah hari, saran tindakan dan `notify_parent`. Nonaktifkan kategori lama dengan tetap mempertahankan riwayat. |
| TLT-02 | Rancangan | Petugas mencari siswa berdasarkan NIS atau nama atau memilih dari daftar terlambat. Isikan waktu dari presensi, minta alasan dan tampilkan saran tindak lanjut.                                  |
| TLT-03 | Usulan    | Pada MVP wajibkan satu presensi terverifikasi berstatus `late`. Jika belum ada, arahkan ke input manual dan verifikasi. Ambil siswa, tanggal, periode serta jam dari presensi yang sama.         |
| TLT-04 | Rancangan | Hitung durasi dan frekuensi, tentukan kategori otomatis, simpan pencatat dan perbarui riwayat. Teruskan pemicu pesan sesuai kategori.                                                            |
| TLT-05 | Usulan    | Tampilkan dasar perhitungan sebelum konfirmasi. Ulangi perhitungan di server saat simpan. Kategori ambigu atau tidak tersedia menahan penyimpanan dan memberi petunjuk kepada admin.             |

## Alur layar dan aturan bisnis

### Pengaturan dan klasifikasi D04

1. Sediakan pengaturan jam masuk sekolah dan toleransi per periode dengan tanggal berlaku. Waktu memakai ketelitian menit. Untuk simulasi, batas masuk adalah jadwal ditambah toleransi. Jika melewati batas, durasi dihitung dari jadwal asli. Jadwal yang belum diatur memblokir penentuan hadir atau terlambat.
2. Untuk tanggal D dan jendela N hari kalender, hitung tanggal presensi `late` terverifikasi yang berbeda dari D−(N−1) sampai D, termasuk D satu kali, untuk siswa dan semester yang sama. Hari mendatang dikecualikan. Simpan kategori saat pencatatan, jangan mengklasifikasi ulang riwayat diam-diam saat data susulan masuk.
3. Durasi memakai minimum positif dan maksimum inklusif atau kosong untuk tanpa batas. Frekuensi membutuhkan ambang dan N positif dengan ambang ≤ N. Kombinasi mensyaratkan kedua kriteria terpenuhi.
4. Urutan prioritas usulan ialah kombinasi, frekuensi, lalu durasi. Tolak aturan aktif yang bertumpang tindih pada prioritas sama. Jika terdapat konflik lama saat evaluasi, jangan memilih berdasarkan urutan database. Sediakan pratinjau aturan dengan contoh waktu dan frekuensi.
5. Formulir menampilkan jadwal, waktu datang, selisih, jumlah kejadian dalam jendela, kategori, alasan wajib dan tindakan opsional. Simpan identitas petugas dari sesi. Kategori yang telah dipakai perlu versi baru bila makna aturannya berubah. Tampilkan hasil simpan dan status pemberitahuan secara terpisah.

Contoh simulasi memakai kategori D1 untuk 1–10 menit, D2 untuk ≥11 menit dan F3 untuk ≥3 kali dalam 7 hari. F3 memicu pemberitahuan. Nilai ini belum menjadi kebijakan sekolah.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                                                                         | Hasil yang diharapkan                                                             |
| -------- | ------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------- |
| TLT-AC01 | Pada jadwal 07.00 tanpa toleransi, siswa datang 07.10 lalu diuji terpisah pada 07.11 dengan frekuensi rendah | Hasil masing-masing D1 selama 10 menit dan D2 selama 11 menit.                    |
| TLT-AC02 | Ada kejadian pada D−7, D−6 dan D−1, lalu siswa terlambat 5 menit pada D                                      | Frekuensi 3 karena D−7 dikecualikan, kategori F3 mengungguli D1.                  |
| TLT-AC03 | Aturan kombinasi ≥10 menit dan ≥3 kali dalam 7 hari aktif, kedua syarat terpenuhi                            | Kombinasi menang atas F3 dan D1. Jika hanya syarat frekuensi terpenuhi, hasil F3. |
| TLT-AC04 | Aturan durasi menyisakan celah dan tidak ada kriteria lain yang cocok                                        | Penyimpanan ditahan, presensi tetap terverifikasi dan tidak ada pesan.            |
| TLT-AC05 | Petugas menyimpan ulang catatan untuk presensi sama atau memilih presensi tepat waktu                        | Tidak ada catatan kedua atau pesan ganda. Presensi tepat waktu ditolak.           |

**Modul terkait** · [Presensi harian dan verifikasi](08-attendance.md) · [Pemberitahuan wali](11-parent-notification.md) · [Dashboard kedisiplinan](12-dashboard.md) · [Riwayat, rekapitulasi dan laporan](13-reports.md)
