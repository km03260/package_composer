<?php

namespace DevOps213\SSOauthenticated\Http\Controllers;

use App\Http\Controllers\Controller;
use DevOps213\SSOauthenticated\Http\Controllers\Concerns\InteractsWithDeviceSecurity;
use DevOps213\SSOauthenticated\Models\SsoToken;
use DevOps213\SSOauthenticated\Support\SsoLoginProbe;
use DevOps213\SSOauthenticated\Support\TotpVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Session;

class SsoLoginController extends Controller
{
    use InteractsWithDeviceSecurity;

    /**
     * Resolve the application's configured authenticatable model.
     *
     * @return class-string
     */
    protected function userModel(): string
    {
        return config('auth.providers.users.model', \App\Models\User::class);
    }

    public function login()
    {
        return view('ssoauth::auth.login');
    }

    /**
     * logout
     * @param Request $request
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Redirection vers une page GET : recharger la page apres la
        // deconnexion ne renvoie plus le POST avec un jeton CSRF annule (419).
        return redirect()->route('sso.logged-out', [], 303);
    }

    /**
     * Page affichee apres la deconnexion. Sans ouverture automatique du SSO,
     * sinon l'utilisateur serait reconnecte aussitot.
     */
    public function loggedOut()
    {
        if (Auth::check()) {
            return redirect('/');
        }

        return view('ssoauth::auth.prelogin');
    }

    /**
     * Retour du SSO : le navigateur apporte un code a usage unique, que ce
     * serveur echange aupres du SSO avec son client_secret.
     *
     * Aucun jeton n'est plus accepte dans l'URL : un jeton vole (historique,
     * logs, Referer) ne permet donc plus d'ouvrir une session.
     */
    public function authentication(Request $request)
    {
        $code = $request->input('code');

        try {
            [$user, $contexte, $accessToken] = $this->exchangeCode(is_string($code) ? $code : null, $request);

            // Sans ce garde-fou, `Auth::login(null)` leve une TypeError
            // attrapee plus bas, la page de login se recharge et rouvre la
            // popup : boucle sans fin et sans message.
            if (!$user) {
                Log::warning('SSO authentication: echange du code refuse.', $contexte + [
                    'user_model' => $this->userModel(),
                    'host'       => $request->getHost(),
                ]);

                return $this->backToLoginWithError($this->tokenFailureMessage($contexte));
            }

            Auth::login($user);

            // Jeton d'acces du module, garde cote serveur uniquement (appels
            // d'API vers le SSO, middleware SsoAuth).
            if ($accessToken) {
                $request->session()->put('sso_access_token', $accessToken);
            }

            // Trace host / scheme / id de session au moment ou la connexion
            // reussit. Si l'utilisateur retombe malgre tout sur /login, la
            // requete suivante sait dire ce qui n'a pas survecu entre les deux.
            SsoLoginProbe::mark($request, $user);

            return redirect($this->redirectTarget($request));
        } catch (\Throwable $th) {
            Log::error('SSO authentication failed.', [
                'error' => $th->getMessage(),
                'file'  => $th->getFile() . ':' . $th->getLine(),
                'host'  => $request->getHost(),
            ]);

            return $this->backToLoginWithError(
                __('Echec de la connexion SSO. Veuillez reessayer ou utiliser la connexion avec Google Authenticator.')
            );
        }
    }

    /**
     * Echanger le code contre l'utilisateur, aupres du SSO.
     *
     * redirect_uri est l'adresse a laquelle le code vient d'arriver : le SSO
     * verifie qu'elle est identique a celle pour laquelle il a emis le code.
     *
     * @return array{0: mixed, 1: array, 2: string|null} utilisateur, contexte de diagnostic, jeton d'acces
     */
    protected function exchangeCode(?string $code, Request $request): array
    {
        $contexte = [
            'code_present' => (bool) $code,
            'user_id'      => null,
        ];

        if (!$code) {
            return [null, $contexte, null];
        }

        $reponse = $this->postToSso(config('sso.token_path', '/api/sso/token'), [
            'grant_type'   => 'authorization_code',
            'code'         => $code,
            'redirect_uri' => $request->url(),
        ], $contexte);

        if (!$reponse || !$reponse->successful() || !$reponse->json('user.id')) {
            $contexte['sso_message'] = $reponse?->json('message');

            return [null, $contexte, null];
        }

        $contexte['sso_valide'] = true;
        $contexte['user_id'] = $reponse->json('user.id');

        $model = $this->userModel();

        return [$model::find($contexte['user_id']), $contexte, $reponse->json('access_token')];
    }

