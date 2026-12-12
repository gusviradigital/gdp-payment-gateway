<?php

namespace GusviraDigital\GdpPaymentGateway\Events;

use GusviraDigital\GdpPaymentGateway\Support\PaymentStatus;

/**
 * Pembayaran menunggu (belum dibayar, menunggu capture, atau review fraud).
 */
class PaymentPending extends PaymentEvent
{
    public function status(): string
    {
        return PaymentStatus::PENDING;
    }
}
