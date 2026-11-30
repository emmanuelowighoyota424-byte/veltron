<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Security/TotpService.php';
require_once __DIR__ . '/../app/Security/SecretVault.php';

use Veltron\Security\TotpService;
use Veltron\Security\SecretVault;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAILED: ' . $message);
    }
}

// RFC 6238 SHA-1 test vector at t=59, truncated to six digits.
$totp = new TotpService();
$knownSecret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
check($totp->matchedCounter($knownSecret, '287082', 59, 0) === 1, 'known RFC TOTP vector');
check($totp->matchedCounter($knownSecret, '287082', 59, 0, 1) === null, 'replay counter rejected');
check($totp->matchedCounter($knownSecret, '12AB82', 59, 0) === null, 'non-numeric code rejected');

$secret = $totp->generateSecret();
check(strlen($secret) === 32, '20-byte generated secret is Base32 encoded');
check(str_starts_with($totp->provisioningUri($secret, 'user@example.test'), 'otpauth://totp/'), 'authenticator URI');

$vault = new SecretVault(str_repeat('k', 48));
$encrypted = $vault->encrypt($secret);
check($encrypted !== $secret, 'secret encrypted at rest');
check($vault->decrypt($encrypted) === $secret, 'secret round-trip');
$tampered = substr($encrypted, 0, -2) . 'AA';
$rejected = false;
try { $vault->decrypt($tampered); } catch (RuntimeException) { $rejected = true; }
check($rejected, 'tampered ciphertext rejected');

echo "TotpServiceTest: OK\n";
