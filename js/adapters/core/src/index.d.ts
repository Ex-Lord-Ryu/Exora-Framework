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
export declare const PAGE_SCRIPT_ID = "exora-page";
export declare function parsePagePayload(raw: string): PagePayload;
/**
 * Read the page payload embedded in the current document.
 */
export declare function readPagePayload(doc?: Document): PagePayload;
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
export declare class AdapterCore<Component = unknown> {
    private readonly options;
    private page;
    private readonly fetchImpl;
    constructor(options: AdapterOptions<Component>);
    get currentPage(): PagePayload | null;
    /**
     * Boot from the payload embedded in the server-rendered HTML.
     */
    mount(payload?: PagePayload, root?: Element | null): PagePayload;
    /**
     * Navigate client-side: fetch the target URL with the Exora page header,
     * parse the JSON payload and render the resolved component.
     */
    visit(url: string, root?: Element | null): Promise<PagePayload>;
    private apply;
}
export declare function createAdapter<Component>(options: AdapterOptions<Component>): AdapterCore<Component>;
