import { describe, expect, it, vi } from 'vitest';
import { createVueAdapter } from '../src/index';

describe('@exora/vue adapter', () => {
    it('resolves and mounts Vue components with props', () => {
        const component = { template: '<div>Home</div>' };
        const mount = vi.fn();
        const root = document.createElement('div');

        const adapter = createVueAdapter({ components: { Home: component } }, mount);
        adapter.mount({ component: 'Home', props: { title: 'Hi' }, url: '/' }, root);

        expect(mount).toHaveBeenCalledWith(component, { title: 'Hi' }, root);
    });

    it('throws for unknown components', () => {
        const adapter = createVueAdapter({ components: {} }, vi.fn());

        expect(() => adapter.mount({ component: 'Nope', props: {}, url: '/' }, document.createElement('div'))).toThrow(/not registered/);
    });
});
