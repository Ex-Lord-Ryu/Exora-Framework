import { createAdapter, type AdapterCore, type AdapterOptions, type PagePayload } from '@exora/adapter-core';

export type { PagePayload } from '@exora/adapter-core';
export { createAdapter, readPagePayload, parsePagePayload, PAGE_SCRIPT_ID } from '@exora/adapter-core';

export type SvelteComponent = new (options: { target: Element; props: Record<string, unknown> }) => unknown;

export interface SvelteAdapterOptions {
    /** Map of component name => Svelte component. */
    components: Record<string, any>;
    /** Svelte 5: its mount and unmount. Without them components are classes (Svelte 4). */
    mount?: (component: any, options: { target: Element; props: Record<string, unknown> }) => any;
    unmount?: (instance: any) => void;
    root?: Element | null;
    fetch?: typeof fetch;
    onNavigate?: (page: PagePayload) => void;
}

/**
 * Create an Exora adapter for Svelte. With Svelte 5 pass `mount` and `unmount`
 * from "svelte"; Svelte 4 components are instantiated with
 * `new Component({ target, props })` and destroyed with `$destroy()`.
 */
export function createSvelteAdapter(options: SvelteAdapterOptions): AdapterCore<SvelteComponent> {
    let instance: any = null;

    const adapterOptions: AdapterOptions<SvelteComponent> = {
        resolve: (name: string) => {
            const component = options.components[name];

            if (!component) {
                throw new Error(`Exora Svelte adapter: component [${name}] is not registered.`);
            }

            return component;
        },
        render: (component, props, root) => {
            if (instance !== null) {
                if (options.unmount) {
                    options.unmount(instance);
                } else {
                    instance.$destroy?.();
                }
            }

            instance = options.mount
                ? options.mount(component, { target: root, props })
                : new (component as SvelteComponent)({ target: root, props });
        },
        root: options.root,
        fetch: options.fetch,
        onNavigate: options.onNavigate,
    };

    return createAdapter(adapterOptions);
}
