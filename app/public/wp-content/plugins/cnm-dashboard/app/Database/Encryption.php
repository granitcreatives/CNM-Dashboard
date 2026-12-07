<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use RuntimeException;

/**
 * Authenticated encryption utility for sensitive student/compliance text values.
 *
 * Uses AES-256-GCM with versioned `gcm1:` prefix (`gcm1:` + base64(iv[12] . tag[16] . ciphertext))
 * and a raw 32-byte binary key derived via SHA-256 from `CNM_ENCRYPTION_KEY` or WordPress
 * `AUTH_KEY . SECURE_AUTH_KEY` (failing closed with RuntimeException if no key material exists).
 *
 * Maintains 100% backward-compatible decryption for legacy AES-256-CBC rows encrypted prior to GCM.
 */
class Encryption
{
    public const GCM_PREFIX = 'gcm1:';
    public const GCM_CIPHER = 'aes-256-gcm';
    public const GCM_IV_LEN = 12;
    public const GCM_TAG_LEN = 16;

    /**
     * Derive a raw 32-byte binary key from explicit key material.
     * Fails closed with RuntimeException if neither dedicated key nor WP auth keys are present.
     *
     * @throws RuntimeException
     */
    public static function deriveKey(string $cnmKey, string $authKey, string $secureAuthKey): string
    {
        $cnmKey = trim($cnmKey);
        if ($cnmKey !== '') {
            return hash('sha256', $cnmKey, true);
        }

        $authKey = trim($authKey);
        $secureAuthKey = trim($secureAuthKey);
        if ($authKey !== '' || $secureAuthKey !== '') {
            return hash('sha256', $authKey . $secureAuthKey, true);
        }

        throw new RuntimeException(
            'CNM encryption key material is not configured. Define CNM_ENCRYPTION_KEY or WordPress AUTH_KEY / SECURE_AUTH_KEY.'
        );
    }

    /**
     * Resolve raw 32-byte binary key from runtime configuration.
     * Never falls back to a hardcoded default key.
     *
     * @throws RuntimeException
     */
    protected static function getKey(): string
    {
        $cnmKey = '';
        if (defined('CNM_ENCRYPTION_KEY') && is_string(constant('CNM_ENCRYPTION_KEY'))) {
            $cnmKey = (string) constant('CNM_ENCRYPTION_KEY');
        } else {
            $envKey = getenv('CNM_ENCRYPTION_KEY');
            if (is_string($envKey) && $envKey !== '') {
                $cnmKey = $envKey;
            }
        }

        $authKey = (defined('AUTH_KEY') && is_string(AUTH_KEY)) ? AUTH_KEY : '';
        $secureAuthKey = (defined('SECURE_AUTH_KEY') && is_string(SECURE_AUTH_KEY)) ? SECURE_AUTH_KEY : '';

        return self::deriveKey($cnmKey, $authKey, $secureAuthKey);
    }

    /**
     * Resolve legacy CBC hex key (from pre-GCM implementation) solely for reading legacy rows.
     */
    protected static function getLegacyCbcKey(): ?string
    {
        if (defined('SECURE_AUTH_KEY') && is_string(SECURE_AUTH_KEY) && trim(SECURE_AUTH_KEY) !== '') {
            return hash('sha256', SECURE_AUTH_KEY);
        }
        return null;
    }

    /**
     * Encrypt a plaintext string using authenticated AES-256-GCM (`gcm1:` versioned envelope).
     *
     * @throws RuntimeException
     */
    public static function encrypt(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $key = self::getKey();
        $iv = random_bytes(self::GCM_IV_LEN);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $value,
            self::GCM_CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::GCM_TAG_LEN
        );

        if ($ciphertext === false || strlen($tag) !== self::GCM_TAG_LEN) {
            throw new RuntimeException('AES-256-GCM encryption failed.');
        }

        return self::GCM_PREFIX . base64_encode($iv . $tag . $ciphertext);
    }

    /**
     * Decrypt a `gcm1:` authenticated ciphertext or a legacy AES-256-CBC ciphertext.
     * Rejects tampered or corrupted `gcm1:` payloads by throwing RuntimeException (fail-closed).
     *
     * @throws RuntimeException
     */
    public static function decrypt(string $value): string
    {
        if ($value === '') {
            return '';
        }

        // 1. Versioned AES-256-GCM authenticated envelope
        if (str_starts_with($value, self::GCM_PREFIX)) {
            $encoded = substr($value, strlen(self::GCM_PREFIX));
            $raw = base64_decode($encoded, true);
            if ($raw === false || strlen($raw) < (self::GCM_IV_LEN + self::GCM_TAG_LEN)) {
                throw new RuntimeException('Invalid or malformed AES-256-GCM ciphertext.');
            }

            $iv = substr($raw, 0, self::GCM_IV_LEN);
            $tag = substr($raw, self::GCM_IV_LEN, self::GCM_TAG_LEN);
            $ciphertext = substr($raw, self::GCM_IV_LEN + self::GCM_TAG_LEN);

            $key = self::getKey();
            $decrypted = openssl_decrypt(
                $ciphertext,
                self::GCM_CIPHER,
                $key,
                OPENSSL_RAW_DATA,
                $iv,
                $tag,
                ''
            );

            if ($decrypted === false) {
                throw new RuntimeException('AES-256-GCM authentication failed: ciphertext or tag has been tampered with.');
            }

            return $decrypted;
        }

        // 2. Legacy AES-256-CBC backward compatibility for historical rows
        $data = base64_decode($value, true);
        if ($data === false) {
            return $value;
        }

        $cbcCipher = 'AES-256-CBC';
        $ivLen = openssl_cipher_iv_length($cbcCipher);
        if ($ivLen === false || strlen($data) <= $ivLen) {
            return $value;
        }

        $iv = substr($data, 0, $ivLen);
        $encrypted = substr($data, $ivLen);

        $legacyKey = self::getLegacyCbcKey();
        if ($legacyKey !== null) {
            $decrypted = openssl_decrypt($encrypted, $cbcCipher, $legacyKey, OPENSSL_RAW_DATA, $iv);
            if ($decrypted !== false) {
                return $decrypted;
            }
        }

        // Secondary fallback: legacy CBC encrypted with current binary key
        try {
            $currentKey = self::getKey();
            $decrypted = openssl_decrypt($encrypted, $cbcCipher, $currentKey, OPENSSL_RAW_DATA, $iv);
            if ($decrypted !== false) {
                return $decrypted;
            }
        } catch (RuntimeException $e) {
            // Propagate missing key errors only on explicit GCM or encrypt operations
        }

        return $value;
    }

    /**
     * Check whether a string appears to be encrypted (`gcm1:` or legacy CBC envelope).
     */
    public static function isEncrypted(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        if (str_starts_with($value, self::GCM_PREFIX)) {
            $raw = base64_decode(substr($value, strlen(self::GCM_PREFIX)), true);
            return $raw !== false && strlen($raw) >= (self::GCM_IV_LEN + self::GCM_TAG_LEN);
        }

        $data = base64_decode($value, true);
        if ($data === false) {
            return false;
        }

        $ivLen = openssl_cipher_iv_length('AES-256-CBC');
        return $ivLen !== false && strlen($data) > $ivLen;
    }
}
