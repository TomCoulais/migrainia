<a
    {{ $attributes->merge(['class' => 'text-sm font-medium text-fg underline decoration-border-strong underline-offset-4 hover:decoration-fg']) }}
    wire:navigate
>
    {{ $slot }}
</a>
