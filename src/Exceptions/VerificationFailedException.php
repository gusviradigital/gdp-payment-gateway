<?php

namespace GusviraDigital\GdpPaymentGateway\Exceptions;

/**
 * Signature/token notifikasi webhook tidak valid.
 */
class VerificationFailedException extends PaymentException
{
    protected string $userMessage = 'Notifikasi pembayaran tidak valid.';
}
