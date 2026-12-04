<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
<meta name="description" content="Suivi des migraines : chronomètre, calendrier et statistiques." />
<meta name="color-scheme" content="light dark" />
<meta name="theme-color" content="#F6F4F0" media="(prefers-color-scheme: light)" />
<meta name="theme-color" content="#2A2019" media="(prefers-color-scheme: dark)" />
<meta name="apple-mobile-web-app-capable" content="yes" />
<meta name="mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
<meta name="apple-mobile-web-app-title" content="Migrainia" />
<meta name="referrer" content="same-origin" />

<title>{{ isset($title) ? $title.' · Migrainia' : 'Migrainia' }}</title>

<link rel="manifest" href="/manifest.webmanifest" />
<link rel="icon" href="/favicon.svg" type="image/svg+xml" />
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png" />

{{-- Pas de polices externes : aucune requête vers un tiers (RGPD). --}}
@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- Thème transmis par le chrono de l'app Android (?theme=light|dark|system) : même réglage partout. --}}
<script>
    try {
        const url = new URL(location.href);
        const theme = url.searchParams.get('theme');
        if (['light', 'dark', 'system'].includes(theme)) {
            if (theme === 'system') localStorage.removeItem('flux.appearance');
            else localStorage.setItem('flux.appearance', theme);
            url.searchParams.delete('theme');
            history.replaceState(history.state, '', url);
        }
    } catch {}
</script>
@fluxAppearance
