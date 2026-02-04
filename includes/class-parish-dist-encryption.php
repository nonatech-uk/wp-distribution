<?php
/**
 * Parish Distribution Encryption Utility
 *
 * Provides secure encryption/decryption for sensitive data like API credentials.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Parish_Dist_Encryption {

    private static $cipher = 'aes-256-cbc';

    /**
     * Get encryption key
     *
     * Uses WordPress AUTH_KEY for encryption. Falls back to SECURE_AUTH_KEY if not available.
     */
    private static function get_key() {
        if (defined('AUTH_KEY') && AUTH_KEY) {
            return hash('sha256', AUTH_KEY, true);
        }
        if (defined('SECURE_AUTH_KEY') && SECURE_AUTH_KEY) {
            return hash('sha256', SECURE_AUTH_KEY, true);
        }
        // Fallback - not ideal but better than plaintext
        return hash('sha256', ABSPATH . DB_NAME, true);
    }

    /**
     * Encrypt a string
     *
     * @param string $plaintext The text to encrypt
     * @return string Base64-encoded encrypted string
     */
    public static function encrypt($plaintext) {
        if (empty($plaintext)) {
            return '';
        }

        $key = self::get_key();
        $iv_length = openssl_cipher_iv_length(self::$cipher);
        $iv = openssl_random_pseudo_bytes($iv_length);

        $encrypted = openssl_encrypt($plaintext, self::$cipher, $key, OPENSSL_RAW_DATA, $iv);

        if ($encrypted === false) {
            return '';
        }

        // Prepend IV to encrypted data
        return base64_encode($iv . $encrypted);
    }

    /**
     * Decrypt a string
     *
     * @param string $ciphertext Base64-encoded encrypted string
     * @return string Decrypted plaintext
     */
    public static function decrypt($ciphertext) {
        if (empty($ciphertext)) {
            return '';
        }

        $key = self::get_key();
        $data = base64_decode($ciphertext);

        if ($data === false) {
            return '';
        }

        $iv_length = openssl_cipher_iv_length(self::$cipher);
        $iv = substr($data, 0, $iv_length);
        $encrypted = substr($data, $iv_length);

        $decrypted = openssl_decrypt($encrypted, self::$cipher, $key, OPENSSL_RAW_DATA, $iv);

        return $decrypted !== false ? $decrypted : '';
    }

    /**
     * Check if a value is encrypted
     *
     * @param string $value The value to check
     * @return bool Whether the value appears to be encrypted
     */
    public static function is_encrypted($value) {
        if (empty($value)) {
            return false;
        }

        $decoded = base64_decode($value, true);
        if ($decoded === false) {
            return false;
        }

        $iv_length = openssl_cipher_iv_length(self::$cipher);
        return strlen($decoded) > $iv_length;
    }
}
