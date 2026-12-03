@props(['title'])

<header class="flex items-center justify-between gap-4 pt-4 pb-6 lg:pt-2 lg:pb-8">
    <h1 class="text-3xl font-semibold tracking-tight lg:text-4xl">{{ $title }}</h1>
    {{-- Sur PC, la bascule clair/sombre est dans la navigation latérale. --}}
    <x-theme-toggle class="lg:hidden" />
</header>
