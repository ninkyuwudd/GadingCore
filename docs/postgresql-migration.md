# Persiapan migrasi MySQL ke PostgreSQL

Perubahan kode ini ditujukan untuk PostgreSQL 15 atau lebih baru. Jalankan terlebih dahulu pada salinan database dan server staging. Migrasi skema Laravel membuat struktur baru; perintah tersebut **tidak** memindahkan data MySQL. Pengujian PostgreSQL dan pemindahan data produksi masih harus dilakukan pada lingkungan yang tersedia.

## 1. Siapkan sumber dan tujuan

1. Buat cadangan MySQL yang dapat dipulihkan, termasuk semua tabel, file unggahan, dan konfigurasi aplikasi. Uji pemulihan cadangan.
2. Pulihkan cadangan ke database sumber staging. Gunakan akun sumber dengan hak `SELECT` saja. Catat versi aplikasi dan daftar migrasi yang sudah dijalankan pada sumber.
3. Buat database PostgreSQL staging baru dan kosong. Gunakan PostgreSQL 15+, PHP dengan `pdo_pgsql`, serta akun tujuan yang sesuai. Pastikan koneksi aplikasi dan migrasi mengarah ke database staging tersebut, bukan produksi.
4. Konfigurasi koneksi melalui `.env` pada lingkungan staging (`DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). Bersihkan cache konfigurasi saat deployment, kemudian jalankan `php artisan migrate`. Jangan menjalankan `migrate:fresh` pada database yang berisi data.
5. Jangan menjalankan `db:seed` pada tujuan yang akan diisi data lama: tabel pengguna, peran, kota, cabang, dan mesin harus berasal dari sumber.

## 2. Periksa data sumber

Setelah migrasi skema berhasil, jalankan pemeriksaan berikut dari direktori `GadingCore`. Isi variabel secara lokal atau melalui secret manager; jangan menyimpan kata sandi dalam repositori atau membagikannya di chat. DSN PDO tidak memuat kata sandi.

Contoh PowerShell:

```powershell
$env:SOURCE_MYSQL_DSN = 'mysql:host=127.0.0.1;port=3306;dbname=SALINAN_MYSQL;charset=utf8mb4'
$env:SOURCE_MYSQL_USER = 'akun_baca'
$env:SOURCE_MYSQL_PASSWORD = 'ISI_SECARA_AMAN'
$env:TARGET_PGSQL_DSN = 'pgsql:host=127.0.0.1;port=5432;dbname=STAGING_POSTGRES'
$env:TARGET_PGSQL_USER = 'akun_baca_schema'
$env:TARGET_PGSQL_PASSWORD = 'ISI_SECARA_AMAN'
php scripts/postgres_preflight.php
```

Program hanya membaca metadata dan menghitung baris. Hasil `INVALID_UUID`, `ZERO_DATE`, `INVALID_BOOLEAN`, `VALUE_TOO_LONG`, `NULL_IN_REQUIRED_COLUMN`, `SOURCE_ONLY_TABLE`, `SOURCE_ONLY_COLUMN`, dan `TARGET_REQUIRED_COLUMN_MISSING` harus ditangani sebelum salin. `TARGET_ONLY_TABLE` merupakan informasi dan perlu ditinjau. Kode keluar 0 berarti pemeriksaan yang dicakup tidak menemukan masalah, 1 berarti ditemukan masalah, dan 2 berarti pemeriksaan tidak selesai.

Pemeriksaan ini **bukan jaminan seluruh data valid**: tetap periksa nilai numerik, encoding, duplikasi yang dipengaruhi collation, foreign key, UUID biner, urutan identitas, ukuran data, dan isi tabel khusus. Jika ada ID non-UUID seperti `users.id = 1`, buat pemetaan lama-ke-UUID yang konsisten untuk semua kolom yang merujuk kepadanya, termasuk tabel relasi dan relasi polimorfik. Jangan mengganti ID secara acak per tabel karena akan memutus hubungan data. Beberapa kolom polimorfik lama bisa menyimpan nilai angka dan perlu dipetakan sesuai tipe modelnya.

## 3. Salin dan validasi pada staging

Pilih dan uji alat transfer setelah hasil pemeriksaan dan skema sumber diketahui. Gunakan struktur hasil migrasi Laravel, bukan struktur yang dibuat otomatis dengan asumsi MySQL. Salin data dalam urutan foreign key atau gunakan mekanisme pemuatan yang telah diuji; jangan menonaktifkan constraint pada produksi sebagai jalan pintas. Jangan menyalin tabel `migrations` dari sumber karena catatan migrasi tujuan harus sesuai skema yang dibuat di tujuan. Sesuaikan sequence kolom identitas PostgreSQL setelah data disalin.

Bandingkan jumlah baris setiap tabel, relasi yang yatim, UUID yang dipetakan, total transaksi, dan beberapa sampel pelanggan, mesin, booking, status, akses pengguna, laporan, serta ekspor. Uji login dan unggahan secara menyeluruh. Simpan hasil rekonsiliasi dan ulangi dengan snapshot terbaru sebelum perpindahan akhir.

## 4. Perpindahan akhir

Jadwalkan penghentian penulisan aplikasi, ambil cadangan dan snapshot terakhir, ulangi transfer yang sudah teruji, lalu verifikasi hitungan dan fungsi sebelum mengubah koneksi aplikasi. Siapkan prosedur rollback yang mempertimbangkan data yang telah ditulis ke PostgreSQL setelah perpindahan: mengarahkan aplikasi kembali ke MySQL saja tidak memindahkan transaksi baru kembali.

Jangan menjalankan transfer final sebelum lingkungan staging, pemetaan data bermasalah, prosedur transfer, dan hasil pengujian dinyatakan siap.
