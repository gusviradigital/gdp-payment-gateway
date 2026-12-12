<?php

namespace GusviraDigital\GdpPaymentGateway\Events;

use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;

/**
 * Dana dikembalikan (refund/reversal).
 */
class PaymentRefunded extends PaymentEvent
{
    public function status(): string
    {
        return PaymentStatus::REFUNDED;
    }
}
