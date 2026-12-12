<?php

namespace GusviraDigital\GdpPaymentGateway\Events;

use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;

/**
 * Batas waktu pembayaran habis.
 */
class PaymentExpired extends PaymentEvent
{
    public function status(): string
    {
        return PaymentStatus::EXPIRED;
    }
}
