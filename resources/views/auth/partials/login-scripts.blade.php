const modal = document.getElementById('ssoModal');
const closeBtn = document.getElementById('closeModal');
const iframe = document.getElementById('ssoIframe');

// The SSO modal is shown by sso-client.js with an inline `display:flex`, which
// overrides the Tailwind `hidden` class — so it must be hidden via inline style.
closeBtn.addEventListener('click', () => {
modal.style.display = 'none';
});

// Optional: click outside modal to close
modal.addEventListener('click', (e) => {
if (e.target === modal) {
modal.style.display = 'none';
}
});


const sso = new SsoClient({
ssoServerUrl: '{{ config('sso.server_url') }}',
clientId: '{{ config('sso.client_id') }}',
// Pas de client_secret ici : cette page est publique.
redirectUri: '{{ route('auth.sso.authentication') }}',
scopes: ['read', 'write']
});

document.getElementById('ssoLoginBtn').addEventListener('click', () => {
loginSSOModel();
});


// --- Connexion avec Google Authenticator : identifiant + mot de passe + code ---
const totpModal = document.getElementById('totpLoginModal');

document.getElementById('totpLoginBtn')?.addEventListener('click', () => {
if (!totpModal) return;
document.getElementById('totpError').classList.add('hidden');
document.getElementById('totpSuccess').classList.add('hidden');
document.getElementById('totpCode').value = '';
document.getElementById('totpPassword').value = '';
totpModal.classList.remove('hidden');
setTimeout(() => document.getElementById('totpLogin').focus(), 100);
});

document.getElementById('closeTotpModal')?.addEventListener('click', () => totpModal.classList.add('hidden'));
totpModal?.addEventListener('click', (e) => {
if (e.target === totpModal) totpModal.classList.add('hidden');
});

function totpSetBusy(busy) {
const btn = document.getElementById('totpSubmitBtn');
btn.disabled = busy;
btn.querySelector('[data-label]').classList.toggle('hidden', busy);
btn.querySelector('[data-busy]').classList.toggle('hidden', !busy);
}

document.getElementById('totpLoginForm')?.addEventListener('submit', async function (e) {
e.preventDefault();
if (!this.reportValidity()) return;
const errorDiv = document.getElementById('totpError');
const successDiv = document.getElementById('totpSuccess');
errorDiv.classList.add('hidden');
totpSetBusy(true);

try {
const response = await fetch('{{ route('auth.totp.login') }}', {
method: 'POST',
headers: {
'Accept': 'application/json',
'X-CSRF-TOKEN': this.querySelector('input[name="_token"]').value,
'X-Requested-With': 'XMLHttpRequest'
},
body: new FormData(this)
});
let data = {};
try { data = await response.json(); } catch (err) {}

if (response.ok && data.success) {
successDiv.classList.remove('hidden');
setTimeout(() => { window.location.href = data.redirect_url || '/'; }, 800);
return;
}

const first = data.errors ? Object.values(data.errors)[0] : null;
errorDiv.textContent = (first && first[0]) || data.message || 'Échec de la connexion. Veuillez réessayer.';
errorDiv.classList.remove('hidden');
document.getElementById('totpCode').value = '';
document.getElementById('totpCode').focus();
} catch (err) {
errorDiv.textContent = 'Erreur réseau. Vérifiez votre connexion.';
errorDiv.classList.remove('hidden');
} finally {
totpSetBusy(false);
}
});

function isServerNotFoundError(error) {
const msg = (error || '').toString().toLowerCase();
return msg.includes('network') ||
       msg.includes('fetch') ||
       msg.includes('failed to fetch') ||
       msg.includes('connection') ||
       msg.includes('unreachable') ||
       msg.includes('econnrefused') ||
       msg.includes('not found') ||
       msg.includes('err_name_not_resolved') ||
       msg.includes('err_connection_refused') ||
       msg.includes('timeout') ||
       msg.includes('net::');
}

// Garde-fou de boucle, cote navigateur.
//
// Le bandeau d'erreur de la page suffit quand l'echec est renvoye par le
// serveur. Mais si c'est la *session* qui est perdue (cookie rejete, APP_KEY
// differente d'un conteneur a l'autre...), l'erreur flashee disparait avec
// elle : la page se croit neuve et rouvre la popup, indefiniment. Le
// compteur ci-dessous vit dans sessionStorage, qui ne depend d'aucun cookie :
// au-dela de 3 ouvertures automatiques en une minute, la popup ne se rouvre
// plus toute seule et l'utilisateur reprend la main.
const SSO_AUTO_GUARD = 'sso_auto_attempts';

function ssoAutoAttemptAllowed(max = 3, windowMs = 60000) {
let state = { n: 0, first: 0 };

try {
state = JSON.parse(sessionStorage.getItem(SSO_AUTO_GUARD)) || state;
} catch (e) {}

const now = Date.now();

if (!state.first || now - state.first > windowMs) {
state = { n: 0, first: now };
}

state.n++;

try {
sessionStorage.setItem(SSO_AUTO_GUARD, JSON.stringify(state));
} catch (e) {}

return state.n <= max;
}

