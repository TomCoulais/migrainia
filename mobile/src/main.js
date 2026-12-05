/*
 * Migrainia, écran hors-ligne embarqué dans l'APK.
 *
 * - Le chronomètre et la saisie des détails fonctionnent SANS réseau :
 *   tout est écrit dans un fichier CSV privé du téléphone (voir store.js / csv.js).
 * - À la maison, l'app détecte le serveur et lui envoie les migraines en attente (sync.js).
 * - Calendrier, statistiques et réglages sont les pages Laravel du serveur :
 *   accessibles uniquement à la maison.
 */
import { App } from '@capacitor/app';
import { Network } from '@capacitor/network';
import { icon } from './icons.js';
import defaultOptions from './options.default.json';
import { csvFile, http, prefs, shareCsv } from './platform.js';
import { MigraineStore } from './store.js';
import { SyncClient } from './sync.js';

const SYNC_EVERY_MS = 60_000; // synchro complète de secours (hors de la maison notamment)
const LIVE_EVERY_MS = 5_000; // « quelque chose a changé ? » quand on est à la maison

const state = {
    screen: 'chrono', // chrono | details | account
    detailsUuid: null,
    detailsMode: 'after-stop', // after-stop | edit
    sync: { state: 'unknown', lastSync: null }, // unknown | synced | offline | logged-out | error | syncing
    email: null,
    serverUrl: SyncClient.DEFAULT_SERVER,
    options: defaultOptions,
    loginError: null,
    intensityPrompt: false,
};

const store = new MigraineStore(csvFile);
const client = new SyncClient({ http, prefs, store });
const $app = document.getElementById('app');
const $nav = document.getElementById('nav');
const $toast = document.getElementById('toast');
let timerInterval = null;

// ─── Utilitaires d'affichage ────────────────────────────────────────────────

const escape = (value) =>
    String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

const pad = (n) => String(n).padStart(2, '0');

function formatHms(seconds) {
    return `${pad(Math.floor(seconds / 3600))}:${pad(Math.floor((seconds % 3600) / 60))}:${pad(seconds % 60)}`;
}

/** 8040 → "2 h 14", 2700 → "45 min" (identique à App\Support\Duration côté serveur). */
function humanDuration(seconds) {
    if (seconds === null || seconds === undefined) return '—';
    const minutes = Math.floor(seconds / 60);
    if (minutes < 1) return 'moins d’1 min';
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    if (h === 0) return `${minutes} min`;
    return m === 0 ? `${h} h` : `${h} h ${pad(m)}`;
}

const elapsed = (record) => Math.max(0, Math.floor(((record.ended_at ? new Date(record.ended_at) : new Date()) - new Date(record.started_at)) / 1000));
const time = (iso) => new Date(iso).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
const day = (iso) => new Date(iso).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
const isToday = (iso) => new Date(iso).toDateString() === new Date().toDateString();
const capitalize = (text) => text.charAt(0).toUpperCase() + text.slice(1);

