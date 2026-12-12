<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Fakes;

use GusviraDigital\GdpPaymentGateway\Controllers\PaypalController;
use GusviraDigital\GdpPaymentGateway\Utilities\PaypalWebhookVerifier;

class TestablePaypalController extends PaypalController
{
    protected function createWebhookVerifier(): PaypalWebhookVerifier
    {
        return new FakePaypalWebhookVerifier(
            (string) ($this->config['client_id'] ?? ''),
            (string) ($this->config['client_secret'] ?? ''),
            (string) ($this->config['webhook_id'] ?? ''),
            true
        );
    }
}
