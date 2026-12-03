{{--
    Pop-up de confirmation (remplace la boîte native du navigateur).
    Usage :
    <x-confirm-sheet title="Supprimer cette migraine ?" confirm="Supprimer" confirm-action="delete" cancel-action="cancelDelete">
        Texte / résumé de ce qui sera supprimé
    </x-confirm-sheet>
--}}
@props([
    'title',
    'confirm' => 'Confirmer',
    'cancel' => 'Annuler',
    'confirmAction',
    'cancelAction',
    'icon' => 'trash',
])

<div
    class="fixed inset-0 z-50 flex items-end justify-center bg-judge-950/70 lg:items-center lg:p-6"
    role="alertdialog"
    aria-modal="true"
    aria-labelledby="confirm-title"
    aria-describedby="confirm-body"
    x-data
    x-init="$nextTick(() => $el.querySelector('[data-cancel]')?.focus())"
    x-on:keydown.escape.window="$wire.{{ $cancelAction }}()"
    wire:key="confirm-{{ $confirmAction }}"
>
    {{-- Toucher le fond = annuler --}}
    <button type="button" class="absolute inset-0 cursor-default" wire:click="{{ $cancelAction }}" aria-hidden="true" tabindex="-1"></button>

    <div class="relative flex w-full max-w-md flex-col gap-5 rounded-t-3xl border-t-2 border-border-strong bg-dialog p-6 pb-safe lg:rounded-3xl lg:border-2 lg:pb-6">
        <div class="flex items-start gap-4">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-full bg-surface-elevated text-danger">
                <flux:icon :name="$icon" class="size-6" />
            </span>
            <div class="flex flex-col gap-1">
                <h2 id="confirm-title" class="text-xl font-semibold">{{ $title }}</h2>
                <div id="confirm-body" class="text-sm text-fg-secondary">{{ $slot }}</div>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <button type="button" data-cancel wire:click="{{ $cancelAction }}" class="min-h-14 rounded-full border border-border-strong bg-surface-elevated text-lg font-semibold text-fg">
                {{ $cancel }}
            </button>
            <button type="button" wire:click="{{ $confirmAction }}" wire:loading.attr="disabled" class="min-h-14 rounded-full bg-danger text-lg font-semibold text-on-danger disabled:opacity-60">
                {{ $confirm }}
            </button>
        </div>
    </div>
</div>
