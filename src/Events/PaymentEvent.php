<?php

namespace GusviraDigital\GdpPaymentGateway\Events;

use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;

/**
 * Event perubahan status pembayaran, dibuat dari hasil callback yang sudah terverifikasi.
 *
 * Library tidak memiliki event dispatcher sendiri; teruskan event ini ke dispatcher
 * framework Anda (Laravel Event, Symfony EventDispatcher, dll) melalui listener
 * CallbackController.
 */
abstract class PaymentEvent
{
    public string $orderId;
    public ?string $transactionId;
    public string $provider;
    public array $rawResponse;
    public ?float $amount;
    public string $currency;

    public function __construct(string $orderId, ?string $transactionId, string $provider, array $rawResponse = [], ?float $amount = null, string $currency = 'IDR')
    {
        $this->orderId = $orderId;
        $this->transactionId = $transactionId;
        $this->provider = $provider;
        $this->rawResponse = $rawResponse;
        $this->amount = $amount;
        $this->currency = $currency;
    }

    /**
     * Status baku (konstanta PaymentStatus) yang diwakili event ini.
     */
    abstract public function status(): string;

    /**
     * Buat event dari hasil CallbackController/handleCallback.
     * Mengembalikan null untuk hasil error/ignored atau status unknown.
     */
    public static function fromCallbackResult(array $result): ?self
    {
        if (($result['status'] ?? '') !== 'success') {
            return null;
        }

        $map = [
            PaymentStatus::SUCCESS => PaymentSuccess::class,
            PaymentStatus::PENDING => PaymentPending::class,
            PaymentStatus::FAILED => PaymentFailed::class,
            PaymentStatus::EXPIRED => PaymentExpired::class,
            PaymentStatus::REFUNDED => PaymentRefunded::class,
        ];

        $class = $map[$result['transaction_status'] ?? ''] ?? null;
        if ($class === null) {
            return null;
        }

        return new $class(
            (string) ($result['order_id'] ?? ''),
            isset($result['reference']) ? (string) $result['reference'] : null,
            (string) ($result['provider'] ?? ''),
            (array) ($result['raw_response'] ?? []),
            isset($result['amount']) ? (float) $result['amount'] : null,
            (string) ($result['currency'] ?? 'IDR')
        );
    }
}
