import { defineConfig } from 'vitest/config';

export default defineConfig({
    resolve: {
        alias: {
            '@exora/adapter-core': new URL('./js/adapters/core/src/index.ts', import.meta.url).pathname,
        },
    },
    test: {
        include: ['js/**/*.test.ts'],
        environment: 'node',
        environmentMatchGlobs: [['js/adapters/**/*.test.ts', 'happy-dom']],
    },
});