/** Valeur pour <input type="datetime-local"> en heure locale. */
function toLocalInput(iso) {
    const d = new Date(iso);
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

const LEVEL_CLASSES = {
    none: 'bg-intensity-none text-on-intensity-none',
    light: 'bg-intensity-light text-on-intensity-light',
    moderate: 'bg-intensity-moderate text-on-intensity-moderate',
    strong: 'bg-intensity-strong text-on-intensity-strong',
    severe: 'bg-intensity-severe text-on-intensity-severe',
};
/** Niveaux du calendrier : mêmes seuils que App\Models\Migraine::levelFor(). */
const LEVELS = [
    { key: 'light', label: 'Légère', values: [0, 1, 2, 3] },
    { key: 'moderate', label: 'Modérée', values: [4, 5, 6] },
    { key: 'strong', label: 'Forte', values: [7, 8] },
    { key: 'severe', label: 'Sévère', values: [9, 10] },
];
const levelLabel = (intensity) => LEVELS.find((l) => l.values.includes(intensity))?.label ?? 'non renseignée';

function level(intensity) {
    if (intensity === null || intensity === undefined) return 'none';
    if (intensity <= 3) return 'light';
    if (intensity <= 6) return 'moderate';
    if (intensity <= 8) return 'strong';
    return 'severe';
}

/**
 * Pop-up de confirmation (remplace confirm() du navigateur).
 * @returns {Promise<boolean>} true si l'utilisateur confirme
 */
let closeConfirm = null;
function confirmDialog({ title, body, confirmLabel = 'Confirmer', cancelLabel = 'Annuler', iconName = 'trash' }) {
    return new Promise((resolve) => {
        document.getElementById('confirm-sheet')?.remove();
        document.body.insertAdjacentHTML(
            'beforeend',
            `<div id="confirm-sheet" class="fixed inset-0 z-50 flex items-end justify-center bg-judge-950/70" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-body">
                <button type="button" data-confirm="false" class="absolute inset-0 cursor-default" aria-hidden="true" tabindex="-1"></button>
                <div class="relative flex w-full max-w-md flex-col gap-5 rounded-t-3xl border-t-2 border-border-strong bg-dialog p-6 pb-safe">
                    <div class="flex items-start gap-4">
                        <span class="flex size-12 shrink-0 items-center justify-center rounded-full bg-surface-elevated text-danger">${icon(iconName)}</span>
                        <div class="flex flex-col gap-1">
                            <h2 id="confirm-title" class="text-xl font-semibold">${escape(title)}</h2>
                            <div id="confirm-body" class="text-sm text-fg-secondary">${body}</div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <button type="button" data-confirm="false" class="min-h-14 rounded-full border border-border-strong bg-surface-elevated text-lg font-semibold text-fg">${escape(cancelLabel)}</button>
                        <button type="button" data-confirm="true" class="min-h-14 rounded-full bg-danger text-lg font-semibold text-on-danger">${escape(confirmLabel)}</button>
                    </div>
                </div>
            </div>`,
        );
        const sheet = document.getElementById('confirm-sheet');
        closeConfirm = (answer) => {
            sheet.remove();
            closeConfirm = null;
            resolve(answer);
        };
        sheet.addEventListener('click', (event) => {
            const button = event.target.closest('[data-confirm]');
            if (button) closeConfirm(button.dataset.confirm === 'true');
        });
        sheet.querySelector('.grid [data-confirm="false"]').focus();
    });
}

/** Résumé d'une migraine pour les pop-ups. */
function migraineSummary(r) {
    return `${escape(capitalize(day(r.started_at)))}, ${time(r.started_at)} → ${r.ended_at ? time(r.ended_at) : 'en cours'} · ${r.intensity !== null ? `${r.intensity}/10` : 'intensité non renseignée'}`;
}

let toastTimeout;
function toast(message) {
    $toast.innerHTML = `<p class="rounded-full bg-fg px-4 py-2 text-sm text-bg shadow-lg">${escape(message)}</p>`;
    clearTimeout(toastTimeout);
    toastTimeout = setTimeout(() => ($toast.innerHTML = ''), 3500);
}

function themeToggle() {
    const dark = document.documentElement.classList.contains('dark');
    return `<button type="button" data-action="toggle-theme" aria-label="${dark ? 'Passer en mode clair' : 'Passer en mode sombre'}"
        class="flex size-11 shrink-0 items-center justify-center rounded-full bg-surface text-fg">${icon(dark ? 'sun' : 'moon', 'size-5')}</button>`;
}

// ─── Statut de synchronisation ──────────────────────────────────────────────

function syncBadge() {
    const pending = store.pending().length;
    const pendingText = pending > 0 ? ` · ${pending} en attente` : '';
    const variants = {
        syncing: ['arrow-path', 'text-fg-secondary', 'Synchronisation…'],
        synced: ['check-circle', 'text-success', pending > 0 ? `À la maison${pendingText}` : 'À la maison · à jour'],
        offline: ['signal-slash', 'text-fg-secondary', `Hors de la maison${pendingText}`],
        'logged-out': ['lock-closed', 'text-warning', `Non connecté${pendingText}`],
        error: ['exclamation-triangle', 'text-warning', `Synchro à réessayer${pendingText}`],
        unknown: ['wifi', 'text-fg-secondary', `Recherche du serveur…${pendingText}`],
    };
    const [iconName, color, label] = variants[state.sync.state] ?? variants.unknown;
    return `<div data-sync-badge><button type="button" data-action="go" data-screen="account"
        class="flex min-h-11 items-center gap-2 rounded-full bg-surface px-4 text-sm text-fg-secondary">
        <span class="${color}">${icon(iconName, 'size-5')}</span>${escape(label)}</button></div>`;
}

const atHome = () => state.sync.state === 'synced';

// ─── Écran : chronomètre ────────────────────────────────────────────────────

function renderChrono() {
    const active = store.active();
    const recent = store.list().filter((r) => r.ended_at).slice(0, 5);

    const controls = active
        ? `<p class="text-fg-secondary">Migraine en cours depuis
                <span class="font-semibold text-fg">${isToday(active.started_at) ? time(active.started_at) : `${day(active.started_at)} ${time(active.started_at)}`}</span></p>
            <div class="flex w-full items-center justify-center gap-4">
                <button type="button" data-action="cancel" aria-label="Annuler (démarré par erreur)"
                    class="flex size-16 shrink-0 items-center justify-center rounded-full bg-surface-elevated text-fg">${icon('arrow-uturn-left')}</button>
                <button type="button" data-action="stop"
                    class="flex min-h-16 flex-1 items-center justify-center gap-3 rounded-full bg-accent px-8 text-2xl font-semibold text-on-accent active:bg-accent-hover">
                    ${icon('stop', 'size-7')} Arrêter</button>
            </div>`
        : `<button type="button" data-action="start"
                class="flex min-h-20 w-full max-w-xs items-center justify-center gap-3 rounded-full bg-accent px-8 text-2xl font-semibold text-on-accent active:bg-accent-hover">
                ${icon('play', 'size-8')} Démarrer</button>
            <p class="max-w-xs text-sm text-fg-muted">Un appui suffit. Fonctionne sans réseau : tout est enregistré sur le téléphone.</p>`;

    const list = recent.length
        ? recent.map(recentItem).join('')
        : `<li class="rounded-2xl bg-surface p-4 text-sm text-fg-secondary">Vos migraines apparaîtront ici après l’arrêt du chrono.</li>`;

    $app.innerHTML = `
        <main class="flex flex-1 flex-col px-6 pb-32">
            <div class="flex items-center justify-between gap-3 pt-4">${syncBadge()}${themeToggle()}</div>

            <section class="flex min-h-[70dvh] flex-col items-center justify-center gap-8 text-center" aria-labelledby="chrono-title">
                <div class="flex flex-col items-center gap-3">
                    <h1 id="chrono-title" class="text-sm font-semibold tracking-[0.2em] text-fg-secondary uppercase">Chronomètre</h1>
                    <p id="timer" class="text-6xl font-light tabular-nums tracking-tight" aria-hidden="true">${formatHms(active ? elapsed(active) : 0)}</p>
                    <p class="text-sm text-fg-secondary">Heures · minutes · secondes</p>
                </div>
                ${controls}
            </section>

            <section aria-labelledby="recent-title" class="flex flex-col gap-3">
                <h2 id="recent-title" class="font-semibold">Sur ce téléphone</h2>
                <ul class="flex flex-col gap-2">${list}</ul>
            </section>
        </main>`;

    startTimer(active);
}

function recentItem(r) {
    const lvl = level(r.intensity);
    const synced = r.synced_at && r.updated_at <= r.synced_at;
    const status = r.sync_error
        ? `<span class="flex items-center gap-1 text-warning">${icon('exclamation-triangle', 'size-4')} ${escape(r.sync_error)}</span>`
        : synced
          ? `<span class="flex items-center gap-1 text-success">${icon('check', 'size-4')} Envoyée au serveur</span>`
          : `<span class="flex items-center gap-1">${icon('clock', 'size-4')} En attente d’envoi</span>`;
    return `<li>
        <button type="button" data-action="edit" data-uuid="${escape(r.uuid)}" class="flex w-full items-center gap-3 rounded-2xl bg-surface p-4 text-left">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-full text-sm font-semibold ${LEVEL_CLASSES[lvl]}">${r.intensity ?? '•'}</span>
            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="font-medium">${escape(capitalize(day(r.started_at)))}</span>
                <span class="text-sm text-fg-secondary">${time(r.started_at)} → ${time(r.ended_at)} · ${humanDuration(elapsed(r))}</span>
                <span class="text-xs text-fg-muted">${status}</span>
            </span>
            <span class="text-fg-muted">${icon('chevron-right', 'size-5')}</span>
        </button></li>`;
}

function startTimer(active) {
    clearInterval(timerInterval);
    if (!active) return;
    // Recalculé depuis l'heure de début à chaque tick : jamais de compteur local.
    timerInterval = setInterval(() => {
        const el = document.getElementById('timer');
        if (el) el.textContent = formatHms(elapsed(active));
    }, 1000);
}

// ─── Écran : détails d'une migraine ─────────────────────────────────────────

function renderDetails() {
    clearInterval(timerInterval);
    const r = store.find(state.detailsUuid);
    if (!r) return go('chrono');
    const edit = state.detailsMode === 'edit';

    const chips = (field, dictionary) =>
        Object.entries(dictionary)
            .map(
                ([key, label]) => `<label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-border-strong px-4 text-sm has-checked:border-accent has-checked:bg-accent has-checked:text-on-accent has-focus-visible:ring-2 has-focus-visible:ring-fg">
                    <input type="checkbox" name="${field}" value="${escape(key)}" class="peer sr-only" ${r[field].includes(key) ? 'checked' : ''} />
                    <span class="hidden peer-checked:block">${icon('check', 'size-4')}</span>${escape(label)}</label>`,
            )
            .join('');

    // Côté touché : un seul choix (left / right / both).
    const sides = Object.entries(state.options.sides ?? defaultOptions.sides)
        .map(
            ([key, label]) => `<label class="flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-2xl border border-border-strong px-2 text-center text-sm font-medium has-checked:border-accent has-checked:bg-accent has-checked:text-on-accent has-focus-visible:ring-2 has-focus-visible:ring-fg">
                <input type="radio" name="side" value="${escape(key)}" class="peer sr-only" ${r.side === key ? 'checked' : ''} />
                <span class="hidden shrink-0 peer-checked:block">${icon('check', 'size-4')}</span>${escape(label)}</label>`,
        )
        .join('');

    const intensity = Array.from({ length: 11 }, (_, v) => `
        <label class="relative flex min-h-12 cursor-pointer items-center justify-center rounded-2xl text-lg font-semibold ${LEVEL_CLASSES[level(v)]} has-checked:ring-4 has-checked:ring-fg has-checked:ring-offset-2 has-checked:ring-offset-bg has-focus-visible:ring-2 has-focus-visible:ring-fg">
            <input type="radio" name="intensity" value="${v}" class="peer sr-only" aria-label="${v} sur 10, ${levelLabel(v).toLowerCase()}" ${r.intensity === v ? 'checked' : ''} />${v}
            <span class="absolute -top-1.5 -right-1.5 hidden rounded-full bg-fg p-0.5 text-bg peer-checked:block">${icon('check', 'size-3')}</span></label>`).join('');

    const header = edit
        ? `<h1 class="text-2xl font-semibold">Modifier la migraine</h1>
           <div class="grid gap-4">
               <label class="grid gap-2 text-sm font-medium">Début
                   <input type="datetime-local" name="started_at" value="${toLocalInput(r.started_at)}" required class="min-h-12 rounded-xl border border-border-strong bg-surface px-3 text-base text-fg" /></label>
               <label class="grid gap-2 text-sm font-medium">Fin
                   <input type="datetime-local" name="ended_at" value="${r.ended_at ? toLocalInput(r.ended_at) : ''}" ${r.ended_at ? 'required' : ''} class="min-h-12 rounded-xl border border-border-strong bg-surface px-3 text-base text-fg" /></label>
               <p id="date-error" class="hidden text-sm text-danger" role="alert"></p>
           </div>`
        : `<div class="rounded-3xl bg-surface p-5">
               <p class="flex items-center gap-2 font-medium text-success">${icon('check-circle', 'size-5')} Migraine enregistrée sur le téléphone</p>
               <p class="mt-1 text-fg-secondary">Durée : <span class="font-semibold text-fg">${humanDuration(elapsed(r))}</span> · ${time(r.started_at)} → ${time(r.ended_at)}</p>
           </div>
           <div>
               <h1 class="text-xl font-semibold">Quelques détails ?</h1>
               <p class="text-sm text-fg-muted">Tout est facultatif.</p>
           </div>`;

    $app.innerHTML = `
        <main class="flex flex-1 flex-col px-6 pb-32">
            <div class="flex justify-end pt-4">${themeToggle()}</div>
            <form id="details-form" class="flex flex-col gap-6 pt-4">
                ${header}
                <fieldset class="flex flex-col gap-3">
                    <legend class="mb-3 font-semibold">Intensité <span class="font-normal text-fg-muted">(0 = aucune douleur, 10 = la pire)</span></legend>
                    <div class="grid grid-cols-6 gap-2">${intensity}
                        <button type="button" data-action="clear-intensity" class="min-h-12 rounded-2xl text-sm text-fg-secondary underline underline-offset-4">Effacer</button>
                    </div>
                </fieldset>
                <fieldset class="flex flex-col gap-3"><legend class="mb-3 font-semibold">Côté touché</legend>
                    <div class="grid grid-cols-3 gap-2">${sides}</div>
                    <button type="button" data-action="clear-side" class="min-h-11 self-start text-sm text-fg-secondary underline underline-offset-4">Effacer</button></fieldset>
                <fieldset class="flex flex-col gap-3"><legend class="mb-3 font-semibold">Symptômes</legend>
                    <div class="flex flex-wrap gap-2">${chips('symptoms', state.options.symptoms)}</div></fieldset>
                <label class="grid gap-2 text-sm font-medium">Traitement pris
                    <input name="medication" maxlength="255" value="${escape(r.medication)}" placeholder="Ex. : almotriptan + kétoprofène"
                        class="min-h-12 rounded-xl border border-border-strong bg-surface px-3 text-base text-fg placeholder:text-fg-muted" /></label>
                <label class="grid gap-2 text-sm font-medium">Note
                    <textarea name="notes" rows="3" maxlength="2000" placeholder="Ce que vous voulez retenir…"
                        class="rounded-xl border border-border-strong bg-surface p-3 text-base text-fg placeholder:text-fg-muted">${escape(r.notes)}</textarea></label>
                <div class="grid grid-cols-2 gap-3">
                    <button type="button" data-action="go" data-screen="chrono" class="min-h-14 rounded-full bg-surface-elevated text-lg font-semibold">${edit ? 'Annuler' : 'Passer'}</button>
                    <button type="submit" class="min-h-14 rounded-full bg-accent text-lg font-semibold text-on-accent active:bg-accent-hover">Enregistrer</button>
                </div>
                ${edit ? `<button type="button" data-action="delete" data-uuid="${escape(r.uuid)}" class="flex min-h-12 items-center justify-center gap-2 rounded-full font-medium text-danger">${icon('trash', 'size-5')} Supprimer cette migraine</button>` : ''}
            </form>
        </main>`;

    document.getElementById('details-form').addEventListener('submit', saveDetails);

    if (state.intensityPrompt) {
        $app.insertAdjacentHTML('beforeend', intensityPrompt(r));
        document.querySelector('#intensity-prompt button')?.focus();
    }
}

/** Pop-up « Quelle était l'intensité ? » : 0-10 groupés par niveau, aux couleurs du calendrier. */
function intensityPrompt(r) {
    const groups = LEVELS.map(
        (l) => `<div class="flex flex-col gap-2">
            <p class="text-sm font-medium text-fg-secondary">${l.label} <span class="text-fg-secondary">(${l.values[0]}-${l.values.at(-1)})</span></p>
            <div class="grid grid-cols-4 gap-2">${l.values
                .map(
                    (v) => `<button type="button" data-action="pick-intensity" data-value="${v}" aria-label="${v} sur 10, ${l.label.toLowerCase()}"
                        class="min-h-14 rounded-2xl text-2xl font-semibold ${LEVEL_CLASSES[l.key]} active:ring-4 active:ring-fg">${v}</button>`,
                )
                .join('')}</div></div>`,
    ).join('');

    return `<div id="intensity-prompt" class="fixed inset-0 z-50 flex items-end justify-center bg-judge-950/70" role="dialog" aria-modal="true" aria-labelledby="intensity-title">
        <div class="flex max-h-[92dvh] w-full max-w-md flex-col gap-5 overflow-y-auto rounded-t-3xl border-t-2 border-border-strong bg-dialog p-6 pb-safe">
            <div class="flex flex-col gap-1">
                <h2 id="intensity-title" class="text-2xl font-semibold">Quelle était l’intensité ?</h2>
                <p class="text-sm text-fg-secondary">Migraine de ${humanDuration(elapsed(r))} enregistrée. 0 = aucune douleur, 10 = la pire.</p>
            </div>
            ${groups}
            <button type="button" data-action="skip-intensity" class="min-h-14 rounded-full border border-border-strong bg-surface-elevated text-lg font-semibold">Plus tard</button>
        </div>
    </div>`;
}

async function saveDetails(event) {
    event.preventDefault();
    const form = new FormData(event.target);
    const record = store.find(state.detailsUuid);
    const intensity = form.get('intensity');
    if (!record) {
        toast('Cette migraine a été supprimée sur un autre appareil.');
        return go('chrono');
    }

    if (state.detailsMode === 'edit') {
        const start = new Date(form.get('started_at'));
        const endValue = form.get('ended_at');
        const end = endValue ? new Date(endValue) : null;
        const error = Number.isNaN(start.getTime())
            ? 'Indiquez le début.'
            : start > new Date()
              ? 'Le début ne peut pas être dans le futur.'
              : record.ended_at && !end
                ? 'Indiquez la fin.'
                : end && end <= start
                  ? 'La fin doit être après le début.'
                  : end && end > new Date(Date.now() + 60_000)
                    ? 'La fin ne peut pas être dans le futur.'
                    : null;
        if (error) {
            const el = document.getElementById('date-error');
            el.textContent = error;
            el.classList.remove('hidden');
            return;
        }
        record.started_at = start.toISOString();
        if (end) record.ended_at = end.toISOString();
    }

    await store.updateDetails(state.detailsUuid, {
        intensity: intensity === null ? null : Number(intensity),
        symptoms: form.getAll('symptoms'),
        side: form.get('side'),
        medication: form.get('medication'),
        notes: form.get('notes'),
    });
    toast(state.detailsMode === 'edit' ? 'Modifications enregistrées.' : 'Détails enregistrés. Prenez soin de vous.');
    go('chrono');
    runSync();
}

// ─── Écran : compte et synchronisation ──────────────────────────────────────

function renderAccount() {
    clearInterval(timerInterval);
    const pending = store.pending().length;
    const errors = store.pending().filter((r) => r.sync_error).length;
    const last = state.sync.lastSync ? new Date(state.sync.lastSync).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' }) : 'jamais';

    const account = state.email
        ? `<div class="flex flex-col gap-3 rounded-2xl bg-surface p-4">
               <p class="text-sm text-fg-secondary">Connecté en tant que <span class="font-semibold text-fg">${escape(state.email)}</span></p>
               <p class="text-sm text-fg-secondary">Dernière synchronisation : <span class="text-fg">${escape(last)}</span></p>
               <p class="text-sm text-fg-secondary">${pending} migraine${pending > 1 ? 's' : ''} en attente d’envoi${errors ? `, dont ${errors} refusée${errors > 1 ? 's' : ''} (voir la liste du chrono)` : ''}</p>
               <button type="button" data-action="sync-now" class="flex min-h-12 items-center justify-center gap-2 rounded-full bg-accent font-semibold text-on-accent">${icon('arrow-path', 'size-5')} Synchroniser maintenant</button>
           </div>`
        : `<form id="login-form" class="flex flex-col gap-4 rounded-2xl bg-surface p-4">
               <p class="text-sm text-fg-secondary">À faire une seule fois, <strong class="text-fg">sur le Wi-Fi de la maison</strong> : utilisez le compte créé sur le serveur Migrainia.</p>
               <label class="grid gap-2 text-sm font-medium">E-mail
                   <input name="email" type="email" autocomplete="email" required class="min-h-12 rounded-xl border border-border-strong bg-bg px-3 text-base text-fg" /></label>
               <label class="grid gap-2 text-sm font-medium">Mot de passe
                   <input name="password" type="password" autocomplete="current-password" required class="min-h-12 rounded-xl border border-border-strong bg-bg px-3 text-base text-fg" /></label>
               ${state.loginError ? `<p class="text-sm text-danger" role="alert">${escape(state.loginError)}</p>` : ''}
               <button type="submit" class="min-h-12 rounded-full bg-accent font-semibold text-on-accent">Se connecter</button>
           </form>`;

    $app.innerHTML = `
        <main class="flex flex-1 flex-col gap-6 px-6 pb-32">
            <header class="flex items-center justify-between gap-4 pt-4">
                <h1 class="text-3xl font-semibold tracking-tight">Synchronisation</h1>${themeToggle()}
            </header>
            ${syncBadge()}
            ${account}

            <details class="rounded-2xl bg-surface p-4 text-sm">
                <summary class="min-h-11 cursor-pointer py-2 font-medium">Adresse du serveur</summary>
                <form id="server-form" class="flex flex-col gap-3 pt-2">
                    <input name="server_url" type="url" required value="${escape(state.serverUrl)}" class="min-h-12 rounded-xl border border-border-strong bg-bg px-3 text-base text-fg" />
                    <p class="text-fg-muted">Serveur joignable uniquement sur le réseau de la maison. À changer si l’adresse évolue.</p>
                    <button type="submit" class="min-h-11 rounded-full bg-surface-elevated font-medium">Enregistrer l’adresse</button>
                </form>
            </details>

            <div class="flex flex-col gap-3 rounded-2xl bg-surface p-4 text-sm text-fg-secondary">
                <p>Les migraines sont enregistrées dans un fichier CSV <strong class="text-fg">privé</strong> de l’application (aucune autre app ne peut le lire), puis envoyées au serveur de la maison. Rien ne passe par Internet.</p>
                <button type="button" data-action="export-csv" class="flex min-h-12 items-center justify-center gap-2 rounded-full bg-surface-elevated font-medium text-fg">${icon('arrow-down-tray', 'size-5')} Exporter le fichier CSV</button>
                ${state.email ? `<button type="button" data-action="logout" class="flex min-h-12 items-center justify-center gap-2 rounded-full font-medium text-danger">${icon('arrow-right-start-on-rectangle', 'size-5')} Déconnecter ce téléphone</button>` : ''}
            </div>

            <p class="text-xs text-fg-muted">Migrainia ne pose aucun diagnostic. En cas de douleur inhabituelle ou intense, consultez un médecin ou appelez le 15.</p>
        </main>`;

    document.getElementById('login-form')?.addEventListener('submit', login);
    document.getElementById('server-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        await client.setServerUrl(new FormData(event.target).get('server_url'));
        state.serverUrl = await client.serverUrl();
        toast('Adresse enregistrée.');
        runSync();
    });
}

