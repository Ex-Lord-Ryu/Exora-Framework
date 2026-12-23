# Frontend

## Client TypeScript (`@exora/client`)

```ts
import { createClient } from '@exora/client';

const api = createClient({ baseUrl: '' });

const products = await api.get('/products', { query: { page: 2 } });
await api.post('/products', { name: 'Keyboard', price: 59.9 });
await api.put('/products/1', { name: 'Keyboard Pro' });
await api.delete('/products/1');

// SSE streaming (chat AI)
await api.stream('/chat/stream', { message: 'Halo' }, {
    onText: (text) => append(text),
    onEvent: (event) => console.log(event),
    onDone: () => console.log('selesai'),
});
```

- CSRF otomatis: cookie `XSRF-TOKEN` → header `X-CSRF-TOKEN` untuk request non-GET.
- Error HTTP dilempar sebagai `HttpError` dengan `status` dan `body`.

## Adapter SPA (React, Vue, Svelte)

Kontrak adapter hanya satu: server mengirim nama halaman dan props dalam JSON.

Server (`packages/view/src/Inertia/Page.php`):

```php
public function show(Request $request): mixed
{
    return inertia('Products/Show', ['product' => $product]);
}
```

- Request biasa → shell HTML dengan `<script id="exora-page" type="application/json">{"component":"Products/Show","props":{...},"url":"/products/7"}</script>`.
- Request dengan header `X-Exora-Page: true` → JSON payload yang sama (untuk navigasi client-side).

Client:

```ts
import { createReactAdapter } from '@exora/react';

const adapter = createReactAdapter({ components: { 'Products/Show': ProductShow } }, (element, root) => render(element, root));
adapter.mount();                       // dari payload tertanam
await adapter.visit('/products/7');    // navigasi client-side
```

Tersedia `@exora/adapter-core`, `@exora/react`, `@exora/vue`, `@exora/svelte`.
