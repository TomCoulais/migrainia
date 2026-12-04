<?php

use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        $this->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        tap(Auth::user(), $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}; ?>

<section class="mt-10 space-y-6">
    <div class="relative mb-5">
        <flux:heading>Supprimer mon compte</flux:heading>
        <flux:subheading>Votre compte et toutes vos migraines seront définitivement effacés.</flux:subheading>
    </div>

    <flux:modal.trigger name="confirm-user-deletion">
        {{-- Couleurs de la palette (tokens), pas le rouge vif par défaut de Flux. --}}
        <button type="button" class="flex min-h-12 w-full items-center justify-center gap-2 rounded-full border border-danger px-4 font-medium text-danger hover:bg-surface">
            <flux:icon.trash class="size-5 shrink-0" />
            Supprimer mon compte
        </button>
    </flux:modal.trigger>

    <flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
        <form wire:submit="deleteUser" class="space-y-6">
            <div>
                <flux:heading size="lg">Supprimer votre compte ?</flux:heading>

                <flux:subheading>
                    Toutes vos migraines seront définitivement effacées. Pensez à télécharger vos données avant. Saisissez votre mot de passe pour confirmer.
                </flux:subheading>
            </div>

            <flux:input wire:model="password" id="password" label="{{ __('Password') }}" type="password" name="password" />

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <button type="button" class="min-h-12 rounded-full border border-border-strong bg-surface-elevated px-5 font-medium text-fg">{{ __('Cancel') }}</button>
                </flux:modal.close>

                <button type="submit" class="min-h-12 rounded-full bg-danger px-5 font-semibold text-on-danger">Supprimer mon compte</button>
            </div>
        </form>
    </flux:modal>
</section>
