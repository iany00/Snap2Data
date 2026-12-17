import { defineConfig } from 'vitest/config';

// Unit tests for the page logic (resources/js/**/*.test.ts). The Laravel Vite
// plugin is left out: tests import plain TypeScript, not the built app.
export default defineConfig({
    test: {
        include: ['resources/js/**/*.test.ts'],
        environment: 'node',
    },
});
