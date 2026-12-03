import { describe, expect, it } from 'vitest';
import { COLUMNS, parseCsv, toCsv } from '../src/csv.js';

const record = (overrides = {}) => ({
    uuid: '7f1c2a8e-0b1d-4c55-9a3e-2b6f3c1d9e00',
    started_at: '2026-12-03T08:15:00.000Z',
    ended_at: '2026-12-03T11:40:00.000Z',
    intensity: 7,
    symptoms: ['nausea', 'aura'],
    side: 'left',
    medication: 'Ibuprofène 400 mg',
    notes: null,
    updated_at: '2026-12-03T11:41:00.000Z',
    synced_at: null,
    deleted: false,
    sync_error: null,
    ...overrides,
});

describe('csv', () => {
    it('round-trips records', () => {
        const records = [record(), record({ uuid: 'b', ended_at: null, intensity: null, symptoms: [], side: null, medication: null })];
        expect(parseCsv(toCsv(records))).toEqual(records);
    });

    it('writes a header and a UTF-8 BOM for spreadsheets', () => {
        const text = toCsv([record()]);
        expect(text.startsWith('﻿' + COLUMNS.join(','))).toBe(true);
    });

    it('keeps commas, quotes, accents and line breaks in notes', () => {
        const notes = 'Réveil, puis "coup de barre"\nau travail';
        expect(parseCsv(toCsv([record({ notes })]))[0].notes).toBe(notes);
    });

    it('neutralises spreadsheet formulas but restores the text', () => {
        const text = toCsv([record({ notes: '=HYPERLINK("x")' })]);
        expect(text).toContain(`"'=HYPERLINK(""x"")"`);
        expect(parseCsv(text)[0].notes).toBe('=HYPERLINK("x")');
    });

    it('tolerates an empty or missing file and unknown columns order', () => {
        expect(parseCsv('')).toEqual([]);
        expect(parseCsv(null)).toEqual([]);
        const reordered = 'started_at,uuid\r\n2026-12-01T10:00:00.000Z,abc\r\n';
        expect(parseCsv(reordered)[0]).toMatchObject({ uuid: 'abc', started_at: '2026-12-01T10:00:00.000Z', symptoms: [] });
    });

    it('reads a file written by the previous version (triggers column, no side)', () => {
        const old = '\uFEFFuuid,started_at,ended_at,intensity,symptoms,triggers,medication,notes,updated_at,synced_at,deleted,sync_error\r\n'
            + 'a,2026-12-03T08:15:00.000Z,,5,aura,stress,,,2026-12-03T08:15:00.000Z,,,\r\n';
        const [r] = parseCsv(old);
        expect(r).toMatchObject({ uuid: 'a', intensity: 5, symptoms: ['aura'], side: null });
        expect(r).not.toHaveProperty('triggers');
    });
});
