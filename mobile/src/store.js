import { parseCsv, toCsv } from './csv.js';

/** Identifiant unique d'une migraine, généré sur le téléphone. */
export function newUuid() {
    if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();
    // Repli (anciens WebView) : UUID v4 à partir de getRandomValues.
    const b = globalThis.crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

const SYNCED_RETENTION_DAYS = 60;

/**
 * Migraines enregistrées sur le téléphone, persistées dans un fichier CSV.
 * La source de vérité hors-ligne : tout est écrit sur disque AVANT de mettre l'écran à jour.
 *
 * @param {{ read(): Promise<string|null>, write(text: string): Promise<void> }} file
 * @param {() => Date} clock
 */
export class MigraineStore {
    constructor(file, clock = () => new Date()) {
        this.file = file;
        this.clock = clock;
        this.records = [];
        this.queue = Promise.resolve();
    }

    async load() {
        this.records = parseCsv((await this.file.read()) ?? '');
        return this;
    }

    now() {
        return this.clock().toISOString();
    }

    /** Écritures sérialisées : jamais deux écritures du fichier en même temps. */
    persist() {
        const text = toCsv(this.records);
        this.queue = this.queue.then(() => this.file.write(text));
        return this.queue;
    }

    /** Migraines visibles (non supprimées), de la plus récente à la plus ancienne. */
    list() {
        return this.records
            .filter((r) => !r.deleted)
            .sort((a, b) => b.started_at.localeCompare(a.started_at));
    }

    active() {
        return this.records.find((r) => !r.deleted && !r.ended_at) ?? null;
    }

    find(uuid) {
        return this.records.find((r) => r.uuid === uuid) ?? null;
    }

    /** Démarre une migraine ; un double appui renvoie celle déjà en cours. */
    async start() {
        const current = this.active();
        if (current) return current;

        const now = this.now();
        const record = {
            uuid: newUuid(),
            started_at: now,
            ended_at: null,
            intensity: null,
            symptoms: [],
            side: null,
            medication: null,
            notes: null,
            updated_at: now,
            synced_at: null,
            deleted: false,
            sync_error: null,
        };
        this.records.push(record);
        await this.persist();
        return record;
    }

    async stop() {
        const record = this.active();
        if (!record) return null;
        const now = this.now();
        record.ended_at = now < record.started_at ? record.started_at : now;
        record.updated_at = now;
        await this.persist();
        return record;
    }

    /** Annule un démarrage par erreur. */
    async cancel() {
        const record = this.active();
        if (record) await this.remove(record.uuid);
    }

    /** Supprime une migraine (si elle est déjà sur le serveur, on demandera aussi sa suppression là-bas). */
    async remove(uuid) {
        const record = this.find(uuid);
        if (!record) return;
        if (record.synced_at) {
            // Déjà envoyée au serveur : on garde une trace pour demander sa suppression.
            record.deleted = true;
            record.updated_at = this.now();
        } else {
            this.records = this.records.filter((r) => r !== record);
        }
        await this.persist();
    }

    async updateDetails(uuid, details) {
        const record = this.find(uuid);
        if (!record) return null;
        Object.assign(record, {
            intensity: details.intensity ?? null,
            symptoms: details.symptoms ?? [],
            side: details.side || null,
            medication: details.medication?.trim() || null,
            notes: details.notes?.trim() || null,
            updated_at: this.now(),
        });
        await this.persist();
        return record;
    }

    /** Intensité choisie dans la pop-up après l'arrêt (sans toucher au reste). */
    async setIntensity(uuid, intensity) {
        const record = this.find(uuid);
        if (!record) return null;
        record.intensity = intensity;
        record.updated_at = this.now();
        await this.persist();
        return record;
    }

    /** Lignes à envoyer : jamais synchronisées, ou modifiées depuis la dernière synchro. */
    pending() {
        return this.records.filter((r) => !r.synced_at || r.updated_at > r.synced_at);
    }

    /**
     * Applique la réponse du serveur.
     * @param {Map<string, string>} sentVersions uuid → updated_at de la version envoyée
     * @param {{uuid: string, status: string, errors?: object}[]} results
     */
    async applySyncResults(sentVersions, results) {
        for (const result of results) {
            const record = this.find(result.uuid);
            if (!record) continue;

            if (result.status === 'deleted') {
                this.records = this.records.filter((r) => r !== record);
            } else if (result.status === 'created' || result.status === 'updated') {
                // On marque la version ENVOYÉE : une modification faite pendant l'envoi restera en attente.
                record.synced_at = sentVersions.get(record.uuid) ?? record.updated_at;
                record.sync_error = null;
            } else {
                const messages = Object.values(result.errors ?? {}).flat();
                record.sync_error = messages[0] ?? 'Refusée par le serveur';
            }
        }
        this.prune();
        await this.persist();
    }

    /**
     * Applique les changements faits sur un autre appareil (PC…).
     * Une migraine modifiée sur le téléphone et pas encore envoyée garde la version du téléphone :
     * elle sera envoyée juste après.
     * @param {{migraines?: object[], deleted?: string[]}} changes
     * @returns {Promise<number>} nombre de migraines ajoutées, modifiées ou retirées
     */
    async applyServerChanges({ migraines = [], deleted = [] }) {
        const iso = (v) => (v ? new Date(v).toISOString() : null);
        const isPending = (r) => !r.synced_at || r.updated_at > r.synced_at;
        let changed = 0;

        for (const m of migraines) {
            const local = this.find(m.uuid);
            if (local && isPending(local)) continue;
            const version = iso(m.updated_at);
            const fields = {
                uuid: m.uuid,
                started_at: iso(m.started_at),
                ended_at: iso(m.ended_at),
                intensity: m.intensity ?? null,
                symptoms: m.symptoms ?? [],
                side: m.side ?? null,
                medication: m.medication ?? null,
                notes: m.notes ?? null,
                updated_at: version,
                synced_at: version,
                deleted: false,
                sync_error: null,
            };
            if (local) {
                const same = ['started_at', 'ended_at', 'intensity', 'side', 'medication', 'notes'].every((k) => local[k] === fields[k])
                    && local.symptoms.join('|') === fields.symptoms.join('|');
                Object.assign(local, fields);
                if (!same) changed++;
            } else {
                this.records.push(fields);
                changed++;
            }
        }

        for (const uuid of deleted) {
            const local = this.find(uuid);
            if (!local || (isPending(local) && !local.deleted)) continue;
            this.records = this.records.filter((r) => r !== local);
            changed++;
        }

        this.prune();
        await this.persist();
        return changed;
    }

    /** Oublie les migraines synchronisées depuis longtemps (elles restent sur le serveur). */
    prune() {
        const limit = new Date(this.clock().getTime() - SYNCED_RETENTION_DAYS * 86400000).toISOString();
        this.records = this.records.filter(
            (r) => !(r.synced_at && r.updated_at <= r.synced_at && r.ended_at && r.ended_at < limit),
        );
    }

    toCsv() {
        return toCsv(this.records);
    }
}
