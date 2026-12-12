# Changelog

Semua perubahan penting pada paket ini dicatat di sini.
Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/), dan versi mengikuti [Semantic Versioning](https://semver.org/lang/id/).

## [2.0.0] - Belum dirilis

Rilis mayor yang berfokus pada keamanan webhook. Berisi **breaking changes**; baca bagian "Panduan upgrade" di bawah.

### Keamanan
- Webhook PayPal kini diverifikasi melalui API `verify-webhook-signature`. Sebelumnya tidak diverifikasi sama sekali.
- Semua verifikasi webhook menolak notifikasi bila kunci rahasia belum dikonfigurasi (fail-closed), dan membandingkan signature dengan `hash_equals`.
- Signature Tripay dihitung dari raw body. PayPal juga memakai raw body.
- `getClientIp()` hanya mempercayai header proxy dari daftar trusted proxy.
- Integrasi Duitku tidak lagi memakai SDK resmi, yang menonaktifkan verifikasi SSL.
- Log dan cache tidak lagi ditulis ke direktori `vendor/`. Nilai rahasia di log disamarkan.

### Ditambahkan
- `Support\PaymentStatus`: status baku `success`, `pending`, `failed`, `expired`, `refunded`, `unknown`.
- Hasil callback memuat `amount`, `currency`, `reference`, `provider`, serta `error_code` dan `http_code` saat gagal.
- `PaypalController::captureOrder()` untuk menyelesaikan pembayaran PayPal.
- `Support\Providers`: daftar provider tunggal dan `Providers::controller()`.
- Hierarki exception: `PaymentExceptionInterface` (dengan `getUserMessage()`), `GatewayException`, `InvalidParameterException`, dan `InvalidPayloadException`.
- Listener event pada `CallbackController`, plus event baru `PaymentRefunded`.
- `TransactionLogger::setHandler()` untuk meneruskan log ke logger aplikasi.
- `DuitkuGateway::checkStatus()` dan `PaymentResponse::transactionStatus()`.
- Opsi config: `callback_token` (Xendit), `webhook_id` dan `exchange_rate` (PayPal), `site_url`, `item_category`, dan `item_type` (Xendit).
- Tes PHPUnit, PHPStan level 6, PHP-CS-Fixer (PSR-12), dan CI GitHub Actions untuk PHP 7.4–8.4.

### Diubah
- Dependensi `duitkupg/duitku-php` (hanya tersedia sebagai `dev-master`) dihapus; API Duitku dipanggil langsung. Paket sekarang bisa dipasang dengan `minimum-stability: stable`.
- `order_id` dan `amount` divalidasi. Nominal pecahan ditolak, tidak lagi dibulatkan diam-diam.
- Nilai boolean config berupa string (`"false"`, `"0"`, `"off"`) dibaca dengan benar.
- Kunci SDK Midtrans dan Xendit diset ulang di setiap panggilan agar tidak tertukar antar config.
- Kode dirapikan sesuai PSR-12.

### Diperbaiki
- Xendit tidak lagi memanggil fungsi WordPress (`wp_remote_post`, `home_url`), yang sebelumnya menyebabkan fatal error di luar WordPress.
- `return_url` Midtrans dari config tidak lagi hilang di `PaymentFactory`.
- Alias Tripay `PERMATAAVA` diganti `PERMATAVA`, sehingga Permata VA muncul.
- Kegagalan Duitku tidak lagi mengembalikan URL `#` seolah sukses.
- `DuitkuController` membaca `vaNumber`/`qrString` dari respons Duitku.
- `item_details` diteruskan ke Xendit dan Duitku.
- Data dummy (`Donatur`, `donatur@example.com`, nomor HP palsu) dihapus.

### Dihapus
- `PaymentUtils::PROVIDERS` ditandai deprecated; gunakan `Providers::names()`.

### Panduan upgrade dari 1.x
1. Tambahkan `callback_token` ke config Xendit dan `webhook_id` ke config PayPal.
2. Untuk webhook, kirim raw body (`file_get_contents('php://input')`), bukan hasil `json_decode`.
3. Tangani status baru `expired`, `refunded`, dan `unknown`, lalu cocokkan `amount` dari callback dengan nominal pesanan.
4. PayPal: panggil `captureOrder($_GET['token'])` di halaman `return_url`.
5. Tripay: `customer_details.email` wajib, dan total `item_details` harus sama dengan `amount`.
6. Duitku mode `v2`: `method` wajib diisi.
7. Tangkap `PaymentExceptionInterface` dan tampilkan `getUserMessage()` ke pengguna.

Detail lengkap ada di [docs/implementasi.md](docs/implementasi.md).

[2.0.0]: https://github.com/gusviradigital/gdp-payment-gateway/compare/13d5e8c...HEAD
