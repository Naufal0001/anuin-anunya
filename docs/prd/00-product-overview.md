# 00 Gambaran produk Anuin Aja

[Indeks dan sumber](README.md) · [Rencana evaluasi](14-black-box-testing.md)

**Tujuan produk** adalah membantu SMP Marhas Margahayu Bandung mengubah log kehadiran dari mesin yang sudah digunakan menjadi presensi terverifikasi, catatan pembinaan dan rekap yang dapat ditelusuri. Wali dapat memantau anak yang terhubung dengan akunnya.

## Masalah dan hasil yang ingin dicapai

Menurut draf jurnal bagian pendahuluan dan 3.1, sekolah telah memakai mesin sidik jari dan pengenalan wajah. Data kehadiran belum dimanfaatkan secara optimal untuk memantau keterlambatan. Pemeriksaan atribut oleh OSIS, guru piket dan BK juga memerlukan pencatatan terpusat. Sekolah kesulitan menyusun evaluasi berkala dan wali memiliki akses terbatas terhadap perkembangan anak.

| Pengguna            | Pekerjaan yang perlu diselesaikan                    | Bukti keberhasilan yang dicari                                                               |
| ------------------- | ---------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| Administrator       | Menyiapkan data sekolah dan memeriksa hasil impor    | Setiap baris dapat dijelaskan sebagai diterima atau ditolak beserta alasannya                |
| Guru atau petugas   | Memverifikasi kehadiran dan menindaklanjuti kejadian | Satu siswa dapat ditelusuri dari presensi ke waktu datang, kategori dan tindakan             |
| Orang tua atau wali | Memantau anak dari ponsel                            | Wali dapat memilih anak, membaca rekap dan mengetahui tindak lanjut tanpa melihat siswa lain |

## Posisi implementasi

Aplikasi memakai Laravel, Fortify, Inertia dan React. Login, pengaturan akun dan rute dashboard tersedia. [Dashboard](../../resources/js/pages/dashboard.tsx) masih menampilkan pola pengganti. Skema sekolah mencakup 13 tabel baru serta penambahan kolom pada `users`. Relasi diuji pada tingkat model. Rute dan halaman operasional sekolah, pembatasan per peran, klasifikasi, impor, pengiriman pesan serta laporan belum ditemukan. Seluruh perilaku produk di bawah adalah target rancangan dan usulan untuk divalidasi.

## Alur utama yang diusulkan

```mermaid
flowchart TD
    A[Admin menyiapkan akun, kelas, siswa dan aturan] --> B[Impor log atau input manual]
    B --> C{Data valid?}
    C -->|Tidak| D[Petugas memperbaiki data]
    D --> B
    C -->|Ya| E[Guru memverifikasi presensi]
    E --> F{Terlambat?}
    F -->|Ya| G[Guru melengkapi catatan dan sistem menentukan kategori]
    F -->|Tidak| H[Rekap presensi]
    E --> H
    A --> I[Petugas mencatat pelanggaran]
    I --> J[Riwayat kedisiplinan]
    G --> J
    J --> K{Kategori memicu pesan?}
    K -->|Ya| L[Periksa kontak utama dan antrekan pesan]
    H --> M[Dashboard, laporan dan portal sesuai hak akses]
    J --> M
    L --> N[Kotak masuk wali]
```

Contoh simulasi dengan jadwal 07.00 WIB dan tanpa toleransi. Log masuk 07.10 menjadi usulan status terlambat. Guru memverifikasi waktu, melengkapi alasan dan menyimpan catatan 10 menit. Jika kategori mengaktifkan pemberitahuan, wali utama menerima satu pesan. Rekap menampilkan satu hari hadir terlambat dan riwayat memuat satu kejadian. Jika guru juga mencatat pelanggaran atribut, jumlah hari hadir tetap satu.

## Batas MVP yang diusulkan

