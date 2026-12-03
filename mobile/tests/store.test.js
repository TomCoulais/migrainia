import { beforeEach, describe, expect, it } from 'vitest';
import { MigraineStore } from '../src/store.js';

function memoryFile(initial = null) {
    return {
        text: initial,
        writes: 0,
        async read() { return this.text; },
        async write(text) { this.text = text; this.writes++; },
    };
}

let time;
const clock = () => new Date(time);
const at = (iso) => { time = new Date(iso).getTime(); };

describe('MigraineStore', () => {
    let file, store;

    beforeEach(async () => {
        at('2026-12-03T08:00:00Z');
        file = memoryFile();
        store = await new MigraineStore(file, clock).load();
    });

    it('persists the start immediately, before anything else', async () => {
        const m = await store.start();
        expect(file.writes).toBe(1);

        const reloaded = await new MigraineStore(file, clock).load();
        expect(reloaded.active().uuid).toBe(m.uuid);
        expect(reloaded.active().started_at).toBe('2026-12-03T08:00:00.000Z');
    });

    it('keeps a single running migraine on double tap', async () => {
        const a = await store.start();
        const b = await store.start();
        expect(b.uuid).toBe(a.uuid);
        expect(store.list()).toHaveLength(1);
    });

    it('stops and stores details', async () => {
        const m = await store.start();
        at('2026-12-03T10:30:00Z');
        await store.stop();
        await store.updateDetails(m.uuid, { intensity: 6, symptoms: ['aura'], side: 'right', medication: '  ', notes: ' ok ' });

        const saved = (await new MigraineStore(file, clock).load()).find(m.uuid);
        expect(saved).toMatchObject({ ended_at: '2026-12-03T10:30:00.000Z', intensity: 6, symptoms: ['aura'], side: 'right', medication: null, notes: 'ok' });
        expect(store.active()).toBeNull();
    });

    it('saves the intensity picked in the pop-up right away, keeping other details', async () => {
        const m = await store.start();
        await store.stop();
        await store.updateDetails(m.uuid, { symptoms: ['aura'] });
        at('2026-12-03T08:00:10Z');
        await store.setIntensity(m.uuid, 9);

        const saved = (await new MigraineStore(file, clock).load()).find(m.uuid);
        expect(saved).toMatchObject({ intensity: 9, symptoms: ['aura'], updated_at: '2026-12-03T08:00:10.000Z' });
    });

    it('lists what must be sent, then only what changed afterwards', async () => {
        const m = await store.start();
        at('2026-12-03T09:00:00Z');
        await store.stop();
        expect(store.pending()).toHaveLength(1);

        const sent = new Map([[m.uuid, m.updated_at]]);
        await store.applySyncResults(sent, [{ uuid: m.uuid, status: 'created', id: 1 }]);
        expect(store.pending()).toHaveLength(0);

        at('2026-12-03T09:05:00Z');
        await store.updateDetails(m.uuid, { intensity: 3 });
        expect(store.pending()).toHaveLength(1);
    });

    it('keeps an edit made during the upload pending', async () => {
        const m = await store.start();
        await store.stop();
        const sent = new Map([[m.uuid, m.updated_at]]);

        at('2026-12-03T08:00:05Z'); // modifié pendant l'envoi
        await store.updateDetails(m.uuid, { intensity: 8 });
        await store.applySyncResults(sent, [{ uuid: m.uuid, status: 'updated' }]);

        expect(store.pending().map((r) => r.uuid)).toEqual([m.uuid]);
    });

    it('keeps refused rows with the reason, to retry later', async () => {
        const m = await store.start();
        await store.applySyncResults(new Map(), [{ uuid: m.uuid, status: 'conflict', errors: { ended_at: ['Une autre migraine est déjà en cours sur le serveur.'] } }]);
        expect(store.find(m.uuid).sync_error).toContain('déjà en cours');
        expect(store.pending()).toHaveLength(1);
    });

    it('cancels a local start without trace, but asks the server to delete a synced one', async () => {
        await store.start();
        await store.cancel();
        expect(store.records).toHaveLength(0);

        const m = await store.start();
        await store.applySyncResults(new Map([[m.uuid, m.updated_at]]), [{ uuid: m.uuid, status: 'created' }]);
        at('2026-12-03T08:01:00Z');
        await store.cancel();
        expect(store.list()).toHaveLength(0);
        expect(store.pending()[0]).toMatchObject({ uuid: m.uuid, deleted: true });

        await store.applySyncResults(new Map(), [{ uuid: m.uuid, status: 'deleted' }]);
        expect(store.records).toHaveLength(0);
    });

    it('removes a finished migraine, locally or on the server too', async () => {
        const local = await store.start();
        await store.stop();
        await store.remove(local.uuid);
        expect(store.find(local.uuid)).toBeNull();

        const synced = await store.start();
        await store.stop();
        await store.applySyncResults(new Map([[synced.uuid, synced.updated_at]]), [{ uuid: synced.uuid, status: 'created' }]);
        at('2026-12-03T08:02:00Z');
        await store.remove(synced.uuid);
        expect(store.list()).toHaveLength(0);
        expect(store.pending()).toEqual([expect.objectContaining({ uuid: synced.uuid, deleted: true })]);
    });

    it('forgets old synced migraines but never unsynced ones', async () => {
        at('2026-08-01T08:00:00Z');
        const old = await store.start();
        await store.stop();
        const oldUnsynced = await store.start();
        await store.stop();

        at('2026-12-03T08:00:00Z');
        await store.applySyncResults(new Map([[old.uuid, old.updated_at]]), [{ uuid: old.uuid, status: 'created' }]);

        expect(store.find(old.uuid)).toBeNull();
        expect(store.find(oldUnsynced.uuid)).not.toBeNull();
    });

    describe('changes made on another device', () => {
        const server = (o = {}) => ({ uuid: 'pc-1', started_at: '2026-12-03T08:00:00Z', ended_at: '2026-12-03T09:00:00Z', intensity: 4, symptoms: ['aura'], side: 'right', medication: null, notes: null, updated_at: '2026-12-03T09:00:05Z', ...o });

        it('adds and updates migraines from the server without marking them pending', async () => {
            expect(await store.applyServerChanges({ migraines: [server()] })).toBe(1);
            expect(store.find('pc-1')).toMatchObject({ intensity: 4, side: 'right', started_at: '2026-12-03T08:00:00.000Z' });
            expect(store.pending()).toHaveLength(0);

            expect(await store.applyServerChanges({ migraines: [server()] })).toBe(0);
            expect(await store.applyServerChanges({ migraines: [server({ intensity: 7, updated_at: '2026-12-03T09:10:00Z' })] })).toBe(1);
            expect(store.find('pc-1').intensity).toBe(7);
        });

        it('keeps a local change that was not sent yet', async () => {
            const m = await store.start();
            await store.applyServerChanges({ migraines: [server({ uuid: m.uuid, ended_at: '2026-12-03T11:00:00Z' })] });
            expect(store.find(m.uuid).ended_at).toBeNull();
        });

        it('removes migraines deleted elsewhere', async () => {
            await store.applyServerChanges({ migraines: [server()] });
            expect(await store.applyServerChanges({ deleted: ['pc-1', 'unknown'] })).toBe(1);
            expect(store.find('pc-1')).toBeNull();
        });
    });
});
