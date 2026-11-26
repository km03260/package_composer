{{-- Choix de la methode de connexion, commun a login et prelogin. Les id
     sont utilises par login-scripts.blade.php. --}}
<div id="loginSection">

    <button id="ssoLoginBtn" type="button"
        class="group w-full flex items-center justify-center gap-3 h-12 px-4 rounded-xl bg-brand-500 hover:bg-brand-600 active:bg-brand-700 text-ink font-semibold shadow-lg shadow-brand-500/30 transition focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-200 disabled:opacity-70">
        <i class="fas fa-circle-user text-lg"></i>
        <span>Se connecter avec le SSO</span>
        <i class="fas fa-arrow-right text-sm opacity-70 group-hover:translate-x-0.5 transition"></i>
    </button>
    <p class="mt-2 text-xs text-gray-400 text-center">
        Recommandé · un seul compte pour toutes les applications Gedivepro
    </p>

    <div class="flex items-center gap-3 my-6">
        <span class="h-px flex-1 bg-gray-200"></span>
        <span class="text-[11px] font-medium uppercase tracking-wider text-gray-400">ou</span>
        <span class="h-px flex-1 bg-gray-200"></span>
    </div>

    <div class="space-y-2.5">
        @foreach ([
            ['totpLoginBtn', 'fa-mobile-screen-button', 'bg-brand-100 text-brand-700', 'Connexion avec Google Authenticator', "Mot de passe + code de l'application"],
        ] as [$id, $icone, $couleur, $titre, $texte])
            <button id="{{ $id }}" type="button"
                class="group w-full flex items-center gap-4 p-3.5 rounded-xl border border-gray-200 bg-white hover:border-brand-400 hover:bg-brand-50 hover:shadow-sm text-left transition focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-100">
                <span class="shrink-0 w-10 h-10 rounded-lg flex items-center justify-center {{ $couleur }}">
                    <i class="fas {{ $icone }}"></i>
                </span>
                <span class="flex-1 min-w-0">
                    <span class="block text-sm font-semibold text-gray-900">{{ $titre }}</span>
                    <span class="block text-xs text-gray-500 leading-snug">{{ $texte }}</span>
                </span>
                <i class="fas fa-chevron-right text-xs text-gray-300 group-hover:text-brand-600 group-hover:translate-x-0.5 transition"></i>
            </button>
        @endforeach
    </div>

</div>

<div id="userSection" class="hidden">
    <div class="flex items-center gap-4 p-4 rounded-xl bg-gray-50 border border-gray-100 mb-4">
        <div id="userAvatar"
            class="w-12 h-12 rounded-full bg-ink text-brand-500 flex items-center justify-center font-bold text-lg">
        </div>
        <div class="text-left min-w-0">
            <h5 id="userName" class="font-semibold text-gray-900 truncate"></h5>
            <p id="userEmail" class="text-sm text-gray-500 truncate"></p>
        </div>
    </div>
    <button id="logoutBtn" type="button"
        class="w-full h-11 border border-red-200 text-red-600 hover:bg-red-50 font-semibold rounded-xl transition">
        Se déconnecter
    </button>
</div>

<div id="message" class="mt-4 text-sm hidden"></div>
