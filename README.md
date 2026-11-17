# Temp-mail.io OTP Monitor

Aplikasi Laravel untuk memantau beberapa inbox temp-mail.io dan mengekstrak OTP.

## Penggunaan setelah migrasi

1. Jalankan `composer install` dan `php artisan migrate` untuk instalasi baru.
2. Jalankan `php artisan optimize:clear` dan `php artisan queue:restart` setelah memperbarui aplikasi.
3. Buka `/admin/mail-accounts`, tambahkan atau edit akun dengan alamat lengkap seperti `rmi@olipii.com`. Gunakan domain yang tersedia di temp-mail.io. Alamat lama mail.tm harus diganti manual; data pesan lama tetap tersimpan.
4. Konfigurasi opsional: `TEMPMAIL_BASE_URL`, `TEMPMAIL_APPLICATION_VERSION`, dan `TEMPMAIL_CORS_HEADER` tersedia di `.env.example`.
5. Dashboard dan `/api/otp/data` menyinkronkan semua akun aktif. Kontrak endpoint OTP tetap sama.

Inbox diperiksa lewat `GET /email/{email}/messages`. Jika API mengembalikan 400 dengan kode 101 (Email not found), 404, atau 410, aplikasi memanggil `POST /email/new` dengan nama dan domain yang sama lalu mencoba inbox sekali lagi. Inbox kosong tidak dibuat ulang. Error 401, 403, 429, dan 5xx diteruskan sebagai kegagalan; alamat/domain yang tidak lagi didukung harus diperbarui manual.

Detail diambil lewat `GET /message/{id}`. Field `to`, `body_text`, `body_html`, dan `created_at` dipetakan ke penyimpanan lokal. Pesan dan OTP disimpan dalam satu transaksi dan sinkronisasi akun dikunci untuk mengurangi duplikasi dari polling paralel.

Background worker dapat dimulai dengan `php artisan tempmail:start` (alias lama `mailtm:start` tetap tersedia) dan `php artisan queue:work`. Nama kelas job lama dipertahankan agar job yang sudah antre tetap dapat dijalankan. Scheduler yang sudah ada juga tetap tersedia; gunakan satu cara menjalankan fetcher agar tidak membuat beberapa rantai job berulang.

Kolom database lama dipertahankan agar tidak merusak instalasi yang sudah ada. Bearer token tidak digunakan lagi. Tidak ada migrasi database tambahan yang diperlukan untuk pembaruan ini.

API internal mengikuti contoh curl yang diberikan, bukan API publik berbayar. Header atau respons internal dapat berubah. Uji langsung mengonfirmasi daftar pesan HTTP 200, email tidak ada HTTP 400/kode 101, dan pembuatan email dengan respons `{ "email": "...", "token": "..." }`. Token respons tidak diperlukan untuk endpoint baca yang diberikan. Karakter @ pada path inbox harus literal. Provider dapat menormalisasi nama (misalnya menghapus tanda hubung); aplikasi menolak hasil yang alamatnya berbeda agar penerima tidak berubah diam-diam.

## Pengujian

`php artisan test` (driver PDO SQLite diperlukan; pada runtime lokal ini gunakan `php -d extension=pdo_sqlite vendor/phpunit/phpunit/phpunit`)

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
