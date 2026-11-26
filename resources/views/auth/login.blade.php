<x-ssoauth-layout-main title="Connexion">

    <x-slot name="title">
        Connexion
    </x-slot>

    <x-slot name="content">
        @php($ssoLogo = asset(config('sso.logo_url')))

        <div class="min-h-screen flex items-center justify-center px-4 py-10 bg-gradient-to-br from-slate-50 via-white to-brand-50">

            <div class="w-full max-w-md">

                <div class="relative overflow-hidden bg-white rounded-3xl shadow-xl shadow-slate-200/70 ring-1 ring-gray-100 p-8 sm:p-10">
                    <div class="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r from-ink from-30% to-brand-500 to-30%"></div>

                    <div class="text-center mb-8">
                        <img src="{{ $ssoLogo }}" alt="Gedivepro" class="h-12 max-w-[240px] object-contain mx-auto mb-6"
                            onerror="this.replaceWith(Object.assign(document.createElement('div'), {className: 'w-12 h-12 mx-auto mb-5 rounded-2xl bg-ink text-brand-500 flex items-center justify-center font-bold text-xl', textContent: 'G'}))">
                        <h1 class="text-2xl font-bold tracking-tight text-gray-900">Connexion</h1>
                        <p class="mt-1.5 text-sm text-gray-500">Connectez-vous avec votre compte SSO</p>
                    </div>

                    @if ($errors->any())
                        {{-- Un echec d'authentification revient ici. Le bandeau, et
                             surtout le fait de ne PAS rouvrir la popup, cassent la
                             boucle /login -> popup -> /login. --}}
                        <div class="mb-6 flex items-start gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-3.5 rounded-xl text-left">
                            <i class="fas fa-circle-exclamation mt-0.5"></i>
                            <div>
                                <p class="font-semibold text-sm">Connexion impossible</p>
                                <p class="text-xs mt-1 text-red-600 leading-relaxed">{{ $errors->first() }}</p>
                            </div>
                        </div>
                    @endif

                    @if (!empty($ssoDiagnostic))
                        {{-- Visible uniquement avec SSO_DEBUG=true, apres une tentative
                             de connexion : dit ce qui n'a pas survecu entre la requete
                             qui a connecte l'utilisateur et celle qui le renvoie ici. --}}
                        <div class="mb-6 bg-amber-50 border border-amber-300 rounded-xl p-4 text-left">
                            <p class="font-semibold text-sm text-amber-900">
                                Diagnostic : {{ $ssoDiagnostic['verdict'] }}
                            </p>
                            <p class="text-xs mt-2 text-amber-800 leading-relaxed">
                                {{ $ssoDiagnostic['detail'] }}
                            </p>
                            <table class="mt-3 w-full text-[11px] text-amber-900/80">
                                @foreach ($ssoDiagnostic['contexte'] as $cle => $valeur)
                                    <tr class="border-t border-amber-200/60">
                                        <td class="py-1 pr-3 font-mono align-top">{{ $cle }}</td>
                                        <td class="py-1 font-mono break-all">{{ var_export($valeur, true) }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                    @endif

                    @include('ssoauth::auth.partials.login-methods')

                </div>

                <p class="mt-6 text-center text-xs text-gray-400">
                    <i class="fas fa-lock mr-1"></i> Connexion sécurisée · Gedivepro
                </p>

            </div>

        </div>

        @include('ssoauth::auth.partials.login-modals')

    </x-slot>

    <x-slot name="extraJs">
        @include('ssoauth::auth.partials.login-scripts', ['autoLoginSso' => !$errors->any()])
    </x-slot>

</x-ssoauth-layout-main>
