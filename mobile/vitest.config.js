import { defineConfig } from 'vitest/config';

// Tests de la logique hors-ligne (CSV, stockage, synchro) : tests/*.test.js
export default defineConfig({
    test: { include: ['tests/**/*.test.js'] },
});
