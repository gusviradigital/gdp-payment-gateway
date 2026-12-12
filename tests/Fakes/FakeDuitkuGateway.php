<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Fakes;

use GusviraDigital\GdpPaymentGateway\Gateways\DuitkuGateway;

/**
 * DuitkuGateway tanpa jaringan: merekam request dan mengembalikan respons yang ditentukan tes.
 */
class FakeDuitkuGateway extends DuitkuGateway
{
    /** @var array<int, array{url: string, body: array, headers: string[]}> */
    public array $requests = [];

    /** @var array{0: int, 1: string} */
    public array $response = [200, '{"merchantCode":"D123","reference":"DK-REF","paymentUrl":"https://pay.test/DK-REF","vaNumber":"7007","statusCode":"00","statusMessage":"SUCCESS"}'];

    protected function sendRequest(string $url, string $body, array $headers): array
    {
        $this->requests[] = ['url' => $url, 'body' => (array) json_decode($body, true), 'headers' => $headers];

        return $this->response;
    }
}
