<?php

use Livewire\Volt\Component;

new class extends Component {
    //
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-settings.layout heading="Mes données" subheading="Vos données de santé vous appartiennent">
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-3 rounded-2xl bg-surface p-4 text-sm text-fg-secondary">
                <p>Vos migraines ne sont utilisées que pour vous afficher votre suivi. Aucun outil de mesure d’audience ni service tiers n’y a accès, et elles ne sont jamais revendues.</p>
                <p>Migrainia ne pose aucun diagnostic. En cas de douleur inhabituelle, très intense ou accompagnée d’autres signes, contactez un médecin ou le 15.</p>
            </div>

            <a href="{{ route('export.data') }}" class="flex min-h-12 items-center justify-center gap-2 rounded-full bg-surface-elevated px-4 text-center text-sm font-medium text-fg hover:bg-surface">
                <flux:icon.arrow-down-tray class="size-5 shrink-0" />
                Télécharger mes données (JSON)
            </a>
            <a href="{{ route('export.pdf') }}" class="flex min-h-12 items-center justify-center gap-2 rounded-full bg-surface-elevated px-4 text-center text-sm font-medium text-fg hover:bg-surface">
                <flux:icon.document-arrow-down class="size-5 shrink-0" />
                Rapport PDF des 3 derniers mois
            </a>
        </div>

        <livewire:settings.delete-user-form />
    </x-settings.layout>
</section>
