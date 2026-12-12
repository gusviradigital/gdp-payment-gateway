<?php

namespace GusviraDigital\GdpPaymentGateway\Events;

use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;

/**
 * Pembayaran diterima (lunas).
 */
class PaymentSuccess extends PaymentEvent
{
    public function status(): string
    {
        return PaymentStatus::SUCCESS;
    }
}
