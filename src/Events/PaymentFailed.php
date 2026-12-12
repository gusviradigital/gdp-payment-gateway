<?php

namespace GusviraDigital\GdpPaymentGateway\Events;

use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;

/**
 * Pembayaran ditolak, dibatalkan, atau gagal.
 */
class PaymentFailed extends PaymentEvent
{
    public function status(): string
    {
        return PaymentStatus::FAILED;
    }
}
