# 04 Kelas dan wali kelas

[Indeks](README.md) · [Aturan bersama](00-product-overview.md) · UC02 · Data pendukung aktivitas 02 dan 05

> Sebagai administrator, saya ingin mengatur rombongan belajar setiap semester agar guru dan petugas memilih daftar siswa yang benar.

## Kondisi saat ini

[SchoolClass](../../app/Models/SchoolClass.php) menggunakan tabel `classes`. [Migrasi kelas](../../database/migrations/2026_12_31_000003_create_classes_table.php) mewajibkan periode, nama dan tingkat. Wali kelas opsional. Nama unik dalam satu periode. Siswa merujuk kelas lewat `class_id`.

## Kebutuhan fungsional

| ID     | Dasar     | Perilaku yang diharapkan                                                                                                                       |
| ------ | --------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| KLS-01 | Rancangan | Admin mengelola nama kelas, tingkat SMP 7–9, periode dan wali kelas. Tampilkan siswa menurut kelas.                                            |
| KLS-02 | Usulan    | Pangkas spasi berlebih dan bandingkan nama tanpa membedakan huruf besar. Batasi 30 karakter. Periode berbeda dapat menggunakan nama yang sama. |
| KLS-03 | Usulan    | Hanya akun petugas aktif yang layak menurut penugasan sekolah dapat dijadikan wali kelas. Perubahan wali harus memperbarui cakupan terkait.    |
| KLS-04 | Usulan    | Kelas yang memiliki siswa atau riwayat tidak dapat dihapus atau dialihkan ke semester lain. Buat kelas baru saat pergantian semester.          |

## Alur layar dan aturan bisnis

Pilih semester → lihat daftar per tingkat beserta jumlah siswa → tambah atau sunting kelas → periksa wali → simpan. Detail membuka daftar siswa pada periode yang dipilih. Kelas baru tanpa siswa menampilkan tautan untuk menambah siswa. Gunakan label “Belum ditugaskan” saat wali kosong.

Istilah wali kelas merujuk guru. Hubungan keluarga dikelola terpisah pada modul portal. Saat riwayat tersedia, ambil jumlah siswa berdasarkan penempatan pada semester dan tanggal acuan.

## Kriteria penerimaan MVP

| ID       | Kondisi dan tindakan                                               | Hasil yang diharapkan                             |
| -------- | ------------------------------------------------------------------ | ------------------------------------------------- |
| KLS-AC01 | Admin membuat “VII A” lalu “ vii a ” pada semester yang sama       | Nama kedua ditolak setelah normalisasi.           |
| KLS-AC02 | Admin membuat VII A pada semester berikutnya                       | Kelas baru kosong dan memiliki identitas berbeda. |
| KLS-AC03 | Admin memilih akun orang tua atau guru nonaktif sebagai wali kelas | Permintaan ditolak meskipun dikirim langsung.     |
| KLS-AC04 | Admin menghapus kelas berisi siswa                                 | Daftar siswa dan kelas tetap utuh.                |

**Modul terkait** · [Akun dan hak akses](02-user-and-role-management.md) · [Tahun ajaran dan semester](03-academic-year.md) · [Data siswa](05-student-management.md)
