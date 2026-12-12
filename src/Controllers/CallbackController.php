<?php

namespace GusviraDigital\GdpPaymentGateway\Controllers;

use GusviraDigital\GdpPaymentGateway\Events\PaymentEvent;
use GusviraDigital\GdpPaymentGateway\Exceptions\GatewayException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidPayloadException;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidProviderException;
use GusviraDigital\GdpPaymentGateway\Exceptions\VerificationFailedException;
use GusviraDigital\GdpPaymentGateway\Support\Providers;
use GusviraDigital\GdpPaymentGateway\Utilities\PaymentUtils;
use GusviraDigital\GdpPaymentGateway\Utilities\TransactionLogger;
use Throwable;

class CallbackController
{
    /** @var callable|null */
    private $listener;

    /**
     * @param callable|null $listener Dipanggil untuk setiap notifikasi terverifikasi dengan status yang dikenali:
     *                                function (PaymentEvent $event, array $result): void
     *                                Exception dari listener menghasilkan error 500 sehingga provider mengirim ulang.
     */
    public function __construct(?callable $listener = null)
    {
        $this->listener = $listener;
    }

    /**
     * Verifikasi dan terjemahkan webhook dari provider.
     *
     * Hasil sukses:  status = 'success', plus transaction_status, order_id, amount, currency, reference, raw_response.
     * Hasil diabaikan: status = 'ignored' (balas HTTP 200 agar provider tidak mengirim ulang).
     * Hasil gagal:   status = 'error', plus error_code, http_code, message (aman ditampilkan).
     *
     * @param string     $provider Nama provider (lihat Providers::names())
     * @param mixed      $payload  Raw body request, mis. file_get_contents('php://input'). Untuk Duitku boleh $_POST.
     * @param array      $config   Konfigurasi provider (kunci rahasia, webhook_id, dll)
     * @param array|null $headers  Header request. null = dibaca otomatis dari request saat ini.
     */
    public function handle(string $provider, $payload, array $config, ?array $headers = null): array
    {
        $provider = strtolower(trim($provider));
        $headers = PaymentUtils::normalizeHeaders($headers ?? PaymentUtils::getRequestHeaders());

        try {
            if (!Providers::isSupported($provider)) {
                throw new InvalidProviderException('Provider webhook tidak dikenal.');
            }

            $result = Providers::controller($provider, $config)->handleCallback($payload, $headers);

            TransactionLogger::log($provider, 'Webhook diterima', [
                'status' => $result['status'] ?? null,
                'order_id' => $result['order_id'] ?? null,
                'transaction_status' => $result['transaction_status'] ?? null,
                'amount' => $result['amount'] ?? null,
                'currency' => $result['currency'] ?? null,
                'reference' => $result['reference'] ?? null,
            ]);

            if ($this->listener !== null) {
                $event = PaymentEvent::fromCallbackResult($result);
                if ($event !== null) {
                    ($this->listener)($event, $result);
                }
            }

            return $result;
        } catch (VerificationFailedException $e) {
            return $this->error($provider, 'invalid_signature', 401, $e->getMessage(), $e);
        } catch (InvalidPayloadException $e) {
            return $this->error($provider, 'invalid_payload', 400, $e->getMessage(), $e);
        } catch (InvalidProviderException $e) {
            return $this->error($provider, 'invalid_provider', 404, $e->getMessage(), $e);
        } catch (InvalidConfigException $e) {
            return $this->error($provider, 'invalid_config', 500, 'Konfigurasi webhook belum lengkap.', $e);
        } catch (GatewayException $e) {
            // Mis. API verifikasi PayPal tidak dapat dihubungi; 503 agar provider mengirim ulang.
            return $this->error($provider, 'gateway_error', 503, 'Verifikasi notifikasi sementara tidak tersedia.', $e);
        } catch (Throwable $e) {
            return $this->error($provider, 'internal_error', 500, 'Notifikasi gagal diproses.', $e);
        }
    }

    /**
     * Detail exception hanya masuk log server; yang dikembalikan hanya pesan aman.
     */
    private function error(string $provider, string $code, int $httpCode, string $message, Throwable $e): array
    {
        $context = [
            'error_code' => $code,
            'exception' => get_class($e),
            'detail' => $e->getMessage(),
        ];

        if (TransactionLogger::isEnabled()) {
            TransactionLogger::error($provider, 'Webhook ditolak', $context);
        } elseif ($httpCode >= 500) {
            error_log("[gdp-payment-gateway] Webhook {$provider} gagal ({$code}): " . get_class($e) . ': ' . $e->getMessage());
        }

        return [
            'status' => 'error',
            'error_code' => $code,
            'http_code' => $httpCode,
            'message' => $message,
        ];
    }
}
