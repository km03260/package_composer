<?php

namespace DevOps213\SSOauthenticated\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Authenticator, verifie par le serveur SSO.
 *
 * Le secret de l'utilisateur reste au SSO : le module demande seulement si
 * le compte l'a active, puis fait verifier le code saisi.
 */
class SsoTotpClient
{
    /**
     * @return array{enabled: bool, valid: bool|null, locked: bool}|null
     *         null quand le SSO est injoignable ou refuse le module
     */
    public static function check(int $userId, ?string $code = null): ?array
    {
        $serveur = config('sso.server_url');

        if (!$serveur || !config('sso.client_id') || !config('sso.client_secret')) {
            return null;
        }

        $payload = [
            'client_id' => config('sso.client_id'),
            'client_secret' => config('sso.client_secret'),
            'user_id' => $userId,
        ];

        if ($code !== null && trim($code) !== '') {
            $payload['code'] = trim($code);
        }

        try {
            $reponse = Http::timeout((int) config('sso.verify_timeout', 5))
                ->acceptJson()
                ->asForm()
                ->post(rtrim($serveur, '/') . '/' . ltrim(config('sso.totp_path', '/api/sso/totp/verify'), '/'), $payload);
        } catch (\Throwable $th) {
            Log::warning('Google Authenticator : SSO injoignable.', ['error' => $th->getMessage()]);

            return null;
        }

        if (!$reponse->successful()) {
            Log::warning('Google Authenticator : reponse du SSO refusee.', ['http' => $reponse->status()]);

            return null;
        }

        return [
            'enabled' => (bool) $reponse->json('enabled'),
            'valid' => $reponse->json('valid'),
            'locked' => (bool) $reponse->json('locked'),
        ];
    }

    public static function enabled(int $userId): ?bool
    {
        $etat = self::check($userId);

        return $etat === null ? null : $etat['enabled'];
    }
}
