<?php

namespace GusviraDigital\GdpPaymentGateway\Libraries;

use GusviraDigital\GdpPaymentGateway\Contracts\PaymentGatewayInterface;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidProviderException;
use GusviraDigital\GdpPaymentGateway\Gateways\MidtransGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\XenditGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\TripayGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\DuitkuGateway;
use GusviraDigital\GdpPaymentGateway\Gateways\PaypalGateway;
use GusviraDigital\GdpPaymentGateway\Utilities\PaymentUtils;
use GusviraDigital\GdpPaymentGateway\Support\Providers;

class PaymentFactory
{
    /**
     * @throws InvalidProviderException
     */
    public static function create(string $provider, array $config): PaymentGatewayInterface
    {
        $provider = strtolower($provider);

        switch ($provider) {
            case Providers::MIDTRANS:
                return new MidtransGateway(
                    $config['server_key'] ?? null,
                    $config['client_key'] ?? null,
                    'snap',
                    PaymentUtils::toBool($config['is_production'] ?? null),
                    $config['return_url'] ?? null
                );

            case Providers::XENDIT:
                return new XenditGateway(
                    $config['api_key'] ?? null,
                    $config['return_url'] ?? null,
                    $config['mode'] ?? 'invoice',
                    [
                        'site_url' => $config['site_url'] ?? '',
                        'item_category' => $config['item_category'] ?? 'General',
                        'item_type' => $config['item_type'] ?? 'DIGITAL',
                    ]
                );

            case Providers::TRIPAY:
                return new TripayGateway(
                    $config['api_key'] ?? null,
                    $config['private_key'] ?? null,
                    $config['merchant_code'] ?? null,
                    PaymentUtils::toBool($config['is_production'] ?? null),
                    $config['return_url'] ?? null,
                    $config['callback_url'] ?? null
                );

            case Providers::DUITKU:
                return new DuitkuGateway(
                    $config['merchant_code'] ?? null,
                    $config['api_key'] ?? null,
                    PaymentUtils::toBool($config['sandbox_mode'] ?? null),
                    $config['return_url'] ?? null,
                    $config['callback_url'] ?? null,
                    $config['mode'] ?? 'v2'
                );

            case Providers::PAYPAL:
                return new PaypalGateway(
                    $config['client_id'] ?? null,
                    $config['client_secret'] ?? null,
                    PaymentUtils::toBool($config['sandbox_mode'] ?? null),
                    $config['return_url'] ?? null,
                    $config['cancel_url'] ?? null,
                    $config['app_name'] ?? null,
                    isset($config['exchange_rate']) && $config['exchange_rate'] !== '' ? (float) $config['exchange_rate'] : null
                );

            default:
                throw new InvalidProviderException("Provider pembayaran tidak valid: {$provider}");
        }
    }
}
