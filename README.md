# GDP Payment Gateway

> Pustaka integrasi multi Payment Gateway yang fleksibel, seragam, dan siap pakai untuk aplikasi PHP. Dikembangkan oleh **Gusvira Digital**.

---

## Daftar Isi
- [Tentang Proyek](#tentang-proyek)
- [Fitur Utama](#fitur-utama)
- [Penyedia Pembayaran yang Didukung](#penyedia-pembayaran-yang-didukung)
- [Persyaratan](#persyaratan)
- [Pemasangan](#pemasangan)
- [Penggunaan Dasar](#penggunaan-dasar)
- [Struktur Direktori](#struktur-direktori)
- [Pengembangan](#pengembangan)
- [Keamanan](#keamanan)
- [Dukungan](#dukungan)
- [Lisensi](#lisensi)

---

## Tentang Proyek
Paket ini menyediakan cara yang sederhana dan konsisten untuk mengintegrasikan berbagai layanan pembayaran ke dalam aplikasi PHP Anda. Didesain agar **bersifat umum**, sehingga dapat digunakan untuk segala kebutuhan transaksi: toko daring, layanan berlangganan, sistem donasi, pembayaran jasa, dan lain-lain — tidak terbatas pada satu jenis penggunaan saja.

Menggunakan pola desain **Factory Pattern** serta mengikuti standar penulisan kode **PSR-4**, sehingga mudah dipelajari, dikembangkan, dan disesuaikan dengan berbagai kerangka kerja aplikasi.

**Informasi Resmi:**
- Pengembang: [Gusvira Digital](https://gusviradigital.co.id/)
- Situs Resmi: https://gusviradigital.co.id/
- Repositori: https://github.com/gusviradigital/gdp-payment-gateway
- Lisensi: MIT

---

## Fitur Utama
- ✅ Satu antarmuka untuk mengelola banyak penyedia pembayaran
- ✅ Penanganan notifikasi balik (callback/webhook) yang aman
- ✅ Verifikasi tanda tangan untuk mencegah manipulasi data
- ✅ Status pembayaran baku untuk semua provider (`PaymentStatus`)
- ✅ Pencatatan aktivitas webhook (opsional, data rahasia disamarkan)
- ✅ Event saat status pembayaran berubah, siap diteruskan ke dispatcher framework
- ✅ Hierarki exception dengan pesan yang aman ditampilkan ke pengguna
- ✅ Sepenuhnya dapat disesuaikan dan diperluas

---

## Penyedia Pembayaran yang Didukung
- Midtrans
- Xendit
- Tripay
- Duitku
- PayPal

---

## Persyaratan
- PHP versi **7.4 – 8.4**
- Ekstensi PHP: `json`, `curl`

---

## Pemasangan
Gunakan Composer untuk memasang paket ini:

```bash
composer require gusviradigital/gdp-payment-gateway:^2.0
```

Semua dependensi memakai versi rilis stabil, jadi tidak perlu mengubah *minimum-stability* proyek Anda.

---

## Penggunaan Dasar

Untuk dokumentasi penggunaan yang lebih lengkap dan detail, silakan baca **[Panduan Implementasi Lengkap](docs/implementasi.md)**.

### Contoh Membuat Transaksi Pembayaran
```php
<?php

require __DIR__ . '/vendor/autoload.php';

use GusviraDigital\GdpPaymentGateway\Controllers\MidtransController;

// 1. Siapkan array konfigurasi (dari database atau environment)
$config = [
    'server_key' => 'SB-Mid-server-xxxx',
    'client_key' => 'SB-Mid-client-xxxx',
    'is_production' => false,
];

// 2. Inisialisasi controller
$controller = new MidtransController($config);

// 3. Buat transaksi
$params = [
    'order_id' => 'ORDER-12345',
    'amount' => 100000,
    'method' => 'bca', // atau 'snap', dll.
];

$response = $controller->createTransaction($params);

echo "URL Pembayaran: " . $response->paymentUrl;
```

### Penanganan Notifikasi Balik (Webhook)
Gunakan `CallbackController` untuk memproses pembaruan status pembayaran yang dikirimkan secara otomatis oleh penyedia layanan pembayaran. Setiap notifikasi diverifikasi (signature/token) sebelum diproses. Jika kunci verifikasi belum dikonfigurasi, notifikasi ditolak.

```php
$result = (new CallbackController())->handle('midtrans', file_get_contents('php://input'), $config);
// $result['transaction_status']: success | pending | failed | expired | refunded | unknown
// Selalu cocokkan $result['amount'] dengan nominal pesanan Anda.
```

Lihat [Panduan Implementasi](docs/implementasi.md#5-menangani-webhook-callback) untuk contoh lengkap.

---

## Struktur Direktori
```
gdp-payment-gateway/
├── src/
│   ├── Contracts/          # Antarmuka controller & gateway
│   ├── Controllers/        # Controller per provider & CallbackController (webhook)
│   ├── Gateways/           # Implementasi API masing-masing provider
│   ├── Libraries/          # PaymentFactory & PaymentResponse
│   ├── Utilities/          # Verifikasi signature, logger, helper
│   ├── Helpers/            # Fungsi global (deprecated)
│   ├── Support/            # Providers, PaymentStatus, registry channel, cache
│   ├── Events/             # Event perubahan status pembayaran
│   └── Exceptions/         # Hierarki exception (PaymentExceptionInterface)
├── tests/                  # Tes PHPUnit
├── docs/                   # Panduan implementasi
├── composer.json
├── README.md
└── LICENSE
```

---

## Pengembangan

Persiapan:

```bash
composer install
```

Perintah yang tersedia:

| Perintah | Fungsi |
|---|---|
| `composer test` | Jalankan tes PHPUnit |
| `composer analyse` | Analisis statis PHPStan (level 6) |
| `composer cs` | Cek coding standard PSR-12 tanpa mengubah file |
| `composer cs-fix` | Rapikan kode sesuai PSR-12 secara otomatis |
| `composer check` | Jalankan ketiga pengecekan di atas |

Setiap push ke `main` dan setiap pull request diuji otomatis oleh GitHub Actions di PHP 7.4–8.4.

---

## Keamanan
Harap segera melaporkan segala celah keamanan yang ditemukan ke alamat email: **security@gusviradigital.co.id**. Jangan melaporkan masalah keamanan melalui pelacakan isu publik.

---

## Dukungan
Untuk bantuan, pertanyaan, atau saran:
- 📧 Email: support@gusviradigital.co.id
- 📝 Laporan Masalah: [GitHub Issues](https://github.com/gusviradigital/gdp-payment-gateway/issues)
- 🌐 Informasi Lain: https://gusviradigital.co.id/

---

## Lisensi
Paket ini dirilis di bawah lisensi MIT. Silakan lihat berkas [LICENSE](LICENSE) untuk rincian lebih lanjut.

---