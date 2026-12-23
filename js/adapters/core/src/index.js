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
export const PAGE_SCRIPT_ID = 'exora-page';
export function parsePagePayload(raw) {
    const parsed = JSON.parse(raw);
    if (typeof parsed !== 'object' || parsed === null || typeof parsed.component !== 'string') {
        throw new Error('Invalid Exora page payload: missing "component".');
    }
    return {
        component: parsed.component,
        props: parsed.props ?? {},
        url: typeof parsed.url === 'string' ? parsed.url : '/',
        version: typeof parsed.version === 'string' ? parsed.version : undefined,
    };
}
/**
 * Read the page payload embedded in the current document.
 */
export function readPagePayload(doc = document) {
    const element = doc.getElementById(PAGE_SCRIPT_ID);
    if (!element || !element.textContent) {
        throw new Error(`Exora page payload not found: <script id="${PAGE_SCRIPT_ID}"> is missing.`);
    }
    return parsePagePayload(element.textContent);
}
export class AdapterCore {
    options;
    page = null;
    fetchImpl;
    constructor(options) {
        this.options = options;
        this.fetchImpl = options.fetch ?? (typeof fetch !== 'undefined' ? fetch.bind(globalThis) : undefined);
    }
    get currentPage() {
        return this.page;
    }
    /**
     * Boot from the payload embedded in the server-rendered HTML.
     */
    mount(payload, root) {
        const page = payload ?? readPagePayload();
        this.apply(page, root ?? this.options.root ?? document.getElementById('app'));
        return page;
    }
    /**
     * Navigate client-side: fetch the target URL with the Exora page header,
     * parse the JSON payload and render the resolved component.
     */
    async visit(url, root) {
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
        const data = (await response.json());
        const page = {
            component: String(data.component ?? ''),
            props: data.props ?? {},
            url: typeof data.url === 'string' ? data.url : url,
            version: typeof data.version === 'string' ? data.version : undefined,
        };
        this.apply(page, root ?? this.options.root ?? document.getElementById('app'));
        return page;
    }
    apply(page, root) {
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
export function createAdapter(options) {
    return new AdapterCore(options);
}
//# sourceMappingURL=index.js.map