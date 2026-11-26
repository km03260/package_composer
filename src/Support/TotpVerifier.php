<?php

namespace DevOps213\SSOauthenticated\Support;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Google Authenticator, verifie dans le module, sans appel au serveur SSO :
 * la connexion fonctionne meme quand le SSO est en panne.
 *
 * Le SSO enregistre le secret (page Mon profil / settings /me) dans la table
 * sso_user_totp, chiffre avec SSO_TOTP_KEY ; le module lit cette table et
 * dechiffre avec la meme cle.
 */
class TotpVerifier
{
    /** Essais rates toleres avant blocage, par compte. */
    public const MAX_ATTEMPTS = 5;
    public const DECAY_SECONDS = 300;

    /**
     * @return array{enabled: bool, valid: bool|null, locked: bool}|null
     *         null quand la verification est impossible (cle absente, table
     *         introuvable, secret illisible)
     */
    public static function check(int $userId, ?string $code = null): ?array
    {
        try {
            $ligne = self::row($userId);
        } catch (\Throwable $th) {
            Log::warning('Google Authenticator : table des secrets illisible.', ['error' => $th->getMessage()]);

            return null;
        }

        if (!$ligne) {
            return ['enabled' => false, 'valid' => null, 'locked' => false];
        }

        $code = trim((string) $code);

        if ($code === '') {
            return ['enabled' => true, 'valid' => null, 'locked' => false];
        }

        $limiterKey = 'sso_totp_attempts:' . $userId;

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_ATTEMPTS)) {
            return ['enabled' => true, 'valid' => false, 'locked' => true];
        }

        try {
            // Verrou : deux verifications simultanees du meme code ne peuvent
            // pas reussir toutes les deux (rejeu).
            $valide = Cache::lock('sso_totp_lock:' . $userId, 5)->block(3, function () use ($userId, $code) {
                $ligne = self::row($userId);

                return $ligne ? self::verifyRow($ligne, $code) : false;
            });
        } catch (\Throwable $th) {
            Log::warning('Google Authenticator : verification impossible.', ['error' => $th->getMessage()]);

            return null;
        }

        if ($valide) {
            RateLimiter::clear($limiterKey);
        } else {
            RateLimiter::hit($limiterKey, self::DECAY_SECONDS);
        }

        return ['enabled' => true, 'valid' => $valide, 'locked' => false];
    }

    public static function enabled(int $userId): ?bool
    {
        $etat = self::check($userId);

        return $etat === null ? null : $etat['enabled'];
    }

    protected static function verifyRow(object $ligne, string $code): bool
    {
        $secret = self::encrypter()->decryptString($ligne->secret);

        $step = Totp::matchStep($secret, $code, $ligne->last_used_step !== null ? (int) $ligne->last_used_step : null);

        if ($step !== null) {
            self::table()->where('id', $ligne->id)->update(['last_used_step' => $step, 'updated_at' => now()]);

            return true;
        }

        return self::useRecoveryCode($ligne, $code);
    }

    /**
     * Code de secours (XXXXX-XXXXX), a usage unique : retire de la liste.
     */
    protected static function useRecoveryCode(object $ligne, string $code): bool
    {
        if (!preg_match('/^[A-Za-z0-9]{5}-?[A-Za-z0-9]{5}$/', $code)) {
            return false;
        }

        $hash = hash('sha256', strtoupper(str_replace([' ', '-'], '', $code)));
        $codes = json_decode((string) $ligne->recovery_codes, true) ?: [];

        foreach ($codes as $i => $stored) {
            if (hash_equals((string) $stored, $hash)) {
                unset($codes[$i]);
                self::table()->where('id', $ligne->id)->update([
                    'recovery_codes' => json_encode(array_values($codes)),
                    'updated_at' => now(),
                ]);

                return true;
            }
        }

        return false;
    }

    protected static function row(int $userId): ?object
    {
        return self::table()->where('user_id', $userId)->whereNotNull('confirmed_at')->first();
    }

    protected static function table()
    {
        return DB::connection(config('sso.totp_connection') ?: null)->table(config('sso.totp_table', 'sso_user_totp'));
    }

    protected static function encrypter(): Encrypter
    {
        $key = (string) config('sso.totp_key');

        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7));
        }

        if (strlen($key) !== 32) {
            throw new \RuntimeException('SSO_TOTP_KEY manquante ou invalide dans le .env du module.');
        }

        return new Encrypter($key, 'AES-256-CBC');
    }
}
