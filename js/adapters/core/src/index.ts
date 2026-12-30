/**
 * Contract between the Exora server and any JavaScript adapter.
 *
 * The server renders a single HTML page containing
 *   <script id="exora-page" type="application/json">{"component":"Products/Index","props":{...},"url":"/products","version":1}</script>
 * and every framework adapter only has to:
 *   1. read that payload,
 *   2. resolve `component` to a framework component,
 *   3. render it with `props` and handle client-side navigation.
 */

export interface PagePayload {
    /** Logical component name, e.g. "Products/Index" or "auth/Login". */
    component: string;
    /** Serialized props passed to the component. */
    props: Record<string, unknown>;
    /** Current URL. */
    url: string;
    /** Optional asset version for cache busting. */
    version?: string;
}

export const PAGE_SCRIPT_ID = 'exora-page';

export function parsePagePayload(raw: string): PagePayload {
    const parsed = JSON.parse(raw) as Partial<PagePayload>;

    if (typeof parsed !== 'object' || parsed === null || typeof parsed.component !== 'string') {
        throw new Error('Invalid Exora page payload: missing "component".');
    }

    return {
        component: parsed.component,
        props: (parsed.props as Record<string, unknown>) ?? {},
        url: typeof parsed.url === 'string' ? parsed.url : '/',
        version: typeof parsed.version === 'string' ? parsed.version : undefined,
    };
}

/**
 * Read the page payload embedded in the current document.
 */
export function readPagePayload(doc: Document = document): PagePayload {
    const element = doc.getElementById(PAGE_SCRIPT_ID);

    if (!element || !element.textContent) {
        throw new Error(`Exora page payload not found: <script id="${PAGE_SCRIPT_ID}"> is missing.`);
    }

    return parsePagePayload(element.textContent);
}

export interface AdapterOptions<Component = unknown> {
    /** Resolve a component name to a framework component. */
    resolve: (name: string) => Component;
    /** Render the component into the root element. */
    render: (component: Component, props: Record<string, unknown>, root: Element) => void;
    /** Fetch implementation for client-side navigation (tests, custom transports). */
    fetch?: typeof fetch;
    /** Root element (defaults to #app). */
    root?: Element | null;
    /** Optional callback fired after every page change. */
    onNavigate?: (page: PagePayload) => void;
    /** Optional hook to run before a navigation is applied (e.g. store reset). */
    beforeNavigate?: (page: PagePayload) => void;
}

export class AdapterCore<Component = unknown> {
    private page: PagePayload | null = null;
    /** Counts navigations, so that only the newest one is shown. */
    private latest = 0;
    private readonly fetchImpl: typeof fetch;

    constructor(private readonly options: AdapterOptions<Component>) {
        this.fetchImpl = options.fetch ?? (typeof fetch !== 'undefined' ? fetch.bind(globalThis) : (undefined as unknown as typeof fetch));
    }

    get currentPage(): PagePayload | null {
        return this.page;
    }

    /**
     * Boot from the payload embedded in the server-rendered HTML.
     */
    mount(payload?: PagePayload, root?: Element | null): PagePayload {
        const page = payload ?? readPagePayload();
        this.apply(page, root ?? this.options.root ?? document.getElementById('app'));

        return page;
    }

    /**
     * Navigate client-side: fetch the target URL with the Exora page header,
     * parse the JSON payload and render the resolved component.
     */
    async visit(url: string, root?: Element | null): Promise<PagePayload> {
        const visit = ++this.latest;
        const response = await this.fetchImpl(url, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Exora-Page': 'true',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Navigation to ${url} failed with HTTP ${response.status}`);
        }

        const data = (await response.json()) as Partial<PagePayload>;
        const page: PagePayload = {
            component: String(data.component ?? ''),
            props: (data.props as Record<string, unknown>) ?? {},
            url: typeof data.url === 'string' ? data.url : url,
            version: typeof data.version === 'string' ? data.version : undefined,
        };

        // A slower, older visit must not replace a newer page.
        if (visit === this.latest) {
            this.apply(page, root ?? this.options.root ?? document.getElementById('app'));
        }

        return page;
    }

    private apply(page: PagePayload, root: Element | null): void {
        if (!root) {
            throw new Error('Exora adapter: root element not found.');
        }

        this.options.beforeNavigate?.(page);
        this.page = page;
        const component = this.options.resolve(page.component);
        this.options.render(component, page.props, root);
        this.options.onNavigate?.(page);
    }
}

export function createAdapter<Component>(options: AdapterOptions<Component>): AdapterCore<Component> {
    return new AdapterCore(options);
}
