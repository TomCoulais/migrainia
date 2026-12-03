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

// PWA : rend l'app installable sur l'écran d'accueil du téléphone.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}
