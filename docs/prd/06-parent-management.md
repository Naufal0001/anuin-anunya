# 06 Relasi wali dan portal keluarga

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC03, UC15–17 · Aktivitas 06

> Sebagai wali dua anak, saya ingin berpindah profil tanpa mencampur rekap dan pesan. Sebagai admin, saya perlu mengelola hubungan keluarga yang menjadi dasar akses.

## Kondisi saat ini

[ParentStudent](../../app/Models/ParentStudent.php) menghubungkan akun dengan siswa. [Tabel relasi](../../database/migrations/2026_12_31_000005_create_parent_students_table.php) menjamin pasangan unik dan memberi nilai awal benar pada `is_primary_contact`. Belum ada pembatas jumlah kontak utama per siswa atau halaman portal.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                                                                          |
| ------ | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| WAL-01 | Rancangan | Admin menautkan wali ke satu atau beberapa siswa, menetapkan hubungan `father`, `mother` atau `guardian` dan menandai kontak utama. Satu anak dapat memiliki beberapa wali.                                       |
| WAL-02 | Usulan    | Hanya akun wali aktif dapat ditautkan. Tetapkan paling banyak satu kontak utama aktif per anak secara eksplisit. Perpindahan kontak dilakukan dalam satu transaksi. Tampilkan peringatan bila belum ada penerima. |
| WAL-03 | Rancangan | Wali memilih anak tertaut, memfilter periode, melihat presensi, riwayat keterlambatan dan pelanggaran serta membuka pesan pribadi. Seluruh data sekolah hanya dapat dibaca.                                       |
| WAL-04 | Usulan    | Periksa kembali relasi pada daftar, detail dan pesan. Setelah relasi dicabut, hentikan akses dan pengiriman untuk anak itu. Bersihkan data anak sebelumnya saat beralih profil.                                   |

## Alur layar dan aturan bisnis

**Admin.** Buka detail siswa → cari akun wali → cocokkan identitas → pilih hubungan dan kontak utama → tinjau ringkasan → simpan. Pencabutan menampilkan dampak akses dan perlu konfirmasi.

**Wali.** Jika belum tertaut, tampilkan arahan menghubungi sekolah. Jika hanya satu anak, buka otomatis. Untuk beberapa anak, tampilkan nama dan kelas pada pemilih yang selalu terlihat. Tab Presensi, Kedisiplinan dan Pesan mempertahankan konteks anak. Saat permintaan lambat, abaikan respons profil lama.

Portal hanya menampilkan presensi terverifikasi, tanggal, jenis atau kategori kejadian, durasi bila relevan dan ringkasan tindak lanjut yang disetujui. Sembunyikan data biometrik, catatan konseling internal, bukti, identitas wali lain dan kontak petugas. Bila ringkasan publik belum tersedia, tampilkan arahan menghubungi sekolah.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                        | Hasil yang diharapkan                                                                         |
| -------- | ----------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| WAL-AC01 | Admin menautkan pasangan yang sama dua kali                 | Tetap ada satu relasi dan sistem memberi tahu bahwa hubungan sudah ada.                       |
| WAL-AC02 | Dua wali terhubung dan admin mengganti kontak utama         | Keduanya dapat membaca rekap anak, hanya kontak utama baru menjadi penerima pesan berikutnya. |
| WAL-AC03 | Wali berpindah dari anak A ke B saat data A sedang dimuat   | Semua tabel dan ringkasan yang tampil hanya milik B.                                          |
| WAL-AC04 | Wali membuka URL anak lain atau mengirim perubahan presensi | Akses ditolak tanpa menampilkan data atau mengubah catatan.                                   |
| WAL-AC05 | Admin mencabut satu relasi ketika portal sedang terbuka     | Permintaan berikutnya untuk anak itu ditolak, akses anak lain tetap berjalan.                 |

**Modul terkait** · [Akun dan hak akses](02-user-and-role-management.md) · [Data siswa](05-student-management.md) · [Presensi harian dan verifikasi](08-attendance.md) · [Pemberitahuan wali](11-parent-notification.md) · [Riwayat, rekapitulasi dan laporan](13-reports.md)
