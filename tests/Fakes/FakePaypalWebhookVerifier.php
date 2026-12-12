<?php

namespace GusviraDigital\GdpPaymentGateway\Tests\Fakes;

use GusviraDigital\GdpPaymentGateway\Utilities\PaypalWebhookVerifier;

/**
 * Menggantikan request HTTP ke PayPal dengan respons yang dikendalikan tes.
 */
class FakePaypalWebhookVerifier extends PaypalWebhookVerifier
{
    /** @var string Nilai verification_status yang dikembalikan "PayPal". */
    public static string $verificationStatus = 'SUCCESS';

    /** @var int HTTP status untuk endpoint verifikasi. */
    public static int $verifyHttpStatus = 200;

    /** @var array<string, array{body: string, auth: ?string, headers: array}> */
    public static array $requests = [];

    public static function reset(): void
    {
        self::$verificationStatus = 'SUCCESS';
        self::$verifyHttpStatus = 200;
        self::$requests = [];
    }

    protected function request(string $path, string $body, array $headers, ?string $basicAuth = null): array
    {
        self::$requests[$path] = ['body' => $body, 'auth' => $basicAuth, 'headers' => $headers];

        if ($path === '/v1/oauth2/token') {
            return [200, '{"access_token":"FAKE-TOKEN","expires_in":3600}'];
        }

        return [self::$verifyHttpStatus, (string) json_encode(['verification_status' => self::$verificationStatus])];
    }
}
