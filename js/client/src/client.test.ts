import { describe, expect, it, vi } from 'vitest';
import { createClient, ExoraClient, HttpError } from '../src/index';

function jsonResponse(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
    return new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json', ...headers },
    });
}

describe('ExoraClient', () => {
    it('performs GET requests and parses JSON', async () => {
        const fetchMock = vi.fn(async () => jsonResponse({ ok: true }));
        const client = createClient({ baseUrl: 'https://exora.test', fetch: fetchMock as unknown as typeof fetch });

        const result = await client.get<{ ok: boolean }>('/api/ping');

        expect(result).toEqual({ ok: true });
        const [url, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
        expect(url).toBe('https://exora.test/api/ping');
        expect(init.method).toBe('GET');
        expect((init.headers as Record<string, string>).Accept).toBe('application/json');
        expect((init.headers as Record<string, string>)['X-Requested-With']).toBe('XMLHttpRequest');
        expect(init.credentials).toBe('same-origin');
    });

    it('appends query parameters and skips null/undefined values', async () => {
        const fetchMock = vi.fn(async () => jsonResponse({ data: [] }));
        const client = new ExoraClient({ baseUrl: 'https://exora.test/', fetch: fetchMock as unknown as typeof fetch });

        await client.get('/products', { query: { page: 2, search: 'key board', empty: null, missing: undefined, active: true } });

        const [url] = fetchMock.mock.calls[0] as unknown as [string];
        expect(url).toBe('https://exora.test/products?page=2&search=key+board&active=true');
    });

    it('sends JSON bodies for POST/PUT/PATCH and parses 204 as null', async () => {
        const fetchMock = vi.fn(async () => jsonResponse({ id: 1 }, 201));
        const client = new ExoraClient({ baseUrl: 'https://exora.test', fetch: fetchMock as unknown as typeof fetch });

        const created = await client.post<{ id: number }>('/products', { name: 'Keyboard' });
        expect(created).toEqual({ id: 1 });

        const [, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
        expect(init.body).toBe('{"name":"Keyboard"}');
        expect((init.headers as Record<string, string>)['Content-Type']).toBe('application/json');

        const noContent = vi.fn(async () => new Response(null, { status: 204 }));
        const client2 = new ExoraClient({ baseUrl: 'https://exora.test', fetch: noContent as unknown as typeof fetch });
        expect(await client2.delete('/products/1')).toBeNull();
    });

    it('does not set Content-Type for FormData bodies', async () => {
        const fetchMock = vi.fn(async () => jsonResponse({ ok: true }));
        const client = new ExoraClient({ baseUrl: 'https://exora.test', fetch: fetchMock as unknown as typeof fetch });
        const form = new FormData();
        form.append('name', 'Exora');

        await client.post('/upload', form);

        const [, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
        expect(init.body).toBe(form);
        expect((init.headers as Record<string, string>)['Content-Type']).toBeUndefined();
    });

    it('throws HttpError with status and body on failure', async () => {
        const fetchMock = vi.fn(async () => jsonResponse({ message: 'Invalid', errors: { email: ['Bad'] } }, 422));
        const client = new ExoraClient({ baseUrl: 'https://exora.test', fetch: fetchMock as unknown as typeof fetch });

        await expect(client.post('/users', {})).rejects.toMatchObject({
            name: 'HttpError',
            status: 422,
            body: { message: 'Invalid', errors: { email: ['Bad'] } },
        });

        try {
            await client.post('/users', {});
        } catch (error) {
            expect(error).toBeInstanceOf(HttpError);
        }
    });

    it('merges custom headers and respects per-request headers', async () => {
        const fetchMock = vi.fn(async () => jsonResponse({}));
        const client = new ExoraClient({
            baseUrl: 'https://exora.test',
            headers: { Authorization: 'Bearer abc', 'X-App': 'exora' },
            fetch: fetchMock as unknown as typeof fetch,
        });

        await client.get('/me', { headers: { 'X-Request': '1' } });

        const [, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
        const headers = init.headers as Record<string, string>;
        expect(headers.Authorization).toBe('Bearer abc');
        expect(headers['X-App']).toBe('exora');
        expect(headers['X-Request']).toBe('1');
    });

    it('streams SSE events and forwards text deltas', async () => {
        const encoder = new TextEncoder();
        const chunks = [
            'data: {"type":"text","text":"Hello "}\n\n',
            'data: {"type":"text","text":"world"}\n\n',
            'data: {"type":"done","finish_reason":"stop"}\n\n',
            'data: [DONE]\n\n',
        ];
        const stream = new ReadableStream<Uint8Array>({
            start(controller) {
                for (const chunk of chunks) {
                    controller.enqueue(encoder.encode(chunk));
                }
                controller.close();
            },
        });

        const fetchMock = vi.fn(async () => new Response(stream, { status: 200, headers: { 'Content-Type': 'text/event-stream' } }));
        const client = new ExoraClient({ baseUrl: 'https://exora.test', fetch: fetchMock as unknown as typeof fetch });

        const texts: string[] = [];
        const events: Record<string, unknown>[] = [];
        let done = false;

        await client.stream('/chat/stream', { message: 'hi' }, {
            onText: (text) => texts.push(text),
            onEvent: (event) => events.push(event),
            onDone: () => {
                done = true;
            },
        });

        expect(texts.join('')).toBe('Hello world');
        expect(events.some((e) => e.type === 'done')).toBe(true);
        expect(done).toBe(true);

        const [, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
        expect(init.body).toBe('{"message":"hi"}');
        expect((init.headers as Record<string, string>).Accept).toBe('text/event-stream');
    });

    it('stream() throws HttpError for error responses', async () => {
        const fetchMock = vi.fn(async () => jsonResponse({ message: 'Unauthorized' }, 401));
        const client = new ExoraClient({ baseUrl: 'https://exora.test', fetch: fetchMock as unknown as typeof fetch });

        await expect(client.stream('/chat/stream', { message: 'hi' })).rejects.toMatchObject({ status: 401 });
    });

    it('keeps the CSRF token from other origins', async () => {
        vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=secret' });
        vi.stubGlobal('location', { href: 'https://app.test/page', origin: 'https://app.test' });
        const sent: Array<string | undefined> = [];
        const client = new ExoraClient({
            fetch: (async (_url: string, init: RequestInit) => {
                sent.push((init.headers as Record<string, string>)['X-CSRF-TOKEN']);

                return new Response(null, { status: 204 });
            }) as unknown as typeof fetch,
        });

        await client.post('/own');
        await client.post('https://app.test/own');
        await client.post('https://other.test/hook');
        await client.post('//other.test/hook');
        await client.stream('https://other.test/chat', {});
        vi.unstubAllGlobals();

        expect(sent).toEqual(['secret', 'secret', undefined, undefined, undefined]);
    });
});
