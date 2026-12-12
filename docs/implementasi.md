# Implementasi GDP Payment Gateway

Library ini bersifat **framework-agnostic**, artinya dapat digunakan pada berbagai framework PHP (seperti Laravel, CodeIgniter, Symfony, atau Native PHP).

## 1. Instalasi

Karena ini adalah package composer, pastikan Anda telah menjalankan `composer install` pada direktori root, dan autoloader Composer telah dimuat di aplikasi Anda.

```php
require_once __DIR__ . '/vendor/autoload.php';
```

## 2. Konfigurasi
Konfigurasi diberikan sebagai array saat membuat controller. Simpan kunci rahasia di `.env` atau database, **jangan** di repositori.

Setiap controller menerima config milik provider-nya sendiri:

```php
$midtransConfig = [
    'server_key'    => 'SB-Mid-server-xxxx', // wajib, juga untuk verifikasi webhook
    'client_key'    => 'SB-Mid-client-xxxx',
    'is_production' => false,
    'return_url'    => 'https://domain-anda.com/payment-finish', // opsional, halaman setelah Snap selesai
];

$xenditConfig = [
    'api_key'        => 'xnd_development_xxxx',
    'callback_token' => 'xxxx', // wajib: Callback Verification Token dari dashboard Xendit
    'mode'           => 'invoice', // atau 'coreapi'
    'return_url'     => 'https://domain-anda.com/payment-finish',
    // Opsional, untuk item pada mode coreapi (beberapa paylater mewajibkan URL item):
    'site_url'       => 'https://domain-anda.com',
    'item_category'  => 'General',
    'item_type'      => 'DIGITAL',
];

$tripayConfig = [
    'api_key'       => 'DEV-xxxx',
    'private_key'   => 'xxxx', // wajib untuk verifikasi webhook
    'merchant_code' => 'T0000',
    'is_production' => false,
];

$duitkuConfig = [
    'merchant_code' => 'DXXXX', // wajib untuk verifikasi webhook
    'api_key'       => 'xxxx',  // wajib untuk verifikasi webhook
    'sandbox_mode'  => true,
];

$paypalConfig = [
    'client_id'     => 'xxxx',
    'client_secret' => 'xxxx',
    'webhook_id'    => 'WH-xxxx', // wajib: ID webhook dari PayPal Developer Dashboard
    'sandbox_mode'  => true,
    'exchange_rate' => null, // opsional: kurs tetap USD→IDR; null = kurs otomatis (cache 12 jam)
];
```

> Jika kunci yang dibutuhkan untuk verifikasi webhook kosong, webhook **ditolak** (`error_code: invalid_config`), bukan diterima tanpa verifikasi.

Nilai boolean (`is_production`, `sandbox_mode`) boleh berupa string dari database/.env: `"1"`, `"true"`, `"on"` dianggap `true`; `"0"`, `"false"`, `"off"` dianggap `false`.

Daftar channel aktif (langkah 3) memakai format config yang berbeda, misalnya `midtrans_enabled` dan `midtrans_enabled_channels`.

## 3. Menampilkan Metode Pembayaran Aktif

Anda dapat menggunakan helper yang disediakan untuk mengambil daftar metode pembayaran yang aktif. Metode pembayaran dikelompokkan berdasarkan kategori.

```php
// Jika Anda tidak menggunakan Composer autoload files, pastikan menginclude helper:
require_once __DIR__ . '/src/Helpers/helpers.php';

// Pastikan Anda sudah menyiapkan $config seperti pada langkah 2

// Ambil daftar metode
$channelsResponse = gdp_payment_get_active_channels($config, 'https://domain-anda.com/assets/images/payment/');

if ($channelsResponse->status === 'success') {
    $activeCategories = $channelsResponse->data;
    foreach ($activeCategories as $categoryKey => $categoryData) {
        echo "Kategori: " . $categoryData['label'] . "\n";
        foreach ($categoryData['methods'] as $code => $method) {
            echo "- " . $method['name'] . " (" . $code . ")\n";
        }
    }
}
```

## 4. Membuat Transaksi Pembayaran

Library ini memisahkan Controller berdasarkan *payment gateway*-nya. Anda dapat menggunakan `MidtransController`, `XenditController`, `TripayController`, `DuitkuController`, `PaypalController`, atau `ManualController`.

