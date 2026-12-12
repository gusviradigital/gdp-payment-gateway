<?php

namespace GusviraDigital\GdpPaymentGateway\Exceptions;

/**
 * Konfigurasi provider (kunci API, webhook_id, dll) tidak lengkap atau tidak valid.
 */
class InvalidConfigException extends PaymentException
{
    protected string $userMessage = 'Konfigurasi pembayaran belum lengkap. Silakan hubungi admin.';
}
