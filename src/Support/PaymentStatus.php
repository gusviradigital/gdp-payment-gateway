<?php

namespace GusviraDigital\GdpPaymentGateway\Support;

/**
 * Status transaksi baku yang dikembalikan oleh semua handler callback.
 *
 * Semua provider dipetakan ke salah satu nilai ini sehingga aplikasi cukup
 * menangani satu set status, apa pun gateway-nya.
 */
final class PaymentStatus
{
    /** Pembayaran sudah diterima (lunas). */
    public const SUCCESS = 'success';

    /** Menunggu pembayaran / menunggu capture / sedang direview fraud. */
    public const PENDING = 'pending';

    /** Ditolak, dibatalkan, atau gagal. */
    public const FAILED = 'failed';

    /** Batas waktu pembayaran habis. */
    public const EXPIRED = 'expired';

    /** Dana dikembalikan (refund / reversal / chargeback). */
    public const REFUNDED = 'refunded';

    /** Event tidak dikenali; jangan ubah status pesanan. */
    public const UNKNOWN = 'unknown';

    public const ALL = [
        self::SUCCESS,
        self::PENDING,
        self::FAILED,
        self::EXPIRED,
        self::REFUNDED,
        self::UNKNOWN,
    ];

    private function __construct()
    {
    }
}
