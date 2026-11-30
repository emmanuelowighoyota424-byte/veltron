<?php
declare(strict_types=1);

namespace Veltron\Security;

/**
 * Encrypts small application secrets at rest using AES-256-GCM.
 * The master key must be a high-entropy APP_KEY stored outside the repo.
 * Do not reuse this class for password hashing; passwords must use password_hash().
 */
final class SecretVault
{
    private string $key;
    private const AAD = 'veltron:secret:v1';

    public function __construct(string $masterKey)
    {
        if (strlen($masterKey) < 32) {
            throw new \InvalidArgumentException('APP_KEY must contain at least 32 bytes of high-entropy secret material.');
        }
        $this->key = hash_hkdf('sha256', $masterKey, 32, 'veltron-secret-encryption-v1', 'veltron-root-key');
    }

    public function encrypt(string $plaintext): string
    {
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            'aes-256-gcm',
            $this->key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            self::AAD,
            16
        );
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new \RuntimeException('Unable to encrypt application secret.');
        }
        return 'v1.' . base64_encode($nonce . $tag . $ciphertext);
    }

    public function decrypt(string $stored): string
    {
        if (!str_starts_with($stored, 'v1.')) {
            throw new \RuntimeException('Unsupported encrypted-secret format.');
        }
        $payload = base64_decode(substr($stored, 3), true);
        if ($payload === false || strlen($payload) < 28) {
            throw new \RuntimeException('Encrypted secret is malformed.');
        }
        $nonce = substr($payload, 0, 12);
        $tag = substr($payload, 12, 16);
        $ciphertext = substr($payload, 28);
        $plaintext = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $this->key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            self::AAD
        );
        if ($plaintext === false) {
            throw new \RuntimeException('Encrypted secret could not be authenticated or decrypted.');
        }
        return $plaintext;
    }
}