```php
use GusviraDigital\GdpPaymentGateway\Controllers\MidtransController;
use GusviraDigital\GdpPaymentGateway\Exceptions\PaymentExceptionInterface;

// Pastikan Anda meneruskan array $config
// Anda bisa mengganti ini dengan XenditController($config), TripayController($config), dll sesuai kebutuhan.
$controller = new MidtransController($config);

$params = [
    'order_id' => 'ORDER-12345',
    'amount' => 150000,
    'method' => 'bca', // atau 'snap' untuk mode Pop-up
    'description' => 'Pembayaran Tagihan',
    'customer_details' => [
        'first_name' => 'Budi',
        'email' => 'budi@example.com',
        'phone' => '08123456789'
    ],
    // URL opsional jika Anda ingin overide dari konfigurasi Option
    'return_url' => 'https://domain-anda.com/payment-finish'
];

try {
    $response = $controller->createTransaction($params);
    
    echo "Status: " . $response->status . "\n";
    echo "URL Pembayaran: " . $response->paymentUrl . "\n";
    echo "Referensi: " . $response->reference . "\n";
    
    // Simpan ke database Anda
    
} catch (PaymentExceptionInterface $e) {
    // getMessage()     : detail teknis → log saja
    // getUserMessage() : pesan aman → tampilkan ke pengguna
    error_log($e->getMessage());
    echo $e->getUserMessage();
}
```

Controller juga bisa dibuat dari nama provider (misal dari pilihan pengguna):

```php
use GusviraDigital\GdpPaymentGateway\Support\Providers;

$controller = Providers::controller('xendit', $xenditConfig); // InvalidProviderException jika tidak dikenal
```

### Jenis exception

Semua exception library mengimplementasikan `GusviraDigital\GdpPaymentGateway\Exceptions\PaymentExceptionInterface`.

| Exception | Kapan |
|---|---|
| `InvalidParameterException` | Parameter transaksi tidak valid. Turunan `\InvalidArgumentException`; pesannya aman ditampilkan. |
| `InvalidConfigException` | Kunci API / konfigurasi kosong atau tidak valid. |
| `InvalidProviderException` | Nama provider tidak dikenal. |
| `GatewayException` | API gateway menolak/gagal dihubungi. Detail di `getMessage()` dan `getPrevious()`. |
| `VerificationFailedException`, `InvalidPayloadException` | Webhook tidak valid (ditangani otomatis oleh `CallbackController`). |

`$response->status` berisi status mentah dari gateway (`PENDING`, `REQUIRES_ACTION`, dll). Gunakan `$response->transactionStatus()` untuk status baku (`PaymentStatus`).

### Aturan parameter

| Parameter | Aturan |
|---|---|
| `order_id` | Wajib, 1–50 karakter: huruf, angka, `.`, `_`, `~`, `-`. Harus unik per transaksi. |
| `amount` | Wajib, bilangan bulat positif dalam Rupiah. Nilai pecahan ditolak (tidak dibulatkan). |
| `item_details` | Opsional. Untuk Tripay, total `price × quantity` **harus sama** dengan `amount`. |
| `customer_details.email` | Wajib untuk Tripay dan Xendit Direct Debit (tidak ada lagi email palsu sebagai pengganti). |
| `customer_details.phone` | Wajib untuk Xendit Direct Debit. |
| `token_id` | Wajib untuk kartu kredit (Midtrans.js / Xendit.js). |

### PayPal: nominal dalam USD

PayPal ditagihkan dalam USD hasil konversi dari Rupiah. Simpan `$response->payload['converted_amount']` (berisi `value`, `currency`, dan `exchange_rate`) di pesanan Anda, karena webhook PayPal melaporkan nominal dalam USD. Nominal yang setelah dikonversi kurang dari $0.01 ditolak.

## 5. Menangani Webhook (Callback)

Gateway pembayaran akan mengirimkan request (webhook) ketika status pembayaran berubah. Anda harus membuat endpoint di aplikasi Anda (misal: `POST /api/payment/callback/midtrans`).

```php
use GusviraDigital\GdpPaymentGateway\Controllers\CallbackController;
use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;

$provider = 'midtrans';                       // Ambil dari route, mis. /api/payment/callback/{provider}
$config   = $midtransConfig;                  // Config provider tersebut (langkah 2)

// 1. Ambil RAW body. Jangan pakai json_decode lebih dulu:
//    signature Tripay & PayPal dihitung dari body asli byte per byte.
$payload = file_get_contents('php://input');
// Duitku mengirim form-urlencoded; raw body di atas tetap bisa dipakai (atau $_POST).

// 2. Header dibaca otomatis bila argumen ke-4 tidak diisi.
//    Di framework, teruskan header request (mis. Laravel: $request->headers->all()).
$result = (new CallbackController())->handle($provider, $payload, $config);

if ($result['status'] === 'error') {
    // invalid_signature (401), invalid_payload (400), invalid_provider (404),
    // invalid_config / internal_error (500 → provider akan mengirim ulang)
    http_response_code($result['http_code']);
    echo json_encode(['status' => 'error']);
    exit;
}

if ($result['status'] === 'ignored') {
    // Event yang tidak terkait status pembayaran
    http_response_code(200);
    exit;
}

$order = findOrder($result['order_id']); // fungsi milik aplikasi Anda

// 3. WAJIB: cocokkan nominal dengan pesanan di database.
//    Untuk PayPal, amount dalam USD (bandingkan dengan nominal USD saat order dibuat).
if ($order === null || (float) $order->amount !== $result['amount']) {
    http_response_code(400);
    exit;
}

// 4. Idempoten: webhook bisa dikirim lebih dari sekali / tidak berurutan.
//    Jangan turunkan status pesanan yang sudah lunas kecuali karena refund.
switch ($result['transaction_status']) {
    case PaymentStatus::SUCCESS:  /* tandai lunas (jika belum) */ break;
    case PaymentStatus::PENDING:  /* biarkan menunggu */          break;
    case PaymentStatus::FAILED:   /* batalkan jika belum lunas */  break;
    case PaymentStatus::EXPIRED:  /* kedaluwarsa jika belum lunas */ break;
    case PaymentStatus::REFUNDED: /* tandai refund */              break;
    case PaymentStatus::UNKNOWN:  /* jangan ubah apa pun */        break;
}

http_response_code(200);
echo json_encode(['status' => 'ok']);
```

