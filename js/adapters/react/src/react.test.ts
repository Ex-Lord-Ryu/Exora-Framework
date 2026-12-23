import { describe, expect, it, vi } from 'vitest';
import { createReactAdapter } from '../src/index';

describe('@exora/react adapter', () => {
    it('resolves component names and renders with props', () => {
        const Home = (props: Record<string, unknown>) => props.title;
        const render = vi.fn();
        const root = document.createElement('div');

        const adapter = createReactAdapter({ components: { Home } }, render);
        adapter.mount({ component: 'Home', props: { title: 'Hi' }, url: '/' }, root);

        expect(render).toHaveBeenCalledTimes(1);
        const [element, target] = render.mock.calls[0] as [unknown, Element];
        expect(target).toBe(root);
        expect(element).toBe('Hi');
    });

    it('unwraps module default exports', () => {
        const Page = (props: Record<string, unknown>) => props.id;
        const render = vi.fn();

        const adapter = createReactAdapter({ components: { Page: { default: Page } } }, render);
        adapter.mount({ component: 'Page', props: { id: 9 }, url: '/page' }, document.createElement('div'));

        expect(render.mock.calls[0]?.[0]).toBe(9);
    });

    it('throws for unregistered components', () => {
        const adapter = createReactAdapter({ components: {} }, vi.fn());

        expect(() => adapter.mount({ component: 'Missing', props: {}, url: '/' }, document.createElement('div'))).toThrow(/not registered/);
    });
});
