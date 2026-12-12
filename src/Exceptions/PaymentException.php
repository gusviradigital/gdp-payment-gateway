<?php

namespace GusviraDigital\GdpPaymentGateway\Exceptions;

use Exception;

/**
 * Exception dasar library.
 *
 * getMessage()     : detail teknis untuk log developer.
 * getUserMessage() : pesan aman untuk pengguna akhir.
 */
class PaymentException extends Exception implements PaymentExceptionInterface
{
    protected string $userMessage = 'Terjadi kesalahan pada proses pembayaran.';

    public function getUserMessage(): string
    {
        return $this->userMessage;
    }
}
