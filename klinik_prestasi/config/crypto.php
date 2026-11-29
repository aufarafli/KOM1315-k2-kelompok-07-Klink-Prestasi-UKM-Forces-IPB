<?php
require_once __DIR__ . '/env.php';

/**
 * Retrieve the 32-byte AES-256-GCM key from APP_ENCRYPTION_KEY.
 */
function getEncryptionKey(): string {
    $raw = getenv('APP_ENCRYPTION_KEY') ?: ($_ENV['APP_ENCRYPTION_KEY'] ?? '');
    if ($raw === '') {
        throw new RuntimeException('APP_ENCRYPTION_KEY belum dikonfigurasi pada environment/.env.');
    }

    $decoded = base64_decode($raw, true);
    if ($decoded !== false && strlen($decoded) === 32) {
        return $decoded;
    }

    if (ctype_xdigit($raw) && strlen($raw) === 64) {
        return hex2bin($raw);
    }

    return hash('sha256', $raw, true);
}

/**
 * Encrypt sensitive data using AES-256-GCM (authenticated encryption).
 * Format: ENC:v1:<base64(iv_12B . tag_16B . ciphertext)>
 */
function encryptData(?string $plaintext): ?string {
    if ($plaintext === null || $plaintext === '') {
        return $plaintext;
    }

    if (str_starts_with($plaintext, 'ENC:v1:')) {
        return $plaintext;
    }

    $key = getEncryptionKey();
    $iv  = random_bytes(12);
    $tag = '';

    $ciphertext = openssl_encrypt(
        $plaintext,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',
        16
    );

    if ($ciphertext === false) {
        throw new RuntimeException('Gagal mengenkripsi data.');
    }

    return 'ENC:v1:' . base64_encode($iv . $tag . $ciphertext);
}

/**
 * Decrypt AES-256-GCM data; returns plaintext as-is if not prefixed with ENC:v1:.
 */
function decryptData(?string $stored): ?string {
    if ($stored === null || $stored === '') {
        return $stored;
    }

    if (!str_starts_with($stored, 'ENC:v1:')) {
        return $stored;
    }

    $payload = base64_decode(substr($stored, 7), true);
    if ($payload === false || strlen($payload) < 28) {
        return '[Data terenkripsi tidak valid]';
    }

    $iv         = substr($payload, 0, 12);
    $tag        = substr($payload, 12, 16);
    $ciphertext = substr($payload, 28);
    $key        = getEncryptionKey();

    $plaintext = openssl_decrypt(
        $ciphertext,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    return $plaintext === false ? '[Gagal dekripsi data]' : $plaintext;
}
