@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-2 text-center">
    <h1 class="text-2xl font-semibold text-fg">{{ $title }}</h1>
    <p class="text-sm text-fg-secondary">{{ $description }}</p>
</div>