- **MVP untuk uji coba satu sekolah** mencakup tiga peran, data master per semester, input manual, impor CSV, verifikasi, kategori durasi dan frekuensi termasuk kombinasi, pembinaan, riwayat, dashboard, laporan layar, portal wali dan notifikasi dalam aplikasi. Portal diselesaikan setelah sumber rekap tersedia.
- **Lanjutan** mencakup impor Excel, sinkronisasi langsung API atau SDK, ekspor PDF dan Excel, bukti foto, kanal WhatsApp, email atau SMS serta ringkasan presensi otomatis. Format dan penyedia memerlukan validasi terpisah.
- **Di luar lingkup** mencakup pendaftaran biometrik, penyimpanan citra wajah atau sidik jari, penggantian perangkat, penilaian akademik, pembayaran dan akun mandiri siswa. Data dari mesin dibatasi pada pengenal dan waktu presensi.

## Matriks hak akses MVP

Dasar pembagian berasal dari UC01–UC17. Tanda — berarti akses ditolak. Wewenang penulisan dipisahkan sesuai aktor pada diagram. Rincian penugasan merupakan usulan D02.

| Tindakan                                       | Administrator | Guru atau petugas berwenang  | Wali              |
| ---------------------------------------------- | ------------- | ---------------------------- | ----------------- |
| Kelola akun, relasi, kelas, siswa dan kategori | Kelola        | Baca yang diperlukan         | —                 |
| Konfigurasi mesin, impor dan log proses        | Kelola        | —                            | —                 |
| Input, koreksi draf dan verifikasi presensi    | —             | Tulis                        | —                 |
| Catat keterlambatan, pelanggaran dan pembinaan | —             | Tulis                        | —                 |
| Dashboard, riwayat dan laporan internal        | Baca sekolah  | Baca sesuai tugas            | —                 |
| Pantau pengiriman dan ulangi pesan gagal       | Kelola        | Lihat hasil kejadian sendiri | —                 |
| Portal dan riwayat keluarga                    | —             | —                            | Baca anak tertaut |
| Baca pesan dan tandai dibaca                   | —             | —                            | Pesan sendiri     |

Perangkat dan layanan pengiriman adalah sistem eksternal. Siswa merupakan subjek data. Hak baca wali tidak memberikan hak mengubah catatan sekolah. Perubahan status baca pesan hanya berlaku bagi penerima.

## Aturan bersama dan kebutuhan nonfungsional usulan

| ID     | Aturan dan cara memeriksanya                                                                                                                                                                                                                                                                               |
| ------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| NFR-01 | Server memeriksa sesi, verifikasi email, status akun, peran dan cakupan pada setiap permintaan data sekolah. Uji akses langsung, pencarian, agregasi dan unduhan dengan akun tanpa izin. Tidak boleh ada isi data di respons yang ditolak.                                                                 |
| NFR-02 | Gunakan tanggal sekolah Asia/Jakarta untuk batas hari, jadwal dan filter inklusif. [Konfigurasi aplikasi](../../config/app.php) memakai UTC. Konversi timestamp saat masuk dan ditampilkan, pertahankan kolom tanggal dan jam lokal tanpa konversi ganda. Uji 00.05 WIB yang masih hari sebelumnya di UTC. |
| NFR-03 | Simpan perubahan yang saling bergantung dalam transaksi. Uji pengiriman formulir ganda dan dua proses bersamaan. Tidak ada presensi, kejadian terkait atau pesan ganda. Kegagalan kanal sesudah penyimpanan tidak menghapus kejadian.                                                                      |
| NFR-04 | Catat pelaku, waktu, objek, alasan koreksi serta perubahan penting pada izin, verifikasi dan pembinaan. Batasi akses log. Skema saat ini belum menyimpan seluruh riwayat perubahan. Uji penelusuran satu koreksi tanpa mengekspos isi konseling ke wali.                                                   |
| NFR-05 | Pada lebar 360 piksel dan desktop, formulir dapat diselesaikan dengan label jelas dan navigasi papan ketik. Status disampaikan dengan teks. Tabel lebar dapat digulir di area tabel. Kesalahan validasi mempertahankan isian yang aman.                                                                    |
| NFR-06 | Target awal waktu tampil dashboard dan daftar harian p95 ≤ 2 detik pada 100 permintaan dengan 500 siswa dan 100.000 baris presensi simulasi. Catat perangkat, jaringan dan jumlah pengguna uji. Sesuaikan beban setelah volume sekolah diketahui.                                                          |
| NFR-07 | Gunakan data fiktif untuk demonstrasi. Batasi kolom respons, log, ekspor dan lampiran sesuai peran. Sebelum memakai data nyata, tetapkan masa simpan, penanggung jawab dan prosedur pemulihan. Uji pemulihan salinan di lingkungan terpisah.                                                               |

