<?php

namespace GusviraDigital\GdpPaymentGateway\Support;

use GusviraDigital\GdpPaymentGateway\Controllers\DuitkuController;
use GusviraDigital\GdpPaymentGateway\Controllers\ManualController;
use GusviraDigital\GdpPaymentGateway\Controllers\MidtransController;
use GusviraDigital\GdpPaymentGateway\Controllers\PaymentController;
use GusviraDigital\GdpPaymentGateway\Controllers\PaypalController;
use GusviraDigital\GdpPaymentGateway\Controllers\TripayController;
use GusviraDigital\GdpPaymentGateway\Controllers\XenditController;
use GusviraDigital\GdpPaymentGateway\Exceptions\InvalidProviderException;

/**
 * Satu-satunya daftar provider yang didukung library.
 * Tambahkan provider baru di sini (dan di PaymentFactory untuk gateway-nya).
 */
final class Providers
{
    public const MIDTRANS = 'midtrans';
    public const XENDIT = 'xendit';
    public const TRIPAY = 'tripay';
    public const DUITKU = 'duitku';
    public const PAYPAL = 'paypal';
    public const MANUAL = 'manual';

    /** @var array<string, class-string<PaymentController>> */
    public const CONTROLLERS = [
        self::MIDTRANS => MidtransController::class,
        self::XENDIT => XenditController::class,
        self::TRIPAY => TripayController::class,
        self::DUITKU => DuitkuController::class,
        self::PAYPAL => PaypalController::class,
        self::MANUAL => ManualController::class,
    ];

    private function __construct()
    {
    }

    /**
     * @return string[]
     */
    public static function names(): array
    {
        return array_keys(self::CONTROLLERS);
    }

    public static function isSupported(string $provider): bool
    {
        return isset(self::CONTROLLERS[strtolower(trim($provider))]);
    }

    /**
     * Buat controller untuk provider tertentu.
     *
     *     $controller = Providers::controller('midtrans', $config);
     *
     * @throws InvalidProviderException
     */
    public static function controller(string $provider, array $config): PaymentController
    {
        $provider = strtolower(trim($provider));
        if (!isset(self::CONTROLLERS[$provider])) {
            throw new InvalidProviderException("Provider pembayaran tidak dikenal: {$provider}");
        }

        $class = self::CONTROLLERS[$provider];

        return new $class($config);
    }
}
