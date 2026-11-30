<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Cryptographic product-code service:
 *  - 20-char CSPRNG codes (100-bit entropy) from unambiguous 32-symbol alphabet
 *  - Keyed HMAC-SHA-256 lookup digests
 *  - AES-256-GCM authenticated encryption with per-code IV & context AAD
 */
final class CryptoCodeService
{
    public const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    public const CODE_LENGTH = 20;

    private string $hmacKey;
    private string $encryptionKey;
    private int $keyVersion;

    public function __construct(string $hmacKey, string $encryptionKey, int $keyVersion = 1)
    {
        $this->hmacKey = self::normalizeSecretKey($hmacKey, 'CODE_HMAC_KEY', 'replace-with-64-char-hex-hmac-secret-key');
        $this->encryptionKey = self::normalizeSecretKey($encryptionKey, 'CODE_ENCRYPTION_KEY', 'replace-with-64-char-hex-aes-256-gcm-key');
        $this->keyVersion = max(1, $keyVersion);
    }

    public static function normalizeSecretKey(string $rawKey, string $envName, string $placeholder): string
    {
        $trimmed = trim($rawKey);
        if ($trimmed === '' || strcasecmp($trimmed, $placeholder) === 0 || strlen($trimmed) < 32) {
            throw new RuntimeException("Configuration error: {$envName} must be configured with a 256-bit secret.");
        }
        if (ctype_xdigit($trimmed) && strlen($trimmed) === 64) {
            $bin = hex2bin($trimmed);
            if ($bin !== false && strlen($bin) === 32) {
                return $bin;
            }
        }
        return hash('sha256', $trimmed, true);
    }

    public function keyVersion(): int
    {
        return $this->keyVersion;
    }

    public function generatePlaintextCode(): string
    {
        $alphabetLen = strlen(self::ALPHABET);
        $chars = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $chars .= self::ALPHABET[random_int(0, $alphabetLen - 1)];
        }
        return $chars;
    }

    public static function formatDisplayCode(string $canonicalCode): string
    {
        $clean = self::canonicalize($canonicalCode);
        return implode('-', str_split($clean, 4));
    }

    public static function canonicalize(string $input): string
    {
        $upper = strtoupper(trim($input));
        return preg_replace('/[^A-Z0-9]/', '', $upper) ?? '';
    }

    public function computeHmac(string $canonicalCode): string
    {
        return hash_hmac('sha256', self::canonicalize($canonicalCode), $this->hmacKey);
    }

    /**
     * @return array{ciphertext: string, iv: string, tag: string, key_version: int}
     */
    public function encryptCode(string $canonicalCode, int $batchId, int $productId, string $serialNumber): array
    {
        $clean = self::canonicalize($canonicalCode);
        $iv = random_bytes(12);
        $tag = '';
        $aad = "{$batchId}|{$productId}|{$serialNumber}";

        $ciphertext = openssl_encrypt(
            $clean,
            'aes-256-gcm',
            $this->encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad,
            16
        );

        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('Failed to encrypt product code.');
        }

        return [
            'ciphertext' => $ciphertext,
            'iv' => $iv,
            'tag' => $tag,
            'key_version' => $this->keyVersion,
        ];
    }

    public function decryptCode(
        string $ciphertext,
        string $iv,
        string $tag,
        int $batchId,
        int $productId,
        string $serialNumber
    ): string {
        $aad = "{$batchId}|{$productId}|{$serialNumber}";
        $plaintext = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $this->encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad
        );

        if ($plaintext === false) {
            throw new RuntimeException('Failed to decrypt product code (integrity check failed).');
        }

        return self::formatDisplayCode($plaintext);
    }
}
