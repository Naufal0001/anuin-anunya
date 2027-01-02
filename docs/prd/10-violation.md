# 10 Pelanggaran dan pembinaan

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC04, UC10 · Aktivitas 04

> Sebagai petugas, saya ingin mendokumentasikan pelanggaran dan tindak lanjutnya sehingga guru BK dapat memantau perkembangan kasus.

## Kondisi saat ini

Admin membuka **Kategori pelanggaran** untuk menyiapkan jenis pelanggaran. Tidak ada kategori bawaan. Perubahan kategori yang sudah dipakai menghasilkan versi baru. Kasus lama tetap merujuk ke versi saat kejadian dicatat.

Petugas dengan izin `violation` membuka **Pelanggaran** dari dashboard kelas atau memilih **Catat pelanggaran** di daftar siswa. Tanggal kejadian menggunakan WIB dan menentukan penempatan siswa. Petugas dengan izin `guidance` membuka **Pembinaan** lalu **Detail** untuk mencatat rencana dan hasil. [Pengelolaan kasus](../../app/Http/Controllers/ViolationController.php) membatasi akses berdasarkan kelas dalam semester aktif.

Portal wali menampilkan jenis, waktu, dan ringkasan publik. Jika pemicu aktif, sistem mengirim pesan dalam aplikasi kepada satu wali utama aktif. Jika penerima tidak pasti, kasus tetap tersimpan dan petugas mendapat pemberitahuan untuk meminta pemeriksaan kontak oleh admin. Pengelolaan pengiriman ulang mengikuti PRD 11. Unggahan foto menunggu D06.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                                                                              |
| ------ | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PLG-01 | Rancangan | Admin mengelola kode unik, nama, kelompok atribut (`uniform`), kedisiplinan (`discipline`) atau lainnya (`other`), tingkat `minor`, `moderate` atau `major`, saran tindakan dan pemicu pemberitahuan. |
| PLG-02 | Rancangan | Petugas memilih siswa, kelompok dan jenis, mengisi waktu kejadian, lokasi, kronologi serta tindak lanjut. Simpan ke riwayat dan evaluasi pemicu pesan.                                                |
| PLG-03 | Usulan    | Wajibkan siswa aktif, waktu dalam periode dan tidak di masa depan, kategori aktif yang sesuai dan kronologi berisi teks. Lokasi opsional maksimal 100 karakter. Ambil pencatat dari sesi.             |
| PLG-04 | Usulan    | Terapkan alur `recorded` → `under_guidance` → `resolved`. Hanya petugas dengan izin pembinaan dapat mengubah status. Catat waktu, pelaku, perubahan dan tindakan. Kasus selesai terkunci.             |
| PLG-05 | Lanjutan  | Dukung foto bukti privat setelah D06. Tetapkan batas berkas, validasi isi, masa simpan dan izin akses sebelum membuka unggahan.                                                                       |

## Alur layar dan aturan bisnis

Petugas membuka profil siswa → pilih Catat pelanggaran → pilih kelompok dan kategori → isi kronologi → tinjau siswa dan pemicu pesan → simpan. Lokasi dan tindakan awal dapat dikosongkan. Saran sanksi perlu ditinjau petugas dan tidak dijatuhkan otomatis. Jika kategori kosong, arahkan admin menyiapkan kategori.

Detail kasus menampilkan status dan riwayat pembinaan. Saat memulai pembinaan wajibkan rencana tindakan, saat selesai wajibkan hasil. Pisahkan uraian internal dari ringkasan yang layak dilihat wali. Usulkan riwayat tindakan dan kolom ringkasan publik karena satu `follow_up_action` belum membedakan keduanya.

Pelanggaran tidak memerlukan presensi terlambat. Dua kejadian berbeda pada hari yang sama boleh dicatat. Gunakan identitas pengiriman formulir agar klik ulang untuk satu kejadian tidak menghasilkan dua kasus. Simpan perubahan kategori yang sudah digunakan sebagai versi baru.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                                         | Hasil yang diharapkan                                                                        |
| -------- | ---------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| PLG-AC01 | Petugas mencatat atribut tidak lengkap tanpa foto                            | Kasus berstatus tercatat dan muncul satu kali pada riwayat.                                  |
| PLG-AC02 | Kategori dinonaktifkan sesudah formulir dibuka                               | Penyimpanan ditolak, kronologi tetap tersedia untuk diperiksa.                               |
| PLG-AC03 | Petugas mengirim formulir yang sama dua kali kemudian mencatat kejadian lain | Ada dua kasus berbeda dan setiap pemicu diproses satu kali.                                  |
| PLG-AC04 | Petugas mencoba langsung menyelesaikan kasus tercatat                        | Peralihan ditolak dan status tetap tercatat.                                                 |
| PLG-AC05 | Guru berwenang menambahkan rencana lalu hasil pembinaan                      | Kasus selesai, dua perubahan dapat ditelusuri dan catatan internal tidak terlihat di portal. |

**Modul terkait** · [Akun dan hak akses](02-user-and-role-management.md) · [Data siswa](05-student-management.md) · [Pemberitahuan wali](11-parent-notification.md) · [Riwayat, rekapitulasi dan laporan](13-reports.md)
