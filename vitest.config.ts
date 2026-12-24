import { defineConfig } from 'vitest/config';

export default defineConfig({
    resolve: {
        alias: {
            '@exora/adapter-core': new URL('./js/adapters/core/src/index.ts', import.meta.url).pathname,
        },
    },
    test: {
        projects: [
            {
                extends: true,
                test: { name: 'client', include: ['js/client/**/*.test.ts'], environment: 'node' },
            },
            {
                // The adapters touch the DOM.
                extends: true,
                test: { name: 'adapters', include: ['js/adapters/**/*.test.ts'], environment: 'happy-dom' },
            },
        ],
    },
});
