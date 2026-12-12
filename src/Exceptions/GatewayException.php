<?php

namespace GusviraDigital\GdpPaymentGateway\Exceptions;

/**
 * Permintaan ke payment gateway gagal (error API, koneksi, atau respons tidak valid).
 *
 * getMessage() dapat memuat detail dari gateway; jangan tampilkan ke pengguna,
 * gunakan getUserMessage(). Exception asli tersedia lewat getPrevious().
 */
class GatewayException extends PaymentException
{
    protected string $userMessage = 'Pembayaran gagal diproses oleh penyedia pembayaran. Silakan coba lagi atau pilih metode lain.';
}
