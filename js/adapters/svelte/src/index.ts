import { createAdapter, type AdapterCore, type AdapterOptions, type PagePayload } from '@exora/adapter-core';

export type { PagePayload } from '@exora/adapter-core';
export { createAdapter, readPagePayload, parsePagePayload, PAGE_SCRIPT_ID } from '@exora/adapter-core';

export type SvelteComponent = new (options: { target: Element; props: Record<string, unknown> }) => unknown;

export interface SvelteAdapterOptions {
    /** Map of component name => Svelte component constructor. */
    components: Record<string, SvelteComponent>;
    root?: Element | null;
    fetch?: typeof fetch;
    onNavigate?: (page: PagePayload) => void;
}

/**
 * Create an Exora adapter for Svelte. Each render instantiates the component
 * with `new Component({ target, props })`; the previous instance is destroyed
 * when it exposes `$destroy()`.
 */
export function createSvelteAdapter(options: SvelteAdapterOptions): AdapterCore<SvelteComponent> {
    let instance: { $destroy?: () => void } | null = null;

    const adapterOptions: AdapterOptions<SvelteComponent> = {
        resolve: (name: string) => {
            const component = options.components[name];

            if (!component) {
                throw new Error(`Exora Svelte adapter: component [${name}] is not registered.`);
            }

            return component;
        },
        render: (component, props, root) => {
            instance?.$destroy?.();
            instance = new component({ target: root, props }) as { $destroy?: () => void };
        },
        root: options.root,
        fetch: options.fetch,
        onNavigate: options.onNavigate,
    };

    return createAdapter(adapterOptions);
}
