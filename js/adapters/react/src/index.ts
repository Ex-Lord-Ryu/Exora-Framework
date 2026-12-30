import { createAdapter, type AdapterCore, type AdapterOptions, type PagePayload } from '@exora/adapter-core';

export type ComponentType<P = Record<string, unknown>> = (props: P) => unknown;

export type { PagePayload } from '@exora/adapter-core';
export { createAdapter, readPagePayload, parsePagePayload, PAGE_SCRIPT_ID } from '@exora/adapter-core';

export type ReactPageModule = { default: ComponentType<Record<string, unknown>> };

export interface ReactAdapterOptions {
    /** Map of component name => React component (or module with a default export). */
    components: Record<string, ComponentType<Record<string, unknown>> | ReactPageModule>;
    /** React's createElement, so that hooks work. Not needed when React is a global. */
    createElement?: (type: any, props: any) => unknown;
    root?: Element | null;
    fetch?: typeof fetch;
    onNavigate?: (page: PagePayload) => void;
}

function unwrap(entry: ComponentType<Record<string, unknown>> | ReactPageModule): ComponentType<Record<string, unknown>> {
    if (typeof entry === 'function' || (typeof entry === 'object' && entry !== null && '$$typeof' in entry)) {
        return entry as ComponentType<Record<string, unknown>>;
    }

    return (entry as ReactPageModule).default;
}

/**
 * Create an Exora adapter for React. Rendering is delegated to the supplied
 * `render` function so the package does not hard-depend on a specific React
 * renderer (react-dom/client or react-dom/server or tests).
 */
export function createReactAdapter(options: ReactAdapterOptions, render: (element: unknown, root: Element) => void): AdapterCore<ComponentType<Record<string, unknown>>> {
    const createElement = options.createElement
        ?? (globalThis as unknown as { React?: { createElement: (type: unknown, props: unknown) => unknown } }).React?.createElement;

    if (!createElement) {
        throw new Error("Exora React adapter: pass createElement (import { createElement } from 'react').");
    }

    const adapterOptions: AdapterOptions<ComponentType<Record<string, unknown>>> = {
        resolve: (name: string) => {
            const entry = options.components[name];

            if (!entry) {
                throw new Error(`Exora React adapter: component [${name}] is not registered.`);
            }

            return unwrap(entry);
        },
        render: (component, props, root) => {
            render(createElement(component, props), root);
        },
        root: options.root,
        fetch: options.fetch,
        onNavigate: options.onNavigate,
    };

    return createAdapter(adapterOptions);
}