function loginSSOModel(automatic = false) {
if (automatic && !ssoAutoAttemptAllowed()) {
showMessage(
"La connexion SSO n'aboutit pas : vous revenez sur cette page a chaque tentative. "
+ "Cliquez sur « Se connecter avec le SSO » pour réessayer, ou choisissez une autre méthode.",
'error',
true
);
return;
}

// La popup laisse la page du module visible derriere elle. Si le
// navigateur la bloque — ce qu'il fait par defaut hors clic — on
// bascule sur la redirection top-level, qui aboutit toujours.
const opened = sso.loginWithPopup(
(data) => {
updateUserUI(data);
},
(error) => {
console.error('Login error:', error);
if (isServerNotFoundError(error)) {
    showServerNotFoundError();
} else {
    showMessage('Échec de la connexion : ' + error, 'error');
}
}
);

if (!opened) {
// Popup refusee par le navigateur. La fenetre parente ne bouge pas :
// elle ne doit jamais quitter le module. L'utilisateur autorise les
// fenetres surgissantes puis clique, un clic valant activation.
showMessage(
"Autorisez les fenêtres surgissantes pour ce site, puis cliquez sur « Se connecter avec le SSO ».",
'error'
);
}
}

function updateUserUI(data) {
// La navigation vers l'URL de callback est faite par sso-client.js, a
// partir de `redirectUri`. La refaire ici lancait deux navigations
// concurrentes vers deux URL potentiellement differentes.
const loginBtn = document.getElementById('ssoLoginBtn');
loginBtn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i>';
loginBtn.append(` Bienvenue ${(data.user && data.user.name) || ''}, redirection…`);
loginBtn.disabled = true;
}

document.getElementById('logoutBtn').addEventListener('click', () => {
sso.logout();
showMessage('Vous êtes déconnecté.', 'success');
showLoginButton();
});


function showUserInfo(user) {
document.getElementById('loginSection').classList.add('hidden');
document.getElementById('userSection').classList.remove('hidden');
document.getElementById('userName').textContent = user.Prenom;
document.getElementById('userEmail').textContent = user.Email;
document.getElementById('userAvatar').textContent = user.Prenom.charAt(0).toUpperCase();
}


function showLoginButton() {
document.getElementById('userSection').classList.add('hidden');
document.getElementById('loginSection').classList.remove('hidden');
}


function showServerNotFoundError() {
const messageDiv = document.getElementById('message');
messageDiv.innerHTML = `
    <div class="flex items-start gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-4 rounded-xl text-left shadow-sm">
        <div class="shrink-0 mt-0.5">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/>
                <line x1="12" y1="8" x2="12" y2="12"/>
                <line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
        </div>
        <div>
            <p class="font-semibold text-sm">Serveur SSO inaccessible</p>
            <p class="text-xs mt-1 text-red-600 leading-relaxed">
                Impossible de joindre le serveur d'authentification.<br>
                Veuillez contacter votre administrateur ou utiliser
                une autre méthode de connexion.
            </p>
        </div>
    </div>
`;
messageDiv.classList.remove('hidden');
}

function showMessage(text, type, persist = false) {
const messageDiv = document.getElementById('message');
messageDiv.textContent = text;
messageDiv.className =
`mt-4 px-4 py-3 rounded-xl text-sm text-left border ${type === 'error'
? 'bg-red-50 border-red-200 text-red-700'
: 'bg-emerald-50 border-emerald-200 text-emerald-700'
}`;
messageDiv.classList.remove('hidden');

// Un message qui explique pourquoi la popup ne se rouvre plus doit rester
// lisible : il ne s'efface pas au bout de trois secondes.
if (persist) return;

setTimeout(() => {
messageDiv.textContent = '';
messageDiv.className = 'mt-4 hidden';
}, 3000);
}


@if (($autoLoginSso ?? false))
// Ouverture de la fenetre de connexion des l'arrivee sur la page, sans
// geste utilisateur. Le SSO y est en contexte top-level, donc ses
// cookies sont first-party : la session est partagee entre tous les
// modules, quel que soit leur domaine.
window.addEventListener('load', () => {
loginSSOModel(true);
});
@endif

// Afficher / masquer le mot de passe.
document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
btn.addEventListener('click', () => {
const input = document.getElementById(btn.dataset.togglePassword);
const visible = input.type === 'password';
input.type = visible ? 'text' : 'password';
btn.querySelector('i').className = (visible ? 'fas fa-eye-slash' : 'fas fa-eye') + ' text-sm';
btn.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
});
});

// Echap ferme la fenetre ouverte.
document.addEventListener('keydown', (e) => {
if (e.key !== 'Escape') return;
totpModal?.classList.add('hidden');
if (modal.style.display === 'flex') modal.style.display = 'none';
});
