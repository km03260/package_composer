{{-- Fenetres de connexion : SSO (iframe) et Google Authenticator.
     Les id sont utilises par login-scripts. --}}
@php($inputClass = 'w-full h-11 pl-10 pr-4 rounded-xl border border-gray-300 bg-white text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:border-brand-500 focus:ring-4 focus:ring-brand-100 transition')
@php($primaryBtn = 'w-full h-11 inline-flex items-center justify-center gap-2 rounded-xl bg-brand-500 hover:bg-brand-600 text-ink text-sm font-semibold shadow-md shadow-brand-500/30 transition disabled:opacity-60 disabled:cursor-not-allowed')
@php($closeBtn = 'absolute top-4 right-4 w-8 h-8 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition')

<div id="ssoModal" class="hidden fixed inset-0 z-50 bg-gray-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="relative bg-white w-full max-w-3xl h-[520px] rounded-2xl overflow-hidden shadow-2xl">
        <button id="closeModal" type="button" class="{{ $closeBtn }} z-10" aria-label="Fermer">
            <i class="fas fa-xmark"></i>
        </button>
        <iframe id="ssoIframe" src="" class="w-full h-full border-0"></iframe>
    </div>
</div>

{{-- ================= Google Authenticator ================= --}}
<div id="totpLoginModal" data-login-modal class="hidden fixed inset-0 z-50 bg-gray-900/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative bg-white w-full max-w-md rounded-2xl shadow-2xl p-6 sm:p-8">

        <button id="closeTotpModal" type="button" class="{{ $closeBtn }}" aria-label="Fermer">
            <i class="fas fa-xmark"></i>
        </button>

        <div class="flex items-center gap-3 mb-6">
            <span class="w-11 h-11 rounded-xl bg-brand-100 text-brand-700 flex items-center justify-center text-lg">
                <i class="fas fa-mobile-screen-button"></i>
            </span>
            <div>
                <h4 class="text-lg font-semibold text-gray-900 leading-tight">Connexion avec Google Authenticator</h4>
                <p class="text-sm text-gray-500">Mot de passe + code de l'application</p>
            </div>
        </div>

        <div id="totpError" role="alert"
            class="hidden mb-4 px-4 py-3 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700"></div>

        <div id="totpSuccess"
            class="hidden mb-4 px-4 py-3 bg-emerald-50 border border-emerald-200 rounded-xl text-sm text-emerald-700">
            <i class="fas fa-circle-check mr-1"></i> Connexion réussie, redirection…
        </div>

        <form id="totpLoginForm" class="space-y-4" novalidate>
            @csrf
            <div>
                <label for="totpLogin" class="block text-sm font-medium text-gray-700 mb-1.5">Email ou identifiant</label>
                <div class="relative">
                    <i class="fas fa-user absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                    <input type="text" name="login" id="totpLogin" required autocomplete="username"
                        class="{{ $inputClass }}" placeholder="nom.prenom ou email">
                </div>
            </div>

            <div>
                <label for="totpPassword" class="block text-sm font-medium text-gray-700 mb-1.5">Mot de passe</label>
                <div class="relative">
                    <i class="fas fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                    <input type="password" name="password" id="totpPassword" required autocomplete="current-password"
                        class="{{ $inputClass }} pr-11" placeholder="••••••••">
                    <button type="button" data-toggle-password="totpPassword" aria-label="Afficher le mot de passe"
                        class="absolute right-2 top-1/2 -translate-y-1/2 w-8 h-8 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition">
                        <i class="fas fa-eye text-sm"></i>
                    </button>
                </div>
            </div>

            <div>
                <label for="totpCode" class="block text-sm font-medium text-gray-700 mb-1.5">Code à 6 chiffres</label>
                <input type="text" name="code" id="totpCode" required maxlength="11"
                    inputmode="numeric" autocomplete="one-time-code"
                    class="w-full h-14 rounded-xl border border-gray-300 text-center font-mono text-2xl tracking-[0.5em] text-gray-900 placeholder-gray-300 focus:outline-none focus:border-brand-500 focus:ring-4 focus:ring-brand-100 transition"
                    placeholder="000000">
                <p class="mt-1.5 text-xs text-gray-400">Vous avez perdu votre téléphone ? Saisissez un code de secours.</p>
            </div>

            <button type="submit" id="totpSubmitBtn" class="{{ $primaryBtn }}">
                <span data-label>Se connecter</span>
                <span data-busy class="hidden"><i class="fas fa-circle-notch fa-spin mr-1"></i> Connexion…</span>
            </button>
        </form>
    </div>
</div>

