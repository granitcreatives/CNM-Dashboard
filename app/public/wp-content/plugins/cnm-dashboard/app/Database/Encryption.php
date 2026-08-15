<?php
namespace CNM\Dashboard\Database;

/**
 * Utility class for encryption and decryption of sensitive text values.
 */
class Encryption {
    /**
     * Get the encryption key based on WordPress secure auth salt/key.
     *
     * @return string
     */
    protected static function getKey(): string {
        if (defined('SECURE_AUTH_KEY') && !empty(SECURE_AUTH_KEY)) {
            return hash('sha256', SECURE_AUTH_KEY);
        }
        return hash('sha256', 'cnm-fallback-default-salt-key-9812');
    }

    /**
     * Encrypt a plain text string.
     *
     * @param string $value
     * @return string
     */
    public static function encrypt(string $value): string {
        if (empty($value)) {
            return '';
        }
        $key = self::getKey();
        $cipher = 'AES-256-CBC';
        $ivLen = openssl_cipher_iv_length($cipher);
        $iv = openssl_random_pseudo_bytes($ivLen);
        $encrypted = openssl_encrypt($value, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . $encrypted);
    }

    /**
     * Decrypt a base64-encoded encrypted string.
     *
     * @param string $value
     * @return string
     */
    public static function decrypt(string $value): string {
        if (empty($value)) {
            return '';
        }
        $data = base64_decode($value, true);
        if ($data === false) {
            return $value;
        }
        $cipher = 'AES-256-CBC';
        $ivLen = openssl_cipher_iv_length($cipher);
        if (strlen($data) <= $ivLen) {
            return $value;
        }
        $iv = substr($data, 0, $ivLen);
        $encrypted = substr($data, $ivLen);
        $key = self::getKey();
        $decrypted = openssl_decrypt($encrypted, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        return $decrypted !== false ? $decrypted : $value;
    }

    /**
     * Check if a string value is base64-encoded encrypted text.
     *
     * @param string $value
     * @return bool
     */
    public static function isEncrypted(string $value): bool {
        if (empty($value)) {
            return false;
        }
        $data = base64_decode($value, true);
        if ($data === false) {
            return false;
        }
        $cipher = 'AES-256-CBC';
        $ivLen = openssl_cipher_iv_length($cipher);
        return strlen($data) > $ivLen;
    }
}
