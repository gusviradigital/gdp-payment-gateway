<?php

namespace GusviraDigital\GdpPaymentGateway\Exceptions;

/**
 * Penanda untuk semua exception yang dilempar oleh library ini.
 *
 * Tangkap interface ini untuk menangani semua error library sekaligus:
 *
 *     try { ... } catch (PaymentExceptionInterface $e) { ... }
 */
interface PaymentExceptionInterface extends \Throwable
{
    /**
     * Pesan yang aman ditampilkan ke pengguna akhir (tanpa detail internal).
     */
    public function getUserMessage(): string;
}
