import { describe, expect, it, vi } from 'vitest';
import { AdapterCore, parsePagePayload, PAGE_SCRIPT_ID, readPagePayload } from '../src/index';

describe('adapter core', () => {
    it('parses a page payload and validates component', () => {
        const payload = parsePagePayload(JSON.stringify({ component: 'Products/Index', props: { items: [1, 2] }, url: '/products' }));

        expect(payload.component).toBe('Products/Index');
        expect(payload.props).toEqual({ items: [1, 2] });
        expect(payload.url).toBe('/products');

        expect(() => parsePagePayload('{"props":{}}')).toThrow(/missing "component"/);
    });

    it('reads payload from a script element in the document', () => {
        document.body.innerHTML = `<div id="app"></div><script id="${PAGE_SCRIPT_ID}" type="application/json">{"component":"Home","props":{"title":"Hi"},"url":"/"}</script>`;

        const payload = readPagePayload(document);
        expect(payload.component).toBe('Home');
        expect(payload.props).toEqual({ title: 'Hi' });
    });

    it('mounts the initial page and resolves the component', () => {
        const render = vi.fn();
        const resolve = vi.fn((name: string) => ({ name }));
        const root = document.createElement('div');

        const adapter = new AdapterCore({ resolve, render, root });
        const page = adapter.mount({ component: 'Home', props: { title: 'Hello' }, url: '/' });

        expect(page.component).toBe('Home');
        expect(resolve).toHaveBeenCalledWith('Home');
        expect(render).toHaveBeenCalledWith({ name: 'Home' }, { title: 'Hello' }, root);
        expect(adapter.currentPage?.url).toBe('/');
    });

    it('visits a URL by requesting the Exora page payload', async () => {
        const fetchMock = vi.fn(async () => new Response(JSON.stringify({ component: 'Products/Show', props: { id: 7 }, url: '/products/7' }), {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
        }));

        const render = vi.fn();
        const onNavigate = vi.fn();
        const root = document.createElement('div');

        const adapter = new AdapterCore({
            resolve: (name: string) => name,
            render,
            fetch: fetchMock as unknown as typeof fetch,
            root,
            onNavigate,
        });

        const page = await adapter.visit('/products/7');

        expect(page.component).toBe('Products/Show');
        expect(render).toHaveBeenCalledWith('Products/Show', { id: 7 }, root);
        expect(onNavigate).toHaveBeenCalledWith(page);

        const [url, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
        expect(url).toBe('/products/7');
        expect((init.headers as Record<string, string>)['X-Exora-Page']).toBe('true');
        expect((init.headers as Record<string, string>).Accept).toBe('application/json');
    });

    it('throws when navigation fails', async () => {
        const fetchMock = vi.fn(async () => new Response('nope', { status: 500 }));
        const adapter = new AdapterCore({
            resolve: (name: string) => name,
            render: vi.fn(),
            fetch: fetchMock as unknown as typeof fetch,
            root: document.createElement('div'),
        });

        await expect(adapter.visit('/broken')).rejects.toThrow(/HTTP 500/);
    });

    it('throws when root element is missing', () => {
        document.body.innerHTML = '';
        const adapter = new AdapterCore({ resolve: (name: string) => name, render: vi.fn(), root: null });

        expect(() => adapter.mount({ component: 'Home', props: {}, url: '/' })).toThrow(/root element/);
    });

    it('drops an answer that arrives after a later visit', async () => {
        const answers: Record<string, (response: Response) => void> = {};
        const render = vi.fn();
        const adapter = new AdapterCore({
            resolve: (name: string) => name,
            render,
            fetch: ((url: string) => new Promise<Response>((done) => { answers[url] = done; })) as unknown as typeof fetch,
            root: document.createElement('div'),
        });
        const page = (component: string) => new Response(JSON.stringify({ component }), { headers: { 'Content-Type': 'application/json' } });

        const slow = adapter.visit('/slow');
        const fast = adapter.visit('/fast');
        answers['/fast']!(page('Fast'));
        await fast;
        answers['/slow']!(page('Slow'));
        await slow;

        expect(adapter.currentPage?.component).toBe('Fast');
        expect(render).toHaveBeenCalledTimes(1);
    });
});
