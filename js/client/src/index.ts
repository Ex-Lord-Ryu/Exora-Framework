export interface RequestOptions {
    /** Request body for JSON requests; FormData is sent as multipart automatically. */
    body?: unknown;
    /** Extra headers merged with the client defaults. */
    headers?: Record<string, string>;
    /** Query string parameters appended to the URL. */
    query?: Record<string, string | number | boolean | null | undefined>;
    /** Abort signal. */
    signal?: AbortSignal;
    /** Skip CSRF token handling for this request. */
    skipCsrf?: boolean;
}

export class HttpError<T = unknown> extends Error {
    public readonly status: number;
    public readonly body: T;
    public readonly response: Response;

    constructor(status: number, body: T, response: Response) {
        super(`HTTP ${status}`);
        this.name = 'HttpError';
        this.status = status;
        this.body = body;
        this.response = response;
    }
}

export interface StreamHandlers {
    /** Called for each text delta. */
    onText?: (text: string) => void;
    /** Called for any other JSON event (tool calls, done, usage, ...). */
    onEvent?: (event: Record<string, unknown>) => void;
    onError?: (error: Error) => void;
    onDone?: () => void;
    signal?: AbortSignal;
}

export interface ExoraClientConfig {
    /** Base URL for all requests, e.g. "https://api.example.test" or "/". */
    baseUrl?: string;
    /** Headers added to every request. */
    headers?: Record<string, string>;
    /** Cookie name for the CSRF token (default "XSRF-TOKEN"). */
    csrfCookie?: string;
    /** Header name for the CSRF token (default "X-CSRF-TOKEN"). */
    csrfHeader?: string;
    /** Fetch implementation override (tests, custom transports). */
    fetch?: typeof fetch;
}

function isFormData(value: unknown): value is FormData {
    return typeof FormData !== 'undefined' && value instanceof FormData;
}

export class ExoraClient {
    private readonly baseUrl: string;
    private readonly defaultHeaders: Record<string, string>;
    private readonly csrfCookie: string;
    private readonly csrfHeader: string;
    private readonly fetchImpl: typeof fetch;

