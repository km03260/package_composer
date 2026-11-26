<?php

namespace DevOps213\SSOauthenticated\Support;

/**
 * Codes a usage unique bases sur le temps (RFC 6238), compatibles avec
 * Google Authenticator : HMAC-SHA1, 6 chiffres, pas de 30 secondes.
 *
 * Meme algorithme que App\Support\Totp du serveur SSO, qui cree les secrets.
 */
class Totp
{
    public const DIGITS = 6;
    public const PERIOD = 30;

    /** Pas acceptes de part et d'autre du pas courant (decalage d'horloge). */
    public const WINDOW = 1;

    protected const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function currentStep(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    public static function codeAt(string $secret, int $step): string
    {
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Pas correspondant au code, ou null. Les pas inferieurs ou egaux a
     * $afterStep sont refuses : un code deja accepte ne peut pas etre rejoue.
     */
    public static function matchStep(string $secret, string $code, ?int $afterStep = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code);

        if (!preg_match('/^\d{' . self::DIGITS . '}$/', $code)) {
            return null;
        }

        $now = self::currentStep();

        for ($step = $now - self::WINDOW; $step <= $now + self::WINDOW; $step++) {
            if ($afterStep !== null && $step <= $afterStep) {
                continue;
            }

            if (hash_equals(self::codeAt($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[\s=]+/', '', $text));
        $bits = '';
        foreach (str_split($text) as $char) {
            $index = strpos(self::BASE32, $char);
            if ($index === false) {
                return '';
            }
            $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
