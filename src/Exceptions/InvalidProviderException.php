<?php

namespace GusviraDigital\GdpPaymentGateway\Exceptions;

/**
 * Nama provider pembayaran tidak dikenal.
 */
class InvalidProviderException extends PaymentException
{
    protected string $userMessage = 'Metode pembayaran tidak tersedia.';
}
