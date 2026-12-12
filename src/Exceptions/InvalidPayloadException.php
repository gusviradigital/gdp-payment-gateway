<?php

namespace GusviraDigital\GdpPaymentGateway\Exceptions;

/**
 * Payload webhook kosong, rusak, atau tidak memiliki field wajib.
 */
class InvalidPayloadException extends PaymentException
{
    protected string $userMessage = 'Notifikasi pembayaran tidak valid.';
}
