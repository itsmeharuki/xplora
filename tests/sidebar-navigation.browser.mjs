import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import puppeteer from 'puppeteer-core';

const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
const entry = manifest['resources/js/app.tsx'];
const browser = await puppeteer.launch({ executablePath: 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', headless: true });
try {
    const page = await browser.newPage();
    const errors = [];
    const navigations = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', async (request) => {
        const url = new URL(request.url());
        if (url.pathname.startsWith('/build/')) {
            await request.respond({ status: 200, contentType: url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript', body: readFileSync(`public${url.pathname}`) });
        } else if (request.isNavigationRequest()) {
            navigations.push(url.pathname);
            const data = JSON.stringify({
                component: 'Admin/Topics', url: url.pathname, version: 'navigation-test',
                props: {
                    errors: {}, flash: {}, appName: 'Xplora',
                    auth: { user: { id: 1, username: 'navigation-admin', role: 'system_admin', role_label: 'System Administrator', can_manage_content: true, can_manage_system: true } },
                    topics: [], terms: [], filters: {}, pagination: { current_page: 1, last_page: 1, total: 0 },
                    document_formats: ['pdf'], document_max_bytes: 5368709120,
                },
            }).replace(/</g, '\\u003c');
            await request.respond({ status: 200, contentType: 'text/html', body: `<html><head><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/build/${entry.css[0]}"></head><body><script data-page="app" type="application/json">${data}</script><div id="app"></div><script type="module" src="/build/${entry.file}"></script></body></html>` });
        } else if (request.headers()['x-inertia']) {
            await request.respond({ status: 404, contentType: 'text/html', body: 'Hosting navigation error' });
        } else {
            await request.respond({ status: 200, body: '' });
        }
    });
    await page.setViewport({ width: 1440, height: 900 });
    await page.goto('http://xplora.test/admin/topics');
    for (const path of ['/admin', '/admin/terms', '/admin/topics', '/admin/assessments', '/admin/students', '/admin/users', '/profile']) {
        await page.waitForSelector(`nav[aria-label="Primary"] a[href="${path}"]`);
        await Promise.all([page.waitForNavigation(), page.click(`nav[aria-label="Primary"] a[href="${path}"]`)]);
        assert.equal(new URL(page.url()).pathname, path);
    }
    await page.setViewport({ width: 390, height: 844 });
    await page.waitForSelector('button[aria-controls="workspace-menu"]');
    await page.click('button[aria-controls="workspace-menu"]');
    await page.waitForSelector('#workspace-menu a[href="/admin/topics"]');
    await Promise.all([page.waitForNavigation(), page.click('#workspace-menu a[href="/admin/topics"]')]);
    assert.equal(new URL(page.url()).pathname, '/admin/topics');
    assert.equal(navigations.length, 9);
    assert.deepEqual(errors, []);
    console.log('PASS: desktop sidebar and mobile menu load their destination despite rejected AJAX navigation.');
} finally {
    await browser.close();
}
