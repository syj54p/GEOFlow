import test from 'node:test';
import assert from 'node:assert/strict';

import { mergeRecentPage, RECENT_PAGE_SIZE, setupSidebarRecent } from '../../resources/js/admin/sidebar-recent.js';

test('recent sidebar merges chat pages in server order and rejects non-chat items', () => {
    const first = [
        { kind: 'chat', id: 'chat-2', title: '周报' },
        { kind: 'feature', id: 'admin.analytics', title: '数据中心' },
    ];
    const next = [
        { kind: 'feature', id: 'admin.tasks.index', title: '任务管理' },
        { kind: 'chat', id: 'chat-1', title: '诊断' },
    ];

    assert.deepEqual(mergeRecentPage(first, next), [first[0], next[1]]);
});

test('recent sidebar reset pages honor archived conversation tombstones', () => {
    const items = [
        { kind: 'chat', id: 'archived-chat', title: '已归档' },
        { kind: 'chat', id: 'visible-chat', title: '保留' },
    ];

    assert.deepEqual(
        mergeRecentPage([], items, { reset: true, excludedIds: new Set(['archived-chat']) }),
        [items[1]],
    );
    assert.equal(RECENT_PAGE_SIZE, 10);
});

test('recent background reads identify AJAX requests without replacing page navigation', async () => {
    const elements = new Map();
    for (const name of ['body', 'toggle', 'scroll', 'list', 'status', 'retry']) {
        elements.set(`[data-sidebar-recent-${name}]`, {
            addEventListener() {},
            setAttribute() {},
            replaceChildren() {},
        });
    }
    const root = {
        dataset: { recentUrl: '/geo_admin/recent' },
        classList: { toggle() {} },
        querySelector: (selector) => elements.get(selector),
    };
    const requests = [];
    const sidebar = setupSidebarRecent({
        documentRef: { querySelector: () => root },
        windowRef: { location: { href: 'https://example.test/geo_admin/crawler-monitor/servers/1/deployment' } },
        fetcher: async (url, options) => {
            requests.push({ url, options });
            return { ok: true, json: async () => ({ data: [], next_cursor: null, has_more: false }) };
        },
    });

    await sidebar.refresh();

    assert.equal(requests.length, 1);
    assert.equal(requests[0].url.pathname, '/geo_admin/recent');
    assert.equal(requests[0].url.searchParams.get('limit'), '10');
    assert.equal(requests[0].options.credentials, 'same-origin');
    assert.equal(requests[0].options.headers.Accept, 'application/json');
    assert.equal(requests[0].options.headers['X-Requested-With'], 'XMLHttpRequest');
});
