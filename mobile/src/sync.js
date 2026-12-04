/**
 * Dialogue avec le serveur Migrainia (uniquement joignable sur le réseau de la maison).
 *
 * @param {{
 *   http: (req: {method: string, url: string, headers?: object, data?: any, timeout?: number}) => Promise<{status: number, data: any}>,
 *   prefs: { get(key: string): Promise<string|null>, set(key: string, value: string|null): Promise<void> },
 *   store: import('./store.js').MigraineStore,
 * }} deps
 */
export class SyncClient {
    static DEFAULT_SERVER = 'http://192.168.1.36:8080';

    constructor({ http, prefs, store }) {
        this.http = http;
        this.prefs = prefs;
        this.store = store;
        this.running = null;
    }

    async serverUrl() {
        return ((await this.prefs.get('server_url')) || SyncClient.DEFAULT_SERVER).replace(/\/+$/, '');
    }

    async setServerUrl(url) {
        await this.prefs.set('server_url', url.trim().replace(/\/+$/, '') || null);
        await this.resetPull();
    }

    async token() {
        return this.prefs.get('token');
    }

    async isLoggedIn() {
        return Boolean(await this.token());
    }

    async request(method, path, { data, timeout = 8000, auth = true } = {}) {
        const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
        if (auth) headers.Authorization = `Bearer ${await this.token()}`;
        return this.http({ method, url: (await this.serverUrl()) + path, headers, data, timeout });
    }

    /** Le serveur répond-il ? (route santé de Laravel, délai court) */
    async isReachable() {
        try {
            const res = await this.request('GET', '/up', { timeout: 3000, auth: false });
            return res.status === 200;
        } catch {
            return false;
        }
    }

    /** @returns {Promise<{ok: true} | {ok: false, message: string}>} */
    async login(email, password) {
        try {
            const res = await this.request('POST', '/api/tokens', {
                auth: false,
                data: { email, password, device_name: 'Migrainia Android' },
            });
            if (res.status === 201 && res.data?.token) {
                await this.prefs.set('token', res.data.token);
                await this.resetPull();
                await this.prefs.set('account_email', email);
                return { ok: true };
            }
            if (res.status === 422) return { ok: false, message: 'E-mail ou mot de passe incorrect.' };
            if (res.status === 429) return { ok: false, message: 'Trop d’essais, réessayez dans une minute.' };
            return { ok: false, message: `Le serveur a répondu ${res.status}.` };
        } catch {
            return { ok: false, message: 'Serveur injoignable : êtes-vous sur le Wi-Fi de la maison ?' };
        }
    }

    async logout() {
        try {
            await this.request('DELETE', '/api/tokens/current', { timeout: 3000 });
        } catch {
            // hors-ligne : le token sera simplement oublié sur le téléphone
        }
        await this.prefs.set('token', null);
        await this.prefs.set('account_email', null);
        await this.resetPull();
    }

    /** Nouveau compte ou nouveau serveur : tout re-télécharger à la prochaine synchro. */
    async resetPull() {
        await this.prefs.set('pull_cursor', null);
        await this.prefs.set('server_version', null);
    }

    /**
     * Envoie les migraines en attente. Ne lance jamais deux synchros en parallèle.
     * @returns {Promise<{state: 'synced'|'offline'|'logged-out'|'error', sent?: number, failed?: number}>}
     */
    sync() {
        this.running ??= this.doSync().finally(() => {
            this.running = null;
        });
        return this.running;
    }

    async doSync() {
        if (!(await this.isLoggedIn())) return { state: 'logged-out' };
        if (!(await this.isReachable())) return { state: 'offline' };

        const pending = this.store.pending();
        const sentVersions = new Map(pending.map((r) => [r.uuid, r.updated_at]));

        try {
            if (pending.length > 0) {
                const payload = pending.map((r) =>
                    r.deleted
                        ? { uuid: r.uuid, deleted: true }
                        : {
                              uuid: r.uuid,
                              started_at: r.started_at,
                              ended_at: r.ended_at,
                              intensity: r.intensity,
                              symptoms: r.symptoms,
                              side: r.side,
                              medication: r.medication,
                              notes: r.notes,
                          },
                );
                const res = await this.request('POST', '/api/sync', { data: { migraines: payload }, timeout: 15000 });
                if (res.status === 401) {
                    await this.prefs.set('token', null);
                    return { state: 'logged-out' };
                }
                if (res.status !== 200) return { state: 'error' };
                await this.store.applySyncResults(sentVersions, res.data.results);
            }

            // Puis on récupère ce qui a changé ailleurs (migraine ajoutée / modifiée / supprimée sur le PC).
            const received = await this.pull();
            if (received === null) return { state: 'error' };

            await this.refreshOptions();
            await this.prefs.set('last_sync', new Date().toISOString());

            const failed = this.store.pending().filter((r) => r.sync_error).length;
            return { state: 'synced', sent: pending.length, failed, received };
        } catch {
            return { state: 'error' };
        }
    }

    /** @returns {Promise<number|null>} nombre de migraines mises à jour sur le téléphone, null si échec */
    async pull() {
        const since = await this.prefs.get('pull_cursor');
        const res = await this.request('GET', `/api/sync/changes${since ? `?since=${encodeURIComponent(since)}` : ''}`, { timeout: 15000 });
        if (res.status !== 200 || !Array.isArray(res.data?.migraines)) return null;
        const received = await this.store.applyServerChanges(res.data);
        await this.prefs.set('pull_cursor', res.data.cursor);
        await this.prefs.set('server_version', res.data.version);
        return received;
    }

    /**
     * Petite question posée toutes les 5 s : quelque chose a-t-il changé sur le serveur ?
     * @returns {Promise<boolean|null>} null si le serveur ne répond pas (hors de la maison)
     */
    async hasRemoteChanges() {
        try {
            const res = await this.request('GET', '/api/sync/version', { timeout: 2500 });
            if (res.status === 401) return true; // la synchro constatera la déconnexion
            if (res.status !== 200) return null;
            return res.data?.version !== (await this.prefs.get('server_version'));
        } catch {
            return null;
        }
    }

    /** Met à jour les listes de symptômes / côtés depuis le serveur. */
    async refreshOptions() {
        try {
            const res = await this.request('GET', '/api/options', { timeout: 5000 });
            if (res.status === 200 && res.data?.symptoms) await this.prefs.set('options', JSON.stringify(res.data));
        } catch {
            // on garde la copie en cache
        }
    }

    /** URL signée (1 min) qui ouvre une page web du serveur déjà connectée. */
    /** @param {'light'|'dark'|'system'} [theme] thème du chrono, appliqué aussi aux pages du serveur */
    async webSessionUrl(to, theme) {
        const res = await this.request('POST', '/api/app/web-session', { data: { to, theme }, timeout: 5000 });
        if (res.status !== 200 || !res.data?.url) throw new Error(`web-session ${res.status}`);
        return res.data.url;
    }
}
