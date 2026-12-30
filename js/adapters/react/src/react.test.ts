import { describe, expect, it, vi } from 'vitest';
import { createReactAdapter } from '../src/index';

// What React.createElement returns, as far as these tests care.
const createElement = (type: unknown, props: unknown) => ({ type, props });

describe('@exora/react adapter', () => {
    it('leaves the component for React to call, so that hooks work', () => {
        const Page = vi.fn();
        const render = vi.fn();

        createReactAdapter({ components: { Page }, createElement }, render)
            .mount({ component: 'Page', props: { id: 1 }, url: '/' }, document.createElement('div'));

        expect(Page).not.toHaveBeenCalled();
        expect(render.mock.calls[0]?.[0]).toEqual({ type: Page, props: { id: 1 } });
    });

    it('asks for createElement when there is none, instead of calling the component', () => {
        expect(() => createReactAdapter({ components: {} }, vi.fn())).toThrow(/createElement/);
    });

    it('resolves component names and renders with props', () => {
        const Home = (props: Record<string, unknown>) => props.title;
        const render = vi.fn();
        const root = document.createElement('div');

        const adapter = createReactAdapter({ components: { Home }, createElement }, render);
        adapter.mount({ component: 'Home', props: { title: 'Hi' }, url: '/' }, root);

        expect(render).toHaveBeenCalledTimes(1);
        const [element, target] = render.mock.calls[0] as [unknown, Element];
        expect(target).toBe(root);
        expect(element).toEqual({ type: Home, props: { title: 'Hi' } });
    });

    it('unwraps module default exports', () => {
        const Page = (props: Record<string, unknown>) => props.id;
        const render = vi.fn();

        const adapter = createReactAdapter({ components: { Page: { default: Page } }, createElement }, render);
        adapter.mount({ component: 'Page', props: { id: 9 }, url: '/page' }, document.createElement('div'));

        expect(render.mock.calls[0]?.[0]).toEqual({ type: Page, props: { id: 9 } });
    });

    it('throws for unregistered components', () => {
        const adapter = createReactAdapter({ components: {}, createElement }, vi.fn());

        expect(() => adapter.mount({ component: 'Missing', props: {}, url: '/' }, document.createElement('div'))).toThrow(/not registered/);
    });
});
