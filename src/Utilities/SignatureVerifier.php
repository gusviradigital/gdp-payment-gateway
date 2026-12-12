<?php

namespace GusviraDigital\GdpPaymentGateway\Utilities;

use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidConfigException;

/**
 * Verifikasi tanda tangan webhook.
 *
 * Aturan yang berlaku untuk semua provider:
 * - Kunci rahasia kosong = konfigurasi salah → InvalidConfigException (fail-closed).
 *   Tanpa ini, signature bisa dihitung siapa saja karena satu-satunya rahasia kosong.
 * - Signature kosong = tidak valid.
 * - Perbandingan selalu memakai hash_equals() (constant-time).
 */
class SignatureVerifier
{
    /**
     * Midtrans: sha512(order_id + status_code + gross_amount + server_key)
     *
     * @throws InvalidConfigException
     */
    public static function verifyMidtrans(string $orderId, string $statusCode, string $grossAmount, string $serverKey, string $signatureToVerify): bool
    {
        self::assertSecret($serverKey, 'Midtrans server_key');

        if ($signatureToVerify === '') {
            return false;
        }

        $expectedSignature = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);

        return hash_equals($expectedSignature, $signatureToVerify);
    }

    /**
     * Tripay: HMAC-SHA256 dari raw body JSON dengan private key.
     * $jsonPayload WAJIB berupa raw body persis seperti yang diterima.
     *
     * @throws InvalidConfigException
     */
    public static function verifyTripay(string $jsonPayload, string $privateKey, string $signatureToVerify): bool
    {
        self::assertSecret($privateKey, 'Tripay private_key');

        if ($signatureToVerify === '' || $jsonPayload === '') {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $jsonPayload, $privateKey);

        return hash_equals($expectedSignature, $signatureToVerify);
    }

    /**
     * Duitku: md5(merchantCode + amount + merchantOrderId + apiKey)
     *
     * @throws InvalidConfigException
     */
    public static function verifyDuitku(string $merchantCode, string $amount, string $merchantOrderId, string $apiKey, string $signatureToVerify): bool
    {
        self::assertSecret($apiKey, 'Duitku api_key');
        self::assertSecret($merchantCode, 'Duitku merchant_code');

        if ($signatureToVerify === '') {
            return false;
        }

        $expectedSignature = md5($merchantCode . $amount . $merchantOrderId . $apiKey);

        return hash_equals($expectedSignature, strtolower($signatureToVerify));
    }

    /**
     * Xendit: header X-Callback-Token harus sama dengan Callback Verification Token di dashboard.
     *
     * @throws InvalidConfigException
     */
    public static function verifyXendit(string $callbackToken, string $xenditToken): bool
    {
        self::assertSecret($xenditToken, 'Xendit callback_token');

        if ($callbackToken === '') {
            return false;
        }

        return hash_equals($xenditToken, $callbackToken);
    }

    /**
     * @throws InvalidConfigException
     */
    private static function assertSecret(string $secret, string $label): void
    {
        if (trim($secret) === '') {
            throw new InvalidConfigException("{$label} belum dikonfigurasi; notifikasi tidak dapat diverifikasi.");
        }
    }
}
