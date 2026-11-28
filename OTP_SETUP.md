# Pengaturan OTP Brevo dan Fonnte

Simpan kredensial hanya di `.env` backend atau secret manager server, jangan commit atau bagikan.

## Email melalui Brevo

1. Daftar di https://www.brevo.com/ dan aktifkan layanan email transaksional.
2. Tambahkan dan verifikasi alamat pengirim atau domain di Brevo.
3. Buka Settings > SMTP & API > SMTP dan buat SMTP key. Gunakan SMTP login yang ditampilkan pada halaman tersebut; SMTP key berbeda dari API key.
4. Perbarui nilai berikut di `.env` backend dengan data akun sendiri:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME="LOGIN_SMTP_BREVO"
MAIL_PASSWORD="SMTP_KEY_BREVO"
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="ALAMAT_PENGIRIM_TERVERIFIKASI"
MAIL_FROM_NAME="Gading Service Center"
```

## WhatsApp melalui Fonnte

1. Daftar di https://fonnte.com/ dan tambahkan perangkat WhatsApp pengirim di dashboard.
2. Hubungkan perangkat sesuai panduan Fonnte dan pastikan statusnya tersambung serta kuota tersedia.
3. Salin token perangkat ke `.env` backend:

```dotenv
FONNTE_TOKEN="TOKEN_PERANGKAT_FONNTE"
```

Nomor tujuan harus berisi satu nomor telepon; format lokal Indonesia dan format internasional `+62` didukung. Respons sukses berarti Fonnte menerima pesan untuk diproses, belum menjamin pesan sampai.

## Setelah konfigurasi

Jalankan `php artisan config:clear` dari direktori backend, lalu restart server Laravel. Pada server yang menggunakan cache konfigurasi, buat ulang cache sesuai prosedur deployment. Uji email dan WhatsApp menggunakan akun uji dan periksa inbox, spam, serta status perangkat dan pengiriman Fonnte. Jangan bagikan log, token, atau kode OTP.
