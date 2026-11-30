<?php
declare(strict_types=1);

namespace Veltron\Security;

/**
 * RFC 6238 TOTP helper (HMAC-SHA1, six digits, 30-second period).
 *
 * Persist the returned matched counter atomically in
 * user_two_factor_methods.last_accepted_counter. The SQL update must be
 * conditional on the stored counter being NULL or lower than the new value
 * to prevent replay and concurrent double acceptance.
 */
final class TotpService
{
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PERIOD = 30;
    private const DIGITS = 6;

    public function generateSecret(int $bytes = 20): string
    {
        if ($bytes < 16 || $bytes > 64) {
            throw new \InvalidArgumentException('TOTP secret size must be between 16 and 64 bytes.');
        }
        return $this->base32Encode(random_bytes($bytes));
    }

    public function provisioningUri(string $secret, string $accountName, string $issuer = 'Veltron Digital'): string
    {
        if ($accountName === '' || $issuer === '') {
            throw new \InvalidArgumentException('Account name and issuer are required.');
        }
        // Validate the secret before placing it in an authenticator URI.
        $this->base32Decode($secret);
        $label = rawurlencode($issuer . ':' . $accountName);
        $query = http_build_query([
            'secret' => strtoupper($secret),
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => (string) self::DIGITS,
            'period' => (string) self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
        return 'otpauth://totp/' . $label . '?' . $query;
    }

    /**
     * Return the matched time counter or null. Persist it with a conditional
     * UPDATE inside the caller's DB transaction before treating 2FA as passed.
     */
    public function matchedCounter(
        string $secret,
        string $code,
        ?int $unixTime = null,
        int $window = 1,
        ?int $lastAcceptedCounter = null
    ): ?int {
        if (!preg_match('/^[0-9]{6}$/D', $code)) {
            return null;
        }
        if ($window < 0 || $window > 2) {
            throw new \InvalidArgumentException('TOTP window must be between zero and two periods.');
        }
        $key = $this->base32Decode($secret);
        $current = intdiv($unixTime ?? time(), self::PERIOD);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $counter = $current + $offset;
            if ($counter < 0 || ($lastAcceptedCounter !== null && $counter <= $lastAcceptedCounter)) {
                continue;
            }
            if (hash_equals($this->codeForCounter($key, $counter), $code)) {
                return $counter;
            }
        }
        return null;
    }

    private function codeForCounter(string $key, int $counter): string
    {
        $high = intdiv($counter, 4294967296);
        $low = $counter % 4294967296;
        $message = pack('N2', $high, $low);
        $hash = hash_hmac('sha1', $message, $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0f;
        $binary = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
        $otp = $binary % (10 ** self::DIGITS);
        return str_pad((string) $otp, self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $input): string
    {
        $input = strtoupper(str_replace([' ', "\n", "\r", '-', '='], '', $input));
        if ($input === '') {
            throw new \InvalidArgumentException('TOTP secret is empty.');
        }
        $buffer = 0;
        $bits = 0;
        $output = '';
        $length = strlen($input);
        for ($i = 0; $i < $length; $i++) {
            $value = strpos(self::BASE32, $input[$i]);
            if ($value === false) {
                throw new \InvalidArgumentException('TOTP secret is not valid Base32.');
            }
            $buffer = ($buffer << 5) | $value;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $output .= chr(($buffer >> $bits) & 0xff);
                $buffer &= (1 << $bits) - 1;
            }
        }
        return $output;
    }

    private function base32Encode(string $input): string
    {
        $buffer = 0;
        $bits = 0;
        $output = '';
        $length = strlen($input);
        for ($i = 0; $i < $length; $i++) {
            $buffer = ($buffer << 8) | ord($input[$i]);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $output .= self::BASE32[($buffer >> $bits) & 31];
                $buffer &= (1 << $bits) - 1;
            }
        }
        if ($bits > 0) {
            $output .= self::BASE32[($buffer << (5 - $bits)) & 31];
        }
        return $output;
    }
}
