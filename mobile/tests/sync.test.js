import { beforeEach, describe, expect, it } from 'vitest';
import { MigraineStore } from '../src/store.js';
import { SyncClient } from '../src/sync.js';

function memoryPrefs(initial = {}) {
    const data = { ...initial };
    return { data, async get(k) { return data[k] ?? null; }, async set(k, v) { if (v === null) delete data[k]; else data[k] = v; } };
}

/** Faux serveur : enregistre les requêtes, répond selon la route. */
function fakeServer({ reachable = true, onSync, changes = { migraines: [], deleted: [] }, version = 'V1' } = {}) {
    const calls = [];
    const http = async (req) => {
        calls.push(req);
        if (!reachable) throw new Error('network');
        const path = new URL(req.url).pathname;
        if (path === '/up') return { status: 200, data: '' };
        if (path === '/api/tokens') return req.data.password === 'ok' ? { status: 201, data: { token: 'T' } } : { status: 422, data: {} };
        if (path === '/api/options') return { status: 200, data: { symptoms: { aura: 'Aura' }, sides: { left: 'Côté gauche' } } };
        if (path === '/api/sync/version') return { status: 200, data: { version } };
        if (path === '/api/sync/changes') return { status: 200, data: { ...changes, cursor: '2026-12-04T10:00:00Z', version } };
        if (path === '/api/sync') return { status: 200, data: { results: onSync ? onSync(req.data.migraines) : req.data.migraines.map((m) => ({ uuid: m.uuid, status: 'created' })) } };
        return { status: 404, data: {} };
    };
    return { http, calls };
}

const memoryFile = () => ({ text: null, async read() { return this.text; }, async write(t) { this.text = t; } });

describe('SyncClient', () => {
    let store;
    beforeEach(async () => {
        store = await new MigraineStore(memoryFile()).load();
    });

    it('does nothing until logged in', async () => {
        const { http, calls } = fakeServer();
        const client = new SyncClient({ http, prefs: memoryPrefs(), store });
        expect(await client.sync()).toEqual({ state: 'logged-out' });
        expect(calls).toHaveLength(0);
    });

    it('stays offline away from home and keeps everything pending', async () => {
        await store.start();
        const { http } = fakeServer({ reachable: false });
        const client = new SyncClient({ http, prefs: memoryPrefs({ token: 'T' }), store });

        expect(await client.sync()).toEqual({ state: 'offline' });
        expect(store.pending()).toHaveLength(1);
    });

    it('logs in and stores the token', async () => {
        const prefs = memoryPrefs();
        const client = new SyncClient({ http: fakeServer().http, prefs, store });
        expect((await client.login('a@b.fr', 'mauvais')).ok).toBe(false);
        expect(await client.login('a@b.fr', 'ok')).toEqual({ ok: true });
        expect(prefs.data.token).toBe('T');
    });

    it('sends pending migraines with the token and marks them synced', async () => {
        const m = await store.start();
        await store.stop();
        const { http, calls } = fakeServer();
        const prefs = memoryPrefs({ token: 'T' });
        const client = new SyncClient({ http, prefs, store });

        const result = await client.sync();

        expect(result).toEqual({ state: 'synced', sent: 1, failed: 0, received: 0 });
        const syncCall = calls.find((c) => c.url.endsWith('/api/sync'));
        expect(syncCall.headers.Authorization).toBe('Bearer T');
        expect(syncCall.url).toBe('http://192.168.1.36:8080/api/sync');
        expect(syncCall.data.migraines[0]).toMatchObject({ uuid: m.uuid, started_at: m.started_at });
        expect(store.pending()).toHaveLength(0);
        expect(JSON.parse(prefs.data.options).symptoms.aura).toBe('Aura');
    });

    it('forgets an expired token', async () => {
        await store.start();
        const prefs = memoryPrefs({ token: 'old' });
        const http = async (req) => (req.url.endsWith('/up') ? { status: 200 } : { status: 401, data: {} });
        expect(await new SyncClient({ http, prefs, store }).sync()).toEqual({ state: 'logged-out' });
        expect(prefs.data.token).toBeUndefined();
        expect(store.pending()).toHaveLength(1);
    });

    it('never runs two syncs at the same time', async () => {
        await store.start();
        const { http, calls } = fakeServer();
        const client = new SyncClient({ http, prefs: memoryPrefs({ token: 'T' }), store });
        await Promise.all([client.sync(), client.sync(), client.sync()]);
        expect(calls.filter((c) => c.url.endsWith('/api/sync'))).toHaveLength(1);
    });

    it('uses a custom server address', async () => {
        const { http, calls } = fakeServer();
        const client = new SyncClient({ http, prefs: memoryPrefs({ token: 'T' }), store });
        await client.setServerUrl('https://migrainia.exemple.fr/');
        await client.isReachable();
        expect(calls[0].url).toBe('https://migrainia.exemple.fr/up');
    });

    it('downloads migraines added on the PC and remembers where it stopped', async () => {
        const changes = { migraines: [{ uuid: 'pc-1', started_at: '2026-12-04T08:00:00Z', ended_at: null, intensity: null, symptoms: [], side: 'left', medication: null, notes: null, updated_at: '2026-12-04T08:00:01Z' }], deleted: [] };
        const { http, calls } = fakeServer({ changes });
        const prefs = memoryPrefs({ token: 'T' });
        const client = new SyncClient({ http, prefs, store });

        expect(await client.sync()).toMatchObject({ state: 'synced', received: 1 });
        expect(store.active()).toMatchObject({ uuid: 'pc-1', side: 'left' });
        expect(store.pending()).toHaveLength(0);
        expect(prefs.data.pull_cursor).toBe('2026-12-04T10:00:00Z');

        await client.sync();
        expect(calls.filter((c) => c.url.includes('/api/sync/changes')).at(-1).url).toContain('since=2026-12-04T10%3A00%3A00Z');
    });

    it('asks every few seconds whether something changed on the server', async () => {
        const prefs = memoryPrefs({ token: 'T' });
        const client = new SyncClient({ http: fakeServer({ version: 'V2' }).http, prefs, store });
        expect(await client.hasRemoteChanges()).toBe(true);
        await client.sync();
        expect(await client.hasRemoteChanges()).toBe(false);

        const away = new SyncClient({ http: fakeServer({ reachable: false }).http, prefs, store });
        expect(await away.hasRemoteChanges()).toBeNull();
    });
});
