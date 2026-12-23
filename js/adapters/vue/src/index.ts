import { createAdapter, type AdapterCore, type AdapterOptions, type PagePayload } from '@exora/adapter-core';

export type { PagePayload } from '@exora/adapter-core';
export { createAdapter, readPagePayload, parsePagePayload, PAGE_SCRIPT_ID } from '@exora/adapter-core';

export type VueComponent = object | ((...args: unknown[]) => unknown);

export interface VueAdapterOptions {
    /** Map of component name => Vue component definition. */
    components: Record<string, VueComponent>;
    root?: Element | null;
    fetch?: typeof fetch;
    onNavigate?: (page: PagePayload) => void;
}

/**
 * Create an Exora adapter for Vue 3. The actual mounting is delegated to the
 * supplied `mount` callback (typically `(component, props, el) => createApp(component, props).mount(el)`).
 */
export function createVueAdapter(
    options: VueAdapterOptions,
    mount: (component: VueComponent, props: Record<string, unknown>, root: Element) => void,
): AdapterCore<VueComponent> {
    const adapterOptions: AdapterOptions<VueComponent> = {
        resolve: (name: string) => {
            const component = options.components[name];

            if (!component) {
                throw new Error(`Exora Vue adapter: component [${name}] is not registered.`);
            }

            return component;
        },
        render: (component, props, root) => {
            mount(component, props, root);
        },
        root: options.root,
        fetch: options.fetch,
        onNavigate: options.onNavigate,
    };

    return createAdapter(adapterOptions);
}