async function login(event) {
    event.preventDefault();
    const form = new FormData(event.target);
    const button = event.target.querySelector('button[type=submit]');
    button.disabled = true;
    button.textContent = 'Connexion…';
    const result = await client.login(String(form.get('email')).trim().toLowerCase(), String(form.get('password')));
    state.loginError = result.ok ? null : result.message;
    if (result.ok) {
        state.email = await prefs.get('account_email');
        toast('Téléphone connecté. Synchronisation…');
        await runSync();
    }
    render();
}

// ─── Barre de navigation ────────────────────────────────────────────────────

function renderNav() {
    const tabs = [
        { label: 'Chrono', icon: 'clock', screen: 'chrono' },
        { label: 'Calendrier', icon: 'calendar-days', web: 'calendar' },
        { label: 'Statistiques', icon: 'chart-bar', web: 'stats' },
        { label: 'Réglages', icon: 'cog-6-tooth', web: 'settings.profile' },
    ];
    $nav.innerHTML = `<ul class="mx-auto grid max-w-md grid-cols-4">${tabs
        .map((tab) => {
            const current = tab.screen && state.screen !== 'account';
            const available = !tab.web || atHome();
            return `<li><button type="button" ${tab.web ? `data-action="open-web" data-to="${tab.web}"` : 'data-action="go" data-screen="chrono"'}
                ${current ? 'aria-current="page"' : ''} ${available ? '' : 'aria-disabled="true"'}
                class="flex min-h-16 w-full flex-col items-center justify-center gap-1 pt-2 text-xs font-medium ${current ? 'text-fg' : available ? 'text-fg-secondary' : 'text-fg-muted opacity-60'}">
                <span class="flex h-8 w-14 items-center justify-center rounded-full ${current ? 'bg-accent text-on-accent' : ''}">${icon(current ? `${tab.icon}-solid` : tab.icon, 'size-5')}</span>
                ${tab.label}${available ? '' : '<span class="sr-only"> (disponible à la maison)</span>'}</button></li>`;
        })
        .join('')}</ul>`;
}

