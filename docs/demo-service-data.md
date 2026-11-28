# Data contoh service center

`ServiceCenterDemoSeeder` membuat data fiktif untuk memeriksa dashboard HO,
profil pelanggan, riwayat mesin, lokasi teknisi dan ekspor. Data ditandai
`[DEMO]` pada nama atau `DEMO` pada nomor booking dan serial mesin.

Jalankan migrasi terlebih dahulu pada database lokal yang benar, lalu jalankan:

```powershell
php artisan db:seed --class=ServiceCenterDemoSeeder
```

Seeder ini tidak dipanggil oleh `DatabaseSeeder`. Seeder membatasi lingkungan
ke `local`/`testing` dan host database ke loopback untuk koneksi non-SQLite.
Data terdiri dari 3 cabang, 6 teknisi, 12 pelanggan, 24 unit mesin dan 37 work
order dengan beberapa status, termasuk kunjungan, review dan rincian biaya.
Sebagian pekerjaan berada pada periode sebelumnya agar backlog dapat terlihat.
Satu pelanggan memiliki riwayat pada dua cabang dan unit mesin yang sama.

ID data contoh tetap dan penyisipan tidak memperbarui data yang sudah ada, jadi
menjalankan ulang seeder tidak menggandakan data dan tidak mengembalikan data
demo yang sudah diedit ke keadaan semula. Tanggal relatif dihitung ketika data
pertama dibuat; menjalankan ulang pada bulan berikutnya tidak memindahkan data ke
bulan baru. Akun contoh memiliki kata sandi acak yang tidak disediakan sebagai
kredensial login. Data ini adalah simulasi, bukan transaksi atau lokasi nyata.
