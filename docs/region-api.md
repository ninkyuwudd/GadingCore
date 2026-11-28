# Data wilayah Indonesia

Endpoint `/api/v1/region/{province|regency|district|village}` dan endpoint detail `/api/v1/region/{level}/{code}` menyesuaikan API Emsifa v2 untuk Web Admin dan aplikasi mobile. Data disimpan dalam cache selama 24 jam dan membutuhkan koneksi HTTPS keluar ke `www.emsifa.com` saat cache belum tersedia.

Sumber: [API Data Wilayah Indonesia oleh Emsifa](https://github.com/emsifa/api-wilayah-indonesia), menggunakan data dari repositori `cahyadsn/wilayah` dan `cahyadsn/wilayah_kodepos`. Kode wilayah yang diteruskan ke aplikasi menggunakan digit tanpa tanda titik agar sesuai format data yang sudah ada.

Contoh: `GET /api/v1/region/regency?provinceCode=35&name=Blitar&page=1&limit=10`. Jika sumber tidak tersedia, respons berstatus 503; respons kosong tidak disimpan sebagai hasil sukses.
