/*
 * Migrainia : le seul JavaScript de l'app.
 * Alpine.js est fourni par Livewire : on y déclare juste le chronomètre.
 */

/** "3725" secondes → "01:02:05" */
function formatHms(totalSeconds) {
    const h = Math.floor(totalSeconds / 3600);
    const m = Math.floor((totalSeconds % 3600) / 60);
    const s = totalSeconds % 60;
    return [h, m, s].map((n) => String(n).padStart(2, '0')).join(':');
}

document.addEventListener('alpine:init', () => {
    /**
     * Chronomètre : la durée est TOUJOURS recalculée à partir de l'heure de début
     * (jamais d'incrément local), donc il reste juste après une mise en veille,
     * un verrouillage du téléphone ou une réouverture de l'app.
     *
     * @param {number|null} startedAtMs  début de la migraine (epoch ms, UTC) ou null
     * @param {number} serverNowMs        heure serveur au rendu, pour corriger l'horloge du téléphone
     */
    window.Alpine.data('migraineTimer', (startedAtMs, serverNowMs) => ({
        startedAt: startedAtMs,
        offset: serverNowMs - Date.now(),
        elapsed: 0,
        interval: null,

        init() {
            this.onVisible = () => this.tick();
            document.addEventListener('visibilitychange', this.onVisible);
            window.addEventListener('focus', this.onVisible);
            this.tick();
            if (this.startedAt) {
                this.interval = setInterval(() => this.tick(), 1000);
            }
        },

        destroy() {
            clearInterval(this.interval);
            document.removeEventListener('visibilitychange', this.onVisible);
            window.removeEventListener('focus', this.onVisible);
        },

        tick() {
            this.elapsed = this.startedAt
                ? Math.max(0, Math.floor((Date.now() + this.offset - this.startedAt) / 1000))
                : 0;
        },

        get display() {
            return formatHms(this.elapsed);
        },

        get spoken() {
            const h = Math.floor(this.elapsed / 3600);
            const m = Math.floor((this.elapsed % 3600) / 60);
            return h > 0 ? `${h} heures ${m} minutes` : `${m} minutes`;
        },
    }));
});

/*
 * Actualisation automatique : toutes les 5 s, la page demande au serveur l'empreinte des
 * migraines. Si elle a changé (migraine ajoutée / modifiée / supprimée sur le téléphone ou
 * dans un autre onglet), les écrans Livewire se réaffichent, sans recharger la page.
 * On attend qu'aucune fenêtre (pop-up, éditeur) ne soit ouverte pour ne pas gêner la saisie.
 */
const LIVE_EVERY_MS = 5000;

function startLiveRefresh() {
    if (window.migrainiaLive) return;
    window.migrainiaLive = true;

    let known = null;
    let pending = false;
    let busy = false;

    const url = () => document.querySelector('meta[name="migraines-version-url"]')?.content;
    const dialogOpen = () => document.querySelector('[aria-modal="true"], dialog[open]') !== null;

    async function check() {
        const endpoint = url();
        if (busy || !endpoint || document.visibilityState !== 'visible') return;
        busy = true;
        try {
            const res = await fetch(endpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (!res.ok) return;
            const { version } = await res.json();
            if (known !== null && version !== known) pending = true;
            known = version;
            if (pending && !dialogOpen() && window.Livewire) {
                pending = false;
                window.Livewire.dispatch('migraines-changed');
            }
        } catch {
            // serveur momentanément injoignable : on réessaiera
        } finally {
            busy = false;
        }
    }

    setInterval(check, LIVE_EVERY_MS);
    document.addEventListener('visibilitychange', check);
    check();
}

document.addEventListener('livewire:init', startLiveRefresh);

// PWA : rend l'app installable sur l'écran d'accueil du téléphone.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}