async function openWeb(to) {
    if (!atHome()) {
        toast(state.sync.state === 'logged-out' ? 'Connectez ce téléphone d’abord (onglet synchronisation).' : 'Disponible à la maison, quand le serveur est joignable.');
        if (state.sync.state === 'logged-out') go('account');
        return;
    }
    try {
        await runSync(); // le calendrier affichera aussi les dernières migraines
        window.location.href = await client.webSessionUrl(to, localStorage.getItem('migrainia.theme') || 'system');
    } catch {
        toast('Serveur injoignable pour le moment.');
    }
}

// ─── Navigation, rendu, synchro ─────────────────────────────────────────────

function render() {
    if (state.screen === 'details') renderDetails();
    else if (state.screen === 'account') renderAccount();
    else renderChrono();
    renderNav();
}

function go(screen, extra = {}) {
    Object.assign(state, { screen, intensityPrompt: false, ...extra });
    render();
    window.scrollTo(0, 0);
}

async function runSync() {
    if (state.sync.state !== 'synced') {
        state.sync.state = 'syncing';
        refreshBadges();
    }
    const result = await client.sync();
    state.sync = { state: result.state, lastSync: await prefs.get('last_sync') };
    const cached = await prefs.get('options');
    if (cached) state.options = { ...defaultOptions, ...JSON.parse(cached) };
    if (result.state === 'synced' && result.sent > 0) toast(`${result.sent - result.failed} migraine${result.sent - result.failed > 1 ? 's' : ''} envoyée${result.sent - result.failed > 1 ? 's' : ''} au serveur.`);
    refreshBadges();
    return result;
}