    /**
     * Appel serveur a serveur vers le SSO, identifie par client_id et
     * client_secret. Le secret ne quitte jamais ce serveur.
     *
     * @param  array  $contexte  enrichi sur place (statut HTTP, erreur reseau)
     */
    protected function postToSso(string $path, array $payload, array &$contexte): ?\Illuminate\Http\Client\Response
    {
        $serveur = config('sso.server_url');

        if (!$serveur || !config('sso.client_id') || !config('sso.client_secret')) {
            $contexte['sso_erreur'] = 'configuration SSO incomplete (server_url, client_id, client_secret)';

            return null;
        }

        try {
            $reponse = Http::timeout((int) config('sso.verify_timeout', 5))
                ->acceptJson()
                ->asForm()
                ->post(rtrim($serveur, '/') . '/' . ltrim($path, '/'), $payload + [
                    'client_id'     => config('sso.client_id'),
                    'client_secret' => config('sso.client_secret'),
                ]);

            $contexte['sso_http'] = $reponse->status();

            return $reponse;
        } catch (\Throwable $th) {
            // Le SSO injoignable ne doit pas masquer la cause locale : on note
            // et on laisse l'appelant conclure a l'echec.
            $contexte['sso_erreur'] = $th->getMessage();

            return null;
        }
    }

    /**
     * Message affiche a l'utilisateur, choisi selon ce qui a echoue.
     */
    protected function tokenFailureMessage(array $contexte): string
    {
        if (!($contexte['code_present'] ?? false)) {
            return __('Aucun code SSO recu. Veuillez relancer la connexion.');
        }

        if (!empty($contexte['sso_erreur'])) {
            return __('Le serveur SSO est injoignable. Veuillez reessayer ou utiliser la connexion avec Google Authenticator.');
        }

        if (($contexte['sso_http'] ?? null) === 401) {
            return __("Cette application n'est pas reconnue par le serveur SSO (client_id / client_secret).");
        }

        // Le SSO reconnait le code, mais l'utilisateur qu'il designe n'existe
        // pas dans cette application : c'est un probleme de rattachement.
        if (($contexte['sso_valide'] ?? false) && !empty($contexte['user_id'])) {
            return __("Votre compte SSO n'est rattache a aucun utilisateur de cette application.");
        }

        return __('Session SSO invalide ou expiree. Veuillez reessayer.');
    }

    /**
     * Ou aller apres la connexion : jamais hors de cette application.
     *
     * `redirect_url` vient de la requete ; sans controle, c'etait une
     * redirection ouverte vers n'importe quel site.
     */
    protected function redirectTarget(Request $request): string
    {
        $intended = $request->session()->pull('url.intended');

        // `Str::after` renvoie l'URL entiere quand elle n'est pas sur ce
        // site : safePath la rejette alors.
        $intendedPath = is_string($intended) ? (Str::after($intended, url('/')) ?: '/') : null;

        return $this->safePath($request->input('redirect_url'))
            ?? $this->safePath($intendedPath)
            ?? '/';
    }

    /**
     * Chemin local (« /quelque/chose »), ou null. Refuse les URL absolues,
     * « //hote » et « /\hote », que les navigateurs suivent vers un autre site.
     */
    protected function safePath($candidate): ?string
    {
        if (!is_string($candidate) || $candidate === '' || $candidate[0] !== '/') {
            return null;
        }

        if (isset($candidate[1]) && ($candidate[1] === '/' || $candidate[1] === '\\')) {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $candidate)) {
            return null;
        }