    constructor(config: ExoraClientConfig = {}) {
        this.baseUrl = (config.baseUrl ?? '').replace(/\/+$/, '');
        this.defaultHeaders = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(config.headers ?? {}),
        };
        this.csrfCookie = config.csrfCookie ?? 'XSRF-TOKEN';
        this.csrfHeader = config.csrfHeader ?? 'X-CSRF-TOKEN';
        this.fetchImpl = config.fetch ?? (typeof fetch !== 'undefined' ? fetch.bind(globalThis) : (undefined as unknown as typeof fetch));
    }

    private readCookie(name: string): string | null {
        if (typeof document === 'undefined' || !document.cookie) {
            return null;
        }

        for (const part of document.cookie.split(';')) {
            const [rawKey, ...rest] = part.trim().split('=');

            if (rawKey === name) {
                return decodeURIComponent(rest.join('='));
            }
        }

        return null;
    }

    /**
     * The token proves a request came from this site: never hand it to another.
     */
    private isOwnOrigin(url: string): boolean {
        const own = typeof location !== 'undefined' ? location : undefined;

        if (!own) {
            return true;
        }

        return new URL(url, own.href).origin === own.origin;
    }

    private buildUrl(path: string, query?: RequestOptions['query']): string {
        const url = /^https?:\/\//i.test(path) ? path : this.baseUrl + (path.startsWith('/') ? path : '/' + path);

        if (!query) {
            return url;
        }

        const params = new URLSearchParams();

        for (const [key, value] of Object.entries(query)) {
            if (value !== null && value !== undefined) {
                params.append(key, String(value));
            }
        }

        const qs = params.toString();

        if (qs === '') {
            return url;
        }

        return url + (url.includes('?') ? '&' : '?') + qs;
    }

    private async request<T>(method: string, path: string, options: RequestOptions = {}): Promise<T> {
        const headers: Record<string, string> = { ...this.defaultHeaders, ...(options.headers ?? {}) };
        let body: BodyInit | undefined;

        if (options.body !== undefined && options.body !== null) {
            if (isFormData(options.body)) {
                body = options.body;
            } else {
                headers['Content-Type'] = headers['Content-Type'] ?? 'application/json';
                body = JSON.stringify(options.body);
            }
        }

        const url = this.buildUrl(path, options.query);

        if (!options.skipCsrf && !['GET', 'HEAD', 'OPTIONS'].includes(method.toUpperCase()) && this.isOwnOrigin(url)) {
            const token = this.readCookie(this.csrfCookie);

            if (token && !headers[this.csrfHeader]) {
                headers[this.csrfHeader] = token;
            }
        }

        const response = await this.fetchImpl(url, {
            method,
            headers,
            body,
            credentials: 'same-origin',
            signal: options.signal,
        });

        const contentType = response.headers.get('content-type') ?? '';
        let payload: unknown = null;

        if (response.status !== 204) {
            if (contentType.includes('application/json')) {
                payload = await response.json().catch(() => null);
            } else {
                const text = await response.text();
                payload = text === '' ? null : text;
            }
        }

        if (!response.ok) {
            throw new HttpError(response.status, payload, response);
        }

        return payload as T;
    }

    get<T>(path: string, options?: RequestOptions): Promise<T> {
        return this.request<T>('GET', path, options);
    }

    post<T>(path: string, body?: unknown, options: RequestOptions = {}): Promise<T> {
        return this.request<T>('POST', path, { ...options, body });
    }

    put<T>(path: string, body?: unknown, options: RequestOptions = {}): Promise<T> {
        return this.request<T>('PUT', path, { ...options, body });
    }

    patch<T>(path: string, body?: unknown, options: RequestOptions = {}): Promise<T> {
        return this.request<T>('PATCH', path, { ...options, body });
    }

    delete<T>(path: string, options?: RequestOptions): Promise<T> {
        return this.request<T>('DELETE', path, options);
    }

    /**
     * POST a JSON body and consume a Server-Sent Events response
     * ("data: {...}\n\n" lines). Returns the parsed JSON events.
     */
    async stream(path: string, body: unknown, handlers: StreamHandlers = {}): Promise<void> {
        const headers: Record<string, string> = {
            ...this.defaultHeaders,
            'Content-Type': 'application/json',
            Accept: 'text/event-stream',
        };

        const url = this.buildUrl(path);
        const token = this.isOwnOrigin(url) ? this.readCookie(this.csrfCookie) : null;

        if (token) {
            headers[this.csrfHeader] = token;
        }

        const response = await this.fetchImpl(url, {
            method: 'POST',
            headers,
            body: JSON.stringify(body),
            credentials: 'same-origin',
            signal: handlers.signal,
        });

        if (!response.ok) {
            const payload = await response.json().catch(() => null);
            throw new HttpError(response.status, payload, response);
        }

        if (!response.body) {
            handlers.onDone?.();
            return;
        }

        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';

        const processLine = (line: string): void => {
            const trimmed = line.trim();

            if (trimmed === '' || trimmed.startsWith(':')) {
                return;
            }

            if (!trimmed.startsWith('data:')) {
                return;
            }

            const data = trimmed.slice(5).trim();

            if (data === '[DONE]') {
                handlers.onDone?.();
                return;
            }

            try {
                const event = JSON.parse(data) as Record<string, unknown>;
                handlers.onEvent?.(event);

                if (event.type === 'text' && typeof event.text === 'string') {
                    handlers.onText?.(event.text);
                }
            } catch {
                // Ignore malformed SSE payloads.
            }
        };

        try {
            for (;;) {
                const { value, done } = await reader.read();

                if (done) {
                    break;
                }

                buffer += decoder.decode(value, { stream: true });
                const lines = buffer.split(/\r?\n/);
                buffer = lines.pop() ?? '';

                for (const line of lines) {
                    processLine(line);
                }
            }

            if (buffer !== '') {
                processLine(buffer);
            }
        } catch (error) {
            handlers.onError?.(error instanceof Error ? error : new Error(String(error)));
        } finally {
            reader.releaseLock();
        }
    }
}

export function createClient(config?: ExoraClientConfig): ExoraClient {
    return new ExoraClient(config);
}
