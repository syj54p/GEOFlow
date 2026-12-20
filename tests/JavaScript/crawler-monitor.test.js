import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../public/js/crawler-monitor.js', import.meta.url), 'utf8');

function fixture({ native = true, denied = false, missing = false, active = true } = {}) {
    const listeners = new Map();
    const writes = [];
    const timers = new Map();
    const cleared = [];
    const status = { textContent: '' };
    const messages = { dataset: { success: 'Copied', failure: 'Copy failed' } };
    const target = { innerText: 'sample configuration', matches: () => false };
    const button = {
        closest: () => active ? button : null,
        getAttribute: () => 'copy-target',
        parentElement: { querySelector: () => status },
    };
    class Element {
        closest() { return active ? button : null; }
    }
    const context = {
        document: {
            querySelector: () => messages,
            getElementById: (id) => id === 'copy-target' ? target : null,
            addEventListener: (type, listener, capture) => listeners.set(type, { listener, capture }),
        },
        window: native ? { CommandEvent: class {} } : {},
        navigator: missing ? {} : {
            clipboard: {
                writeText: async (text) => {
                    if (denied) throw new Error('denied');
                    writes.push(text);
                },
            },
        },
        Element,
        WeakMap,
        setTimeout: (callback, delay) => {
            const id = timers.size + 1;
            timers.set(id, { callback, delay });
            return id;
        },
        clearTimeout: (id) => cleared.push(id),
    };
    vm.runInNewContext(source, context);
    async function dispatch(overrides = {}) {
        const type = native ? 'command' : 'click';
        listeners.get(type).listener({
            command: '--copy', source: button,
            target: native ? target : new Element(),
            defaultPrevented: false, ...overrides,
        });
        await new Promise(setImmediate);
    }
    return { listeners, writes, timers, cleared, status, target, dispatch };
}

test('native commands copy once through a capture listener without a competing click handler', async () => {
    const page = fixture();
    assert.deepEqual([...page.listeners.keys()], ['command']);
    assert.equal(page.listeners.get('command').capture, true);
    await page.dispatch();
    assert.deepEqual(page.writes, ['sample configuration']);
    assert.equal(page.status.textContent, 'Copied');
});

test('older browsers use only the delegated click fallback', async () => {
    const page = fixture({ native: false });
    assert.deepEqual([...page.listeners.keys()], ['click']);
    await page.dispatch();
    assert.deepEqual(page.writes, ['sample configuration']);
    assert.equal(page.status.textContent, 'Copied');
    await page.dispatch({ defaultPrevented: true });
    assert.equal(page.writes.length, 1);
});

for (const option of ['denied', 'missing']) {
    test(`clipboard ${option} reports failure instead of claiming success`, async () => {
        const page = fixture({ [option]: true });
        await page.dispatch();
        assert.equal(page.status.textContent, 'Copy failed');
        assert.deepEqual(page.writes, []);
    });
}

test('repeated copies refresh the live feedback and replace its expiry timer', async () => {
    const page = fixture();
    await page.dispatch();
    await page.dispatch();
    assert.deepEqual(page.writes, ['sample configuration', 'sample configuration']);
    assert.equal(page.status.textContent, 'Copied\u00a0');
    assert.deepEqual(page.cleared, [undefined, 1]);
    assert.equal(page.timers.get(2).delay, 5000);
    page.timers.get(2).callback();
    assert.equal(page.status.textContent, '');
});

test('unrelated commands and controls outside the deployment page are ignored', async () => {
    const page = fixture();
    await page.dispatch({ command: '--other' });
    assert.deepEqual(page.writes, []);
    for (const native of [true, false]) {
        const outside = fixture({ native, active: false });
        await outside.dispatch();
        assert.deepEqual(outside.writes, []);
    }
});

test('input targets copy their value rather than displayed text', async () => {
    const page = fixture();
    page.target.matches = () => true;
    page.target.value = 'input configuration';
    await page.dispatch();
    assert.deepEqual(page.writes, ['input configuration']);
});

test('the server code pattern compiles under Unicode sets and rejects invalid identifiers', () => {
    const view = readFileSync(new URL('../../resources/views/admin/crawler-monitor/server-form.blade.php', import.meta.url), 'utf8');
    const pattern = view.match(/pattern="([^"]+)"/)[1];
    const validator = new RegExp(`^(?:${pattern})$`, 'v');
    for (const value of ['node-one', 'Node.One_2', 'n']) assert.equal(validator.test(value), true, value);
    for (const value of ['bad/code', '-node', 'node space', '']) assert.equal(validator.test(value), false, value);
});
