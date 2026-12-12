<?php

namespace GusviraDigital\GdpPaymentGateway\Support;

/**
 * Cache sederhana (memori + file) untuk data non-rahasia, mis. kurs mata uang.
 *
 * Default menyimpan file di direktori temp sistem (di luar webroot dan di luar vendor/).
 * Ganti dengan ConfigCache::setPath() bila perlu. JANGAN simpan kunci rahasia di sini.
 */
class ConfigCache
{
    private static array $cache = [];
    private static ?string $cachePath = null;

    public static function setPath(?string $path): void
    {
        self::$cachePath = ($path === null || trim($path) === '')
            ? null
            : rtrim($path, '/\\') . DIRECTORY_SEPARATOR;
    }

    /**
     * @param mixed $value Nilai yang dapat di-encode ke JSON
     */
    public static function set(string $key, $value, int $ttl = 3600): void
    {
        $entry = [
            'value' => $value,
            'expires' => time() + $ttl,
        ];
        self::$cache[$key] = $entry;

        $dir = self::directory();
        if ($dir === null) {
            return;
        }

        // Tulis ke file sementara lalu rename agar pembaca tidak pernah melihat file setengah jadi.
        $file = self::filePath($dir, $key);
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($entry), LOCK_EX) !== false) {
            @chmod($tmp, 0640);
            if (!@rename($tmp, $file)) {
                @unlink($tmp);
            }
        }
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        if (isset(self::$cache[$key])) {
            if (time() <= self::$cache[$key]['expires']) {
                return self::$cache[$key]['value'];
            }
            unset(self::$cache[$key]);
        }

        $dir = self::directory();
        if ($dir === null) {
            return $default;
        }

        $file = self::filePath($dir, $key);
        if (is_file($file)) {
            $data = json_decode((string) @file_get_contents($file), true);
            if (is_array($data) && isset($data['expires']) && array_key_exists('value', $data) && time() <= $data['expires']) {
                self::$cache[$key] = $data;

                return $data['value'];
            }
            @unlink($file);
        }

        return $default;
    }

    public static function delete(string $key): void
    {
        unset(self::$cache[$key]);

        $dir = self::directory();
        if ($dir !== null) {
            $file = self::filePath($dir, $key);
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Direktori cache, dibuat bila belum ada. null = hanya cache memori.
     */
    private static function directory(): ?string
    {
        $dir = self::$cachePath ?? rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'gdp-payment-gateway' . DIRECTORY_SEPARATOR;

        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return null;
        }

        return is_writable($dir) ? $dir : null;
    }

    private static function filePath(string $dir, string $key): string
    {
        return $dir . hash('sha256', $key) . '.cache';
    }
}