## Indikator evaluasi usulan

| Indikator         | Metode                                                                                                                         | Sasaran uji coba                                   |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------- |
| Ketepatan rekap   | Bandingkan setiap sel per kelas dan status dengan hitungan manual pada sampel yang sama                                        | 100% cocok                                         |
| Isolasi data      | Hitung kasus akses lintas wali yang mengembalikan data atau mengubah catatan                                                   | 0 kasus berhasil                                   |
| Keandalan impor   | Impor ulang berkas simulasi yang sama dan hitung tambahan presensi                                                             | 0 duplikasi                                        |
| Efisiensi petugas | Ukur median durasi menyusun rekap satu kelas dengan proses lama dan aplikasi pada data setara, minimal tiga percobaan per cara | Median aplikasi lebih rendah, laporkan kedua nilai |
| Kegunaan portal   | Minta wali menemukan status satu tanggal dan satu tindak lanjut tanpa bantuan, catat jumlah berhasil dan total peserta         | Target awal minimal 4 dari 5 peserta simulasi      |

Angka di atas adalah target pengujian. Belum ada pengukuran lapangan atau persetujuan mitra yang menyatakan target tercapai.

## Keputusan yang perlu divalidasi

| ID  | Penanggung jawab usulan | Keputusan dan dampak                                                      | Asumsi untuk prototipe                                                                         |
| --- | ----------------------- | ------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| D01 | Admin sekolah           | Identitas login dan pembuatan akun                                        | Email mengikuti Fortify, admin menyediakan akun, tanpa registrasi publik saat uji sekolah      |
| D02 | Kesiswaan dan BK        | Tugas per petugas, terutama OSIS, akses kelas dan catatan sensitif        | Guru uji diberi cakupan eksplisit, OSIS tanpa akses mandiri sampai ditetapkan                  |
| D03 | Operator mesin          | Merek, model, contoh ekspor, arti pemindaian berulang dan zona waktu      | CSV contoh dengan kolom masuk dan pulang terpisah, input manual tetap tersedia                 |
| D04 | Kesiswaan               | Jadwal, toleransi, frekuensi, prioritas kategori, aturan pesan dan sanksi | Gunakan contoh pada [Rencana pengujian black-box](14-black-box-testing.md) hanya saat simulasi |
| D05 | Wali kelas dan admin    | Perpindahan, koreksi setelah verifikasi dan penutupan periode             | Simpan riwayat kelas, kunci hasil verifikasi, tunda koreksi final sampai prosedur disepakati   |
| D06 | Pihak sekolah dan wali  | Kontak penerima, informasi yang boleh tampil, retensi dan kanal           | Satu kontak utama aktif, ringkasan terbatas dalam aplikasi, tanpa bukti foto                   |
| D07 | Operator dan pimpinan   | Format laporan dan volume penggunaan                                      | Rekap di layar, ukur beban dengan data uji NFR-06                                              |

## Kesiapan uji dan serah terima

Sebelum uji dengan data nyata, catat persetujuan atas keputusan yang memengaruhi data, akses dan operasi sekolah. Siapkan cadangan dan jalur koreksi jika presensi salah. Untuk evaluasi akademik, jalankan kriteria per modul dan pengujian lintas modul, dokumentasikan temuan, lakukan perbaikan serta uji ulang. Sertakan versi aplikasi, bukti anonim, panduan tiap peran, hasil pengukuran dan daftar keterbatasan saat serah terima.
