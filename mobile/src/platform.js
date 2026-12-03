/**
 * Accès au téléphone via Capacitor : fichier CSV, préférences, réseau HTTP.
 * Isolé ici pour que store.js / sync.js restent testables sans téléphone.
 */
import { CapacitorHttp } from '@capacitor/core';
import { Directory, Encoding, Filesystem } from '@capacitor/filesystem';
import { Preferences } from '@capacitor/preferences';

export const CSV_FILE = 'migraines.csv';

/**
 * Fichier CSV dans le stockage PRIVÉ de l'app (illisible par les autres apps).
 * Écriture atomique : fichier temporaire puis renommage, pour ne jamais corrompre
 * le CSV si le téléphone s'éteint pendant l'écriture.
 */
export const csvFile = {
    async read() {
        try {
            const { data } = await Filesystem.readFile({ path: CSV_FILE, directory: Directory.Data, encoding: Encoding.UTF8 });
            return typeof data === 'string' ? data : await data.text();
        } catch {
            return null; // premier lancement : pas encore de fichier
        }
    },
    async write(text) {
        const tmp = `${CSV_FILE}.tmp`;
        await Filesystem.writeFile({ path: tmp, directory: Directory.Data, encoding: Encoding.UTF8, data: text });
        await Filesystem.rename({ from: tmp, to: CSV_FILE, directory: Directory.Data, toDirectory: Directory.Data });
    },
};

export const prefs = {
    async get(key) {
        return (await Preferences.get({ key })).value;
    },
    async set(key, value) {
        if (value === null || value === undefined) await Preferences.remove({ key });
        else await Preferences.set({ key, value });
    },
};

/** HTTP natif (pas de CORS, http autorisé uniquement vers le serveur de la maison). */
export async function http({ method, url, headers, data, timeout = 8000 }) {
    const res = await CapacitorHttp.request({
        method,
        url,
        headers,
        data,
        connectTimeout: timeout,
        readTimeout: timeout,
    });
    return { status: res.status, data: res.data };
}

/** Copie du CSV dans le cache puis partage (Drive, mail, Fichiers…). */
export async function shareCsv(text) {
    const { Share } = await import('@capacitor/share');
    const name = `migrainia-${new Date().toISOString().slice(0, 10)}.csv`;
    const { uri } = await Filesystem.writeFile({ path: name, directory: Directory.Cache, encoding: Encoding.UTF8, data: text });
    await Share.share({ title: 'Mes migraines (CSV)', files: [uri] });
}
