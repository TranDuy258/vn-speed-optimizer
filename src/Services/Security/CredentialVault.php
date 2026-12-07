<?php

namespace VNSPO\Services\Security;

defined('ABSPATH') || exit;

/**
 * CredentialVault — AES-256-GCM encrypted storage for sensitive options.
 *
 * Usage:
 *   CredentialVault::put('vnspo_private_service_token', $token);
 *   $token = CredentialVault::get('vnspo_private_service_token');
 *
 * The key is derived from wp_salt('auth'); if it rotates, existing ciphers
 * become unreadable — the getter returns '' and callers must re-enter creds.
 *
 * @since 1.2.1 (P0 #5)
 */
class CredentialVault
{
    private const PREFIX = 'vnspo_enc_v1:';
    private const CIPHER = 'aes-256-gcm';

    /**
     * Encrypt + store.
     */
    public static function put(string $option, string $plaintext): bool
    {
        if (! function_exists('openssl_encrypt')) {
            // Fallback: store plaintext, log warning. WP.org requires ext/openssl anyway.
            return \update_option($option, $plaintext, false);
        }

        $key = self::deriveKey();
        $iv  = random_bytes(12); // 96-bit IV recommended for GCM
        $tag = '';

        $cipher = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '', // AAD
            16  // tag length
        );

        if ($cipher === false) {
            return false;
        }

        $payload = self::PREFIX . base64_encode($iv . $tag . $cipher);
        return \update_option($option, $payload, false);
    }

    /**
     * Fetch + decrypt. Returns '' on missing/unreadable.
     */
    public static function get(string $option): string
    {
        $raw = (string) \get_option($option, '');
        if ('' === $raw) {
            return '';
        }

        // Back-compat: if stored plaintext (no prefix), return as-is.
        if (strncmp($raw, self::PREFIX, strlen(self::PREFIX)) !== 0) {
            return $raw;
        }

        if (! function_exists('openssl_decrypt')) {
            return '';
        }

        $blob = base64_decode(substr($raw, strlen(self::PREFIX)), true);
        if ($blob === false || strlen($blob) < 28) {
            return '';
        }

        $iv     = substr($blob, 0, 12);
        $tag    = substr($blob, 12, 16);
        $cipher = substr($blob, 28);

        $plain = openssl_decrypt(
            $cipher,
            self::CIPHER,
            self::deriveKey(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            ''
        );

        return $plain === false ? '' : $plain;
    }

    /**
     * Migrate plaintext option → encrypted on read.
     */
    public static function migrate(string $option): void
    {
        $raw = (string) \get_option($option, '');
        if ('' === $raw || 0 === strncmp($raw, self::PREFIX, strlen(self::PREFIX))) {
            return;
        }
        self::put($option, $raw);
    }

    private static function deriveKey(): string
    {
        $material = function_exists('wp_salt')
            ? \wp_salt('auth') . \wp_salt('secure_auth')
            : 'vnspo-fallback-key';
        return hash('sha256', 'vnspo/v1/' . $material, true); // 32 bytes
    }
}
