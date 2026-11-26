<x-ssoauth-layout-main title="Vérification">

    <x-slot name="title">
        Vérification
    </x-slot>

    <x-slot name="content">

        <div class="min-h-screen flex items-center justify-center bg-transparent">

            <div class="w-full max-w-md bg-white rounded-2xl shadow-xl p-8">

                <div class="flex justify-center mb-4">
                    <img src="{{ asset(config('sso.logo_url')) }}" alt="Gedivepro" class="h-10"
                        onerror="this.style.display='none'">
                </div>

                <h3 class="text-xl font-bold text-gray-900 mb-2 text-center">
                    Vérification de l'appareil
                </h3>

                <p class="text-sm text-gray-500 mb-6 text-center">
                    @if (($method ?? 'email') === 'totp')
                        Ouvrez Google Authenticator et saisissez le code à 6 chiffres affiché
                        pour votre compte. Un code de secours est aussi accepté.
                    @else
                        Un code de vérification a été envoyé à votre adresse e-mail.
                        Saisissez-le pour continuer.
                    @endif
                </p>

                @if (!empty($error))
                    <div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
                        {{ $error }}
                    </div>
                @endif

                <div id="qrVerifyMsg" class="hidden mb-4 p-3 rounded-xl text-sm"></div>

                <form method="POST" action="{{ route('auth.qr.authentication.verify') }}" class="space-y-4">
                    @csrf
                    <input type="text" name="code" required autofocus autocomplete="one-time-code"
                        placeholder="{{ ($method ?? 'email') === 'totp' ? 'Code Google Authenticator' : 'Code de vérification' }}"
                        class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <button type="submit"
                        class="w-full bg-brand-500 hover:bg-brand-600 text-ink font-semibold py-3 rounded-xl shadow-md transition">
                        Vérifier
                    </button>
                </form>

                @if (($method ?? 'email') !== 'totp')
                <button type="button" id="qrResendBtn"
                    class="mt-4 w-full text-sm text-brand-700 hover:text-brand-800 font-medium">
                    Renvoyer le code de vérification
                </button>
                @endif

            </div>

        </div>

    </x-slot>

    <x-slot name="extraJs">
        document.getElementById('qrResendBtn')?.addEventListener('click', async function () {
        const btn = this;
        const msg = document.getElementById('qrVerifyMsg');
        const original = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Envoi...';
        try {
        const res = await fetch('{{ route('auth.qr.resend') }}', {
        method: 'POST',
        headers: {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': '{{ csrf_token() }}',
        'X-Requested-With': 'XMLHttpRequest'
        },
        body: new URLSearchParams()
        });
        const data = await res.json();
        msg.textContent = data.message || '';
        msg.className = 'mb-4 p-3 rounded-xl text-sm ' + (data.success
        ? 'bg-green-50 border border-green-200 text-green-700'
        : 'bg-red-50 border border-red-200 text-red-700');
        msg.classList.remove('hidden');
        } catch (e) {
        msg.textContent = 'Erreur réseau. Vérifiez votre connexion.';
        msg.className = 'mb-4 p-3 rounded-xl text-sm bg-red-50 border border-red-200 text-red-700';
        msg.classList.remove('hidden');
        } finally {
        btn.disabled = false;
        btn.textContent = original;
        }
        });
    </x-slot>

</x-ssoauth-layout-main>
