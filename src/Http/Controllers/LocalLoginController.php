<?php

namespace DevOps213\SSOauthenticated\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use DevOps213\SSOauthenticated\Http\Controllers\Concerns\InteractsWithDeviceSecurity;
use DevOps213\SSOauthenticated\Support\TotpVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Local ("Connexion hors SSO") login.
 *
 * Mirrors the SSO server's SsoAuthController::handlePopupLogin authentication
 * checks — password, dfa (device matching + e-mail verification code) and baof
 * (factory-IP block) — but authenticates against the module's own user table
 * with Auth::login instead of issuing an SSO token.
 */
class LocalLoginController extends Controller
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

    /**
     * Handle the local (SSO-bypass) login submission.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function handleLogin(Request $request)
    {
        $request->validate([
            'login' => 'required|string',
            'password' => 'required',
        ]);

        $field = filter_var($request->login, FILTER_VALIDATE_EMAIL) ? 'Email' : 'Login';

        $model = $this->userModel();
        $user = $model::where($field, $request->login)->first();

        // Find user + verify password
        if (!$user || !Hash::check($request->password, $user->Mdp)) {
            return response()->json([
                'success' => false,
                'message' => __('The provided credentials are incorrect.'),
            ], 401);
        }

        // --- Google Authenticator : remplace le code par e-mail quand le
        // compte l'a active (verifie localement ; repli sur l'e-mail si la
        // verification est impossible) ---
        $totpActif = TotpVerifier::enabled($user->id);

        if ($totpActif === null) {
            // Verification impossible : on ne sait pas si le compte a Google
            // Authenticator. L'appareil doit alors etre deja reconnu, sinon
            // un code est envoye par e-mail, meme sans dfa.
            if ($request->code && !$this->verifyDeviceCode($request->code, $user)) {
                return response()->json([
                    'success' => false,
                    'verify' => true,
                    'message' => __('Le code est invalide.'),
                ], 401);
            }

            if ($this->requireKnownDevice($request, $user) !== 'confirmed') {
                return response()->json([
                    'success' => false,
                    'verify' => true,
                    'message' => __('Before proceeding, please check your email for a verification link.'),
                ], 401);
            }
        } elseif ($totpActif) {
            // Champ de l'etape de verification d'abord (il remplace un premier
            // code errone), sinon le champ toujours visible du formulaire.
            $codeTotp = $request->filled('code') ? (string) $request->code : (string) $request->input('totp_code', '');

            if (trim($codeTotp) === '') {
                return response()->json([
                    'success' => false,
                    'verify' => true,
                    'totp' => true,
                    'message' => __('Saisissez le code à 6 chiffres affiché par Google Authenticator.'),
                ], 401);
            }

            $totp = TotpVerifier::check($user->id, $codeTotp);

            if (!$totp || $totp['valid'] !== true) {
                return response()->json([
                    'success' => false,
                    'verify' => true,
                    'totp' => true,
                    'message' => ($totp['locked'] ?? false)
                        ? __('Trop de codes erronés. Réessayez dans quelques minutes.')
                        : __('Le code est invalide.'),
                ], 401);
            }
        } elseif (($user->dfa ?? 0) == 1) {
            // --- dfa: double authentication via device matching + e-mail code ---
            if ($request->code && !$this->verifyDeviceCode($request->code, $user)) {
                return response()->json([
                    'success' => false,
                    'verify' => true,
                    'message' => __('Le code est invalide.'),
                ], 401);
            }

            if ($this->checkDFA($request, $user) !== 'confirmed') {
                return response()->json([
                    'success' => false,
                    'verify' => true,
                    'message' => __('Before proceeding, please check your email for a verification link.'),
                ], 401);
            }
        }

        // --- baof: block access outside the Gedivepro premises ---
        if (($user->baof ?? 0) == 1) {
            if ($this->checkApiFactoryLocated($request, $user) !== 'located') {
                return response()->json([
                    'success' => false,
                    'located' => true,
                    'message' => __('Accès bloqué en dehors des locaux de Gedivepro'),
                ], 401);
            }
        }

        Auth::login($user, $request->boolean('remember'));

        // Optional login bookkeeping — never block the login if a column is absent.
        try {
            $user->DateDernierLogin = Carbon::now()->format('Y-m-d H:i');
            $user->NombreDeLogins = ($user->NombreDeLogins ?? 0) + 1;
            $user->save();
        } catch (\Throwable $th) {
        }

        $request->session()->regenerate();

        return response()->json([
            'success' => true,
            'message' => __('Login successful'),
            'redirect_url' => session('url.intended', url('/')),
        ]);
    }

    /**
     * Connexion avec Google Authenticator : identifiant + mot de passe + code.
     *
     * Le code est verifie par le module lui-meme (TotpVerifier), sans appel
     * au SSO : cette connexion reste possible quand le SSO est en panne. Le
     * compte est bloque 5 minutes apres 5 codes errones. Le message d'erreur est le meme que le compte existe ou
     * non, que le mot de passe soit faux ou que Google Authenticator ne soit
     * pas active.
     */
    public function handleTotpLogin(Request $request)
    {
        $request->validate([
            'login' => 'required|string|max:255',
            'password' => 'required|string',
            'code' => 'required|string|max:20',
        ]);

        $refus = response()->json([
            'success' => false,
            'message' => __('Identifiant, mot de passe ou code Google Authenticator invalide.'),
        ], 401);

        $field = filter_var($request->login, FILTER_VALIDATE_EMAIL) ? 'Email' : 'Login';

        $model = $this->userModel();
        $user = $model::where($field, $request->login)->first();

        if (!$user || !Hash::check($request->password, $user->Mdp)) {
            return $refus;
        }

        $totp = TotpVerifier::check($user->id, (string) $request->code);

        if ($totp === null) {
            return response()->json([
                'success' => false,
                'message' => __('Connexion avec Google Authenticator indisponible sur cette application. Contactez l\'administrateur.'),
            ], 503);
        }

        if ($totp['locked'] ?? false) {
            return response()->json([
                'success' => false,
                'message' => __('Trop de codes erronés. Réessayez dans quelques minutes.'),
            ], 429);
        }

        if (!$totp['enabled'] || $totp['valid'] !== true) {
            return $refus;
        }

        // --- baof: block access outside the Gedivepro premises ---
        if (($user->baof ?? 0) == 1 && $this->checkApiFactoryLocated($request, $user) !== 'located') {
            return response()->json([
                'success' => false,
                'located' => true,
                'message' => __('Accès bloqué en dehors des locaux de Gedivepro'),
            ], 403);
        }

        Auth::login($user);

        try {
            $user->DateDernierLogin = Carbon::now()->format('Y-m-d H:i');
            $user->NombreDeLogins = ($user->NombreDeLogins ?? 0) + 1;
            $user->save();
        } catch (\Throwable $th) {
        }

        $request->session()->regenerate();

        return response()->json([
            'success' => true,
            'message' => __('Login successful'),
            'redirect_url' => session('url.intended', url('/')),
        ]);
    }

    /**
     * Resend the dfa verification code for the current device.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function resendCode(Request $request)
    {
        $request->validate([
            'login' => 'required|string',
            'password' => 'required',
        ]);

        $field = filter_var($request->login, FILTER_VALIDATE_EMAIL) ? 'Email' : 'Login';

        $model = $this->userModel();
        $user = $model::where($field, $request->login)->first();

        if (!$user || !Hash::check($request->password, $user->Mdp)) {
            return response()->json([
                'success' => false,
                'message' => __('The provided credentials are incorrect.'),
            ], 401);
        }

        if (!$this->issueVerificationCode($request, $user)) {
            return response()->json([
                'success' => false,
                'verify' => true,
                'message' => __("Impossible d'envoyer le code. Réessayez plus tard."),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'verify' => true,
            'message' => __('Un nouveau code de vérification a été envoyé.'),
        ]);
    }
}
