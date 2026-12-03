@props(['title'])

<header class="flex items-center justify-between gap-4 pt-4 pb-6">
    <h1 class="text-3xl font-semibold tracking-tight">{{ $title }}</h1>
    <x-theme-toggle />
</header>
