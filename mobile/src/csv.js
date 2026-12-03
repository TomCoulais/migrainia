/**
 * Lecture / écriture du fichier CSV des migraines enregistrées sur le téléphone.
 *
 * Format : UTF-8 avec BOM (lisible par Excel / LibreOffice), séparateur ",",
 * listes (symptômes, déclencheurs) séparées par "|", dates en ISO 8601 UTC.
 */

export const COLUMNS = [
    'uuid',
    'started_at',
    'ended_at',
    'intensity',
    'symptoms',
    'triggers',
    'medication',
    'notes',
    'updated_at',
    'synced_at',
    'deleted',
    'sync_error',
];

const BOM = '﻿';
const LIST_SEPARATOR = '|';
// Champs libres : on neutralise les formules quand le CSV est ouvert dans un tableur.
const TEXT_FIELDS = new Set(['medication', 'notes', 'sync_error']);
const FORMULA_START = /^[=+\-@\t\r]/;

function encodeField(name, value) {
    if (value === null || value === undefined) return '';
    let text;
    if (Array.isArray(value)) text = value.join(LIST_SEPARATOR);
    else if (typeof value === 'boolean') text = value ? '1' : '';
    else text = String(value);

    if (TEXT_FIELDS.has(name) && FORMULA_START.test(text)) text = `'${text}`;
    if (/[",\r\n]/.test(text) || text !== text.trim()) {
        text = `"${text.replace(/"/g, '""')}"`;
    }
    return text;
}

function decodeField(name, raw) {
    let text = raw;
    if (TEXT_FIELDS.has(name) && text.startsWith("'") && FORMULA_START.test(text.slice(1))) text = text.slice(1);

    switch (name) {
        case 'symptoms':
        case 'triggers':
            return text === '' ? [] : text.split(LIST_SEPARATOR).filter(Boolean);
        case 'intensity':
            return text === '' ? null : Number.parseInt(text, 10);
        case 'deleted':
            return text === '1' || text === 'true';
        default:
            return text === '' ? null : text;
    }
}

/** Découpe un texte CSV en lignes de champs (gère guillemets, virgules et retours à la ligne). */
export function parseRows(text) {
    const rows = [];
    let row = [];
    let field = '';
    let quoted = false;

    for (let i = 0; i < text.length; i++) {
        const c = text[i];
        if (quoted) {
            if (c === '"') {
                if (text[i + 1] === '"') {
                    field += '"';
                    i++;
                } else {
                    quoted = false;
                }
            } else {
                field += c;
            }
        } else if (c === '"') {
            quoted = true;
        } else if (c === ',') {
            row.push(field);
            field = '';
        } else if (c === '\n' || c === '\r') {
            if (c === '\r' && text[i + 1] === '\n') i++;
            row.push(field);
            rows.push(row);
            row = [];
            field = '';
        } else {
            field += c;
        }
    }
    if (field !== '' || row.length > 0) {
        row.push(field);
        rows.push(row);
    }
    return rows.filter((r) => !(r.length === 1 && r[0] === ''));
}

/** @returns {object[]} les migraines du fichier (lignes sans uuid ignorées) */
export function parseCsv(text) {
    if (!text) return [];
    const rows = parseRows(text.startsWith(BOM) ? text.slice(1) : text);
    if (rows.length === 0) return [];

    const header = rows[0].map((h) => h.trim());
    return rows
        .slice(1)
        .map((cells) => {
            const record = {};
            for (const name of COLUMNS) {
                const index = header.indexOf(name);
                record[name] = decodeField(name, index === -1 ? '' : (cells[index] ?? ''));
            }
            return record;
        })
        .filter((r) => r.uuid);
}

/** @param {object[]} records */
export function toCsv(records) {
    const lines = [COLUMNS.join(',')];
    for (const record of records) {
        lines.push(COLUMNS.map((name) => encodeField(name, record[name])).join(','));
    }
    return BOM + lines.join('\r\n') + '\r\n';
}