/**
 * Actualisation automatique : à la maison, toutes les 5 s, on demande au serveur si une
 * migraine a changé (ajoutée sur le PC…). Si oui, synchro complète et l'écran se met à jour.
 */
let liveBusy = false;
async function liveCheck() {
    if (liveBusy || document.visibilityState !== 'visible' || state.sync.state !== 'synced') return;
    liveBusy = true;
    try {
        const changed = await client.hasRemoteChanges();
        if (changed === null) {
            state.sync.state = 'offline';
            refreshBadges();
        } else if (changed || store.pending().length > 0) {
            await runSync();
        }
    } finally {
        liveBusy = false;
    }
}

/** Met à jour statut et navigation sans toucher aux formulaires en cours de saisie. */
function refreshBadges() {
    if (state.screen === 'chrono') {
        render();
        return;
    }
    document.querySelectorAll('[data-sync-badge]').forEach((el) => (el.outerHTML = syncBadge()));
    renderNav();
}

const actions = {
    async start() {
        await store.start();
        render();
        runSync();
    },
    async stop() {
        const record = await store.stop();
        if (record) go('details', { detailsUuid: record.uuid, detailsMode: 'after-stop', intensityPrompt: true });
        runSync();
    },
    async 'pick-intensity'(el) {
        // Enregistrée tout de suite dans le CSV : rien n'est perdu si l'app est fermée ensuite.
        const value = Number(el.dataset.value);
        await store.setIntensity(state.detailsUuid, value);
        state.intensityPrompt = false;
        renderDetails();
        toast(`Intensité ${value}/10 enregistrée.`);
        runSync();
    },
    'skip-intensity'() {
        state.intensityPrompt = false;
        document.getElementById('intensity-prompt')?.remove();
    },
    async cancel() {
        const ok = await confirmDialog({
            title: 'Annuler cette migraine ?',
            body: 'Le chrono a été démarré par erreur ? La migraine en cours sera supprimée et ne sera pas enregistrée.',
            confirmLabel: 'Oui, annuler',
            cancelLabel: 'Non, continuer',
            iconName: 'arrow-uturn-left',
        });
        if (!ok) return;
        await store.cancel();
        render();
        runSync();
    },
    edit: (el) => go('details', { detailsUuid: el.dataset.uuid, detailsMode: 'edit' }),
    async delete(el) {
        const record = store.find(el.dataset.uuid);
        if (!record) return;
        const ok = await confirmDialog({
            title: 'Supprimer cette migraine ?',
            body: `<p class="font-medium text-fg">${migraineSummary(record)}</p>
                   <p class="mt-1">${record.synced_at ? 'Elle sera aussi supprimée du serveur à la prochaine synchronisation.' : 'Elle n’a pas encore été envoyée au serveur.'} Cette action est définitive.</p>`,
            confirmLabel: 'Supprimer',
        });
        if (!ok) return;
        await store.remove(record.uuid);
        toast('Migraine supprimée.');
        go('chrono');
        runSync();
    },
    go: (el) => go(el.dataset.screen, { loginError: null }),
    'clear-intensity': () => document.querySelectorAll('input[name=intensity]').forEach((i) => (i.checked = false)),
    'clear-side': () => document.querySelectorAll('input[name=side]').forEach((i) => (i.checked = false)),
    'open-web': (el) => openWeb(el.dataset.to),
    'sync-now': async () => {
        const result = await runSync();
        if (result.state === 'offline') toast('Serveur injoignable : êtes-vous sur le Wi-Fi de la maison ?');
        else if (result.state === 'synced' && result.sent === 0) toast('Tout est déjà à jour.');
    },
    'export-csv': async () => {
        try {
            await shareCsv(store.toCsv());
        } catch {
            toast('Export annulé.');
        }
    },
    async logout() {
        const pending = store.pending().length;
        if (
            pending > 0 &&
            !(await confirmDialog({
                title: 'Déconnecter ce téléphone ?',
                body: `${pending} migraine${pending > 1 ? 's ne sont' : ' n’est'} pas encore envoyée${pending > 1 ? 's' : ''} au serveur. ${pending > 1 ? 'Elles resteront sur le téléphone et partiront' : 'Elle restera sur le téléphone et partira'} à la prochaine connexion.`,
                confirmLabel: 'Déconnecter',
                iconName: 'arrow-right-start-on-rectangle',
            }))
        )
            return;
        await client.logout();
        state.email = null;
        state.sync.state = 'logged-out';
        render();
    },
    'toggle-theme': () => {
        const dark = !document.documentElement.classList.contains('dark');
        document.documentElement.classList.toggle('dark', dark);
        localStorage.setItem('migrainia.theme', dark ? 'dark' : 'light');
        render();
    },
};

