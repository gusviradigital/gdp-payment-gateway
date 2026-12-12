<?php

require dirname(__DIR__) . '/vendor/autoload.php';

// Pesan error_log() dari library (mis. webhook ditolak) tidak perlu memenuhi output tes.
ini_set('error_log', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gdp-payment-gateway-tests.log');

// Deprecation dari SDK pihak ketiga (mis. Xendit di PHP 8.4) ditampilkan ke stderr,
// bukan ke output tes, agar tidak dianggap "risky".
ini_set('display_errors', 'stderr');