### Struktur hasil callback

| Field | Keterangan |
|---|---|
| `status` | `success`, `ignored`, atau `error` |
| `transaction_status` | `success`, `pending`, `failed`, `expired`, `refunded`, `unknown` (lihat `PaymentStatus`) |
| `order_id` | ID pesanan milik aplikasi Anda |
| `amount`, `currency` | Nominal yang dilaporkan gateway; **wajib** dicocokkan dengan pesanan |
| `reference` | ID transaksi di sisi gateway |
| `raw_response` | Payload asli |
| `error_code`, `http_code`, `message` | Hanya saat `status = error`; pesan aman untuk ditampilkan |

### Catatan per provider

- **Midtrans**: `capture` dengan `fraud_status = challenge` dikembalikan sebagai `pending` (perlu review di dashboard).
- **Xendit**: `callback_token` wajib diisi. Mendukung webhook Invoice (`external_id`) dan Payment Request (`event: payment.*`, mode `coreapi`).
- **Tripay**: payload wajib raw body. Hanya event `X-Callback-Event: payment_status` yang diproses.
- **PayPal**: payload wajib raw body, dan `webhook_id` wajib diisi. Verifikasi dilakukan lewat API PayPal; jika PayPal tidak dapat dihubungi, hasilnya `internal_error` (500) sehingga PayPal akan mengirim ulang.
  `CHECKOUT.ORDER.APPROVED` berarti pembeli **sudah menyetujui tetapi belum membayar** (`transaction_status: pending`, `requires_capture: true`). Capture order di halaman `return_url`:

  ```php
  $capture = (new PaypalController($paypalConfig))->captureOrder($_GET['token']);
  if ($capture['transaction_status'] === PaymentStatus::SUCCESS) {
      // lunas; $capture['order_id'] berisi order_id aplikasi
  }
  ```

### Event (opsional)

`CallbackController` dapat menerima listener yang dipanggil untuk setiap notifikasi terverifikasi, berupa objek `PaymentSuccess`, `PaymentPending`, `PaymentFailed`, `PaymentExpired`, atau `PaymentRefunded` (semuanya turunan `PaymentEvent`). Teruskan ke dispatcher framework Anda:

```php
use GusviraDigital\GdpPaymentGateway\Events\PaymentEvent;

$callback = new CallbackController(function (PaymentEvent $event, array $result) {
    // Laravel: event($event);  Symfony: $dispatcher->dispatch($event);
});
```

Jika listener melempar exception, hasilnya `internal_error` (HTTP 500) sehingga provider akan mengirim ulang notifikasi.

## 6. Log & Cache

**Log** nonaktif secara default. Aktifkan salah satu:

```php
use GusviraDigital\GdpPaymentGateway\Utilities\TransactionLogger;

// a) Teruskan ke logger aplikasi (disarankan), mis. PSR-3 / Monolog
TransactionLogger::setHandler(function (string $level, string $message, array $context) use ($logger) {
    $logger->log($level, $message, $context);
});

// b) Atau tulis ke file harian — gunakan direktori DI LUAR webroot
TransactionLogger::setLogPath('/var/app/storage/logs/payment');
```

Yang dicatat: hasil webhook (order_id, status, nominal, reference) dan alasan penolakan. Payload mentah tidak dicatat, dan nilai dengan nama seperti `key`, `secret`, `token`, `signature`, `password`, atau `card` disamarkan.

**Cache** (saat ini hanya kurs USD untuk PayPal) disimpan di direktori temp sistem. Untuk memindahkannya:

```php
use GusviraDigital\GdpPaymentGateway\Support\ConfigCache;

ConfigCache::setPath('/var/app/storage/cache/payment');
```

## Polling vs SSE

Seperti yang disarankan, untuk kompatibilitas framework yang maksimal (terutama di PHP tradisional dengan Apache/Nginx + PHP-FPM), gunakan **Polling** (AJAX Requests setiap beberapa detik) untuk mengecek status transaksi dari frontend alih-alih menggunakan SSE atau WebSocket yang dapat menyebabkan *worker exhaustion*.
