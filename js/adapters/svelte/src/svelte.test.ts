import { describe, expect, it, vi } from 'vitest';
import { createSvelteAdapter } from '../src/index';

describe('@exora/svelte adapter', () => {
    it('instantiates component with target and props and destroys previous instance', () => {
        const destroyed = vi.fn();

        class Home {
            public props: Record<string, unknown>;

            constructor(options: { target: Element; props: Record<string, unknown> }) {
                this.props = options.props;
            }

            $destroy = destroyed;
        }

        class Other {
            constructor(options: { target: Element; props: Record<string, unknown> }) {
                void options;
            }
        }

        const root = document.createElement('div');
        const adapter = createSvelteAdapter({ components: { Home, Other } });

        adapter.mount({ component: 'Home', props: { title: 'Hi' }, url: '/' }, root);
        expect(destroyed).not.toHaveBeenCalled();

        adapter.mount({ component: 'Other', props: {}, url: '/other' }, root);
        expect(destroyed).toHaveBeenCalledTimes(1);
    });

    it('uses the mount and unmount of Svelte 5 when given', () => {
        const mount = vi.fn(() => ({ id: 'first' }));
        const unmount = vi.fn();
        const Home = () => {};
        const root = document.createElement('div');
        const adapter = createSvelteAdapter({ components: { Home }, mount, unmount });

        adapter.mount({ component: 'Home', props: { title: 'Hi' }, url: '/' }, root);
        expect(mount).toHaveBeenCalledWith(Home, { target: root, props: { title: 'Hi' } });
        expect(unmount).not.toHaveBeenCalled();

        adapter.mount({ component: 'Home', props: {}, url: '/' }, root);
        expect(unmount).toHaveBeenCalledWith({ id: 'first' });
    });

    it('throws for unknown components', () => {
        const adapter = createSvelteAdapter({ components: {} });

        expect(() => adapter.mount({ component: 'Nope', props: {}, url: '/' }, document.createElement('div'))).toThrow(/not registered/);
    });
});
