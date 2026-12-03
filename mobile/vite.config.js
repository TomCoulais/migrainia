import tailwindcss from '@tailwindcss/vite';
import { defineConfig } from 'vite';

// Écran hors-ligne embarqué dans l'APK : src/ → www/ (dossier lu par Capacitor).
export default defineConfig({
    root: 'src',
    base: './',
    plugins: [tailwindcss()],
    build: {
        outDir: '../www',
        emptyOutDir: true,
        target: 'es2020',
    },
    server: { port: 5180 },
});