        return $candidate;
    }

    /**
     * URL de la page de connexion de l'application hote.
     *
     * Le nom `login` est celui d'`Auth::routes()`; `sso.login` est celui du
     * package. Un chemin en dur ne convient pas : l'application peut avoir
     * prefixe les routes du package.
     */
    protected function loginUrl(): string
    {
        foreach (['login', 'sso.login'] as $name) {
            if (Route::has($name)) {
                return route($name);
            }
        }

        return url('/login');
    }

    /**
     * Renvoyer vers la page de login en signalant l'echec.
     *
     * L'erreur en session coupe l'ouverture automatique de la popup SSO :
     * l'utilisateur voit le message au lieu de reboucler indefiniment.
     */
    protected function backToLoginWithError(string $message)
    {
        return redirect()->to($this->loginUrl())->withErrors(['sso' => $message]);
    }

    /**
     * Connexion par QR code. POST uniquement (jeton CSRF exige).
     *
     * Deux sortes de QR :
     *  - QR ephemere « gq1.… » affiche par l'espace personnel du SSO : signe,
     *    valable une minute, a usage unique, verifie aupres du SSO avec le
     *    client_secret de ce module ;
     *  - badge permanent (usersso) : un secret durable, donc traite comme un
     *    mot de passe. L'appareil doit etre deja reconnu ; sinon un code est
     *    envoye par e-mail, quel que soit le reglage dfa du compte.
     */
    public function qrAuthentication(Request $request)
    {
        // The QR scan/upload submits this endpoint via AJAX so errors can be shown
        // in the QR modal instead of navigating the user to the login page.
        $ajax = $request->ajax() || $request->expectsJson();

        $fail = function (string $message, int $status = 422) use ($ajax) {
            return $ajax
                ? response()->json(['success' => false, 'message' => $message], $status)
                : $this->backToLoginWithError($message);
        };

        try {
            $contenu = $this->qrContent($request);
            $ephemere = str_starts_with($contenu, 'gq1.');

            $user = $ephemere ? $this->userFromEphemeralQr($contenu) : $this->userFromBadge($contenu);

            if (!$user) {
                return $fail($ephemere
                    ? __('QR code expiré ou déjà utilisé. Affichez-en un nouveau.')
                    : __('QR code invalide ou utilisateur introuvable.'));
            }

            // --- baof: block access outside the Gedivepro premises ---
            // Avant la verification de l'appareil : inutile d'envoyer un code
            // a quelqu'un qui sera refuse de toute facon.
            if (($user->baof ?? 0) == 1 && $this->checkApiFactoryLocated($request, $user) !== 'located') {
                return $fail(__('Accès bloqué en dehors des locaux de Gedivepro'), 403);
            }

            // --- verification de l'appareil ---
            // Badge sur un appareil inconnu : code Google Authenticator si le
            // compte l'a active, sinon code par e-mail.
            $methode = 'email';

            if ($ephemere) {
                $appareil = (($user->dfa ?? 0) == 1) ? $this->checkDFA($request, $user) : 'confirmed';
            } elseif ($this->isKnownDevice($request, $user)) {
                $appareil = 'confirmed';
            } elseif (TotpVerifier::enabled($user->id)) {
                $appareil = 'verify';
                $methode = 'totp';
            } else {
                $appareil = $this->requireKnownDevice($request, $user);
            }

            if ($appareil !== 'confirmed') {
                // Ni le badge ni le QR ephemere (deja consomme) ne repassent
                // par le navigateur : seul l'id de l'utilisateur attend, en
                // session, la saisie du code.
                $request->session()->put('sso_qr_pending', [
                    'user_id' => $user->id,
                    'method' => $methode,
                    'expires' => now()->addMinutes(15)->timestamp,
                ]);

                $url = route('auth.qr.verify.form');

                return $ajax
                    ? response()->json(['success' => false, 'verify' => true, 'redirect' => $url])
                    : redirect($url);
            }

            return $this->completeQrLogin($request, $user, $ajax);
        } catch (\Throwable $th) {
            Log::error('QR authentication failed.', [
                'error' => $th->getMessage(),
                'file'  => $th->getFile() . ':' . $th->getLine(),
            ]);

            return $fail(__('Échec de la connexion par QR code. Veuillez réessayer.'), 500);
        }
    }

    /**
     * Page de saisie du code de verification de l'appareil.
     */
    public function qrVerifyForm(Request $request)
    {
        if (!$this->pendingQrUser($request)) {
            return $this->backToLoginWithError(__('Session expirée. Scannez de nouveau votre QR code.'));
        }

        return view('ssoauth::auth.qr-verify', ['error' => null, 'method' => $this->pendingQrMethod($request)]);
    }

    /**
     * Saisie du code de verification de l'appareil.
     */
    public function qrVerify(Request $request)
    {
        $user = $this->pendingQrUser($request);

        if (!$user) {
            return $this->backToLoginWithError(__('Session expirée. Scannez de nouveau votre QR code.'));
        }

        $methode = $this->pendingQrMethod($request);

        if ($methode === 'totp') {
            $totp = TotpVerifier::check($user->id, (string) $request->input('code'));

            if (!$totp || $totp['valid'] !== true) {
                return view('ssoauth::auth.qr-verify', [
                    'method' => $methode,
                    'error' => ($totp['locked'] ?? false)
                        ? __('Trop de codes erronés. Réessayez dans quelques minutes.')
                        : __('Le code est invalide.'),
                ]);
            }

            // Comme apres un code par e-mail : l'appareil devient reconnu.
            $this->trustCurrentDevice($request, $user);
        } elseif (!$this->verifyDeviceCode((string) $request->input('code'), $user)) {
            return view('ssoauth::auth.qr-verify', ['error' => __('Le code est invalide.'), 'method' => $methode]);
        }

        return $this->completeQrLogin($request, $user, false);
    }

    /**
     * Resend the QR-login verification code for the current device.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function qrResendCode(Request $request)
    {
        $user = $this->pendingQrUser($request);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => __('Session expirée. Scannez de nouveau votre QR code.'),
            ], 419);
        }

        if ($this->pendingQrMethod($request) === 'totp') {
            return response()->json([
                'success' => false,
                'message' => __('Utilisez le code affiché par Google Authenticator.'),
            ], 422);
        }

        if (!$this->issueVerificationCode($request, $user)) {
            return response()->json([
                'success' => false,
                'message' => __("Impossible d'envoyer le code. Réessayez plus tard."),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => __('Un nouveau code de vérification a été envoyé.'),
        ]);
    }

    /**
     * Contenu brut du QR : champ `qr`, ou `usersso` pour les anciennes pages.
     * Un QR au format JSON {"usersso": "..."} est aussi accepte.
     */
    protected function qrContent(Request $request): string
    {
        $brut = $request->input('qr', $request->input('usersso'));
        $brut = is_string($brut) ? trim($brut) : '';

        if (str_starts_with($brut, '{')) {
            $json = json_decode($brut, true);
            $brut = is_array($json) ? (string) ($json['qr'] ?? $json['usersso'] ?? '') : '';
        }

        return mb_substr($brut, 0, 512);
    }

    /**
     * Utilisateur d'un QR ephemere, apres verification par le SSO.
     */
    protected function userFromEphemeralQr(string $qr)
    {
        $contexte = [];
        $reponse = $this->postToSso(config('sso.qr_verify_path', '/api/sso/qr/verify'), ['qr' => $qr], $contexte);

        if (!$reponse || !$reponse->successful() || !$reponse->json('valid') || !$reponse->json('user.id')) {
            Log::warning('QR ephemere refuse.', $contexte + ['message' => $reponse?->json('message')]);

            return null;
        }

        $model = $this->userModel();

        return $model::find($reponse->json('user.id'));
    }

    /**
     * Utilisateur d'un badge permanent.
     *
     * Les badges generes desormais sont stockes haches (« sha256:… ») ; les
     * anciens, en clair, restent reconnus jusqu'a leur regeneration.
     */
    protected function userFromBadge(string $secret)
    {
        // Un badge fait 160 caracteres : en dessous de 32, ce n'en est pas un.
        if (strlen($secret) < 32) {
            return null;
        }

        $model = $this->userModel();

        return $model::where('usersso', 'sha256:' . hash('sha256', $secret))->first()
            ?? $model::where('usersso', $secret)->first();
    }

    protected function pendingQrMethod(Request $request): string
    {
        return ($request->session()->get('sso_qr_pending')['method'] ?? 'email') === 'totp' ? 'totp' : 'email';
    }

    protected function pendingQrUser(Request $request)
    {
        $pending = $request->session()->get('sso_qr_pending');

        if (!is_array($pending) || ($pending['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget('sso_qr_pending');

            return null;
        }

        $model = $this->userModel();

        return $model::find($pending['user_id'] ?? null);
    }

    protected function completeQrLogin(Request $request, $user, bool $ajax)
    {
        $request->session()->forget('sso_qr_pending');

        Auth::login($user);

        $request->session()->regenerate();

        $redirect = $this->redirectTarget($request);

        return $ajax
            ? response()->json(['success' => true, 'redirect' => $redirect])
            : redirect($redirect);
    }

    /**
     * callback
     *
     * Ancienne adresse de retour : un `code` y est traite comme sur
     * /auth/authentication. Un jeton dans l'URL (`accessToken`) n'ouvre plus
     * de session.
     *
     * @param Request $request
     */
    public function callback(Request $request)
    {
        if ($request->filled('code')) {
            return $this->authentication($request);
        }

        $redirect = Session::get('pre_url') ?? '/';

        if (Auth::check()) {
            $user = Auth::user();
            return view("ssoauth::auth.profile", compact('user', 'redirect'));
        }

        return view("ssoauth::auth.login", compact('redirect'));
    }
}
