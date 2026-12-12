<?php

namespace GusviraDigital\GdpPaymentGateway\Exceptions;

use InvalidArgumentException;

/**
 * Parameter transaksi tidak valid (order_id, amount, data pelanggan, token, dll).
 *
 * Turunan InvalidArgumentException, sehingga kode lama yang menangkap
 * \InvalidArgumentException tetap berfungsi. Pesannya aman ditampilkan.
 */
class InvalidParameterException extends InvalidArgumentException implements PaymentExceptionInterface
{
    public function getUserMessage(): string
    {
        return $this->getMessage();
    }
}