document.addEventListener('click', (event) => {
    const el = event.target.closest('[data-action]');
    if (!el || !actions[el.dataset.action]) return;
    event.preventDefault();
    actions[el.dataset.action](el);
});

async function boot() {
    await store.load();
    state.email = await prefs.get('account_email');
    state.serverUrl = await client.serverUrl();
    state.sync.lastSync = await prefs.get('last_sync');
    const cached = await prefs.get('options');
    if (cached) state.options = { ...defaultOptions, ...JSON.parse(cached) };
    render();

    runSync();
    setInterval(runSync, SYNC_EVERY_MS);
    setInterval(liveCheck, LIVE_EVERY_MS);

    // Bouton retour Android : ferme la pop-up, puis revient au chrono, puis quitte.
    App.addListener('backButton', () => {
        if (closeConfirm) closeConfirm(false);
        else if (state.intensityPrompt) actions['skip-intensity']();
        else if (state.screen !== 'chrono') go('chrono');
        else App.exitApp();
    });

    // Retour dans l'app (après verrouillage, autre app…) : chrono recalculé + synchro.
    App.addListener('appStateChange', ({ isActive }) => {
        if (!isActive) return;
        if (state.screen === 'chrono') render();
        runSync();
    });
    // Arrivée sur un réseau (ex. Wi-Fi de la maison) : synchro immédiate.
    Network.addListener('networkStatusChange', (status) => {
        if (status.connected) runSync();
        else {
            state.sync.state = 'offline';
            refreshBadges();
        }
    });
}

boot();
