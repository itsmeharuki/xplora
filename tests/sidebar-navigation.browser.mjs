import assert from 'node:assert/strict';
import { existsSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { spawnSync } from 'node:child_process';
import puppeteer from 'puppeteer-core';

const fixturesDirectory = mkdtempSync(join(tmpdir(), 'xplora-navigation-'));
let browser;
try {
    const backend = spawnSync('php artisan test --compact tests/Feature/NavigationTest.php tests/Unit/PublicEntrypointTest.php', {
        env: { ...process.env, NAVIGATION_FIXTURES_DIR: fixturesDirectory }, encoding: 'utf8', shell: true,
    });
    process.stdout.write(backend.stdout ?? '');
    process.stderr.write(backend.stderr ?? '');
    if (backend.error) throw backend.error;
    assert.equal(backend.status, 0, 'Actual Laravel navigation endpoints must pass before browser checks.');
    const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
    const entry = manifest['resources/js/app.tsx'];
    const executablePath = process.env.PUPPETEER_EXECUTABLE_PATH ?? [
        'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
        '/usr/bin/google-chrome', '/usr/bin/chromium', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    ].find(existsSync);
    assert.ok(executablePath, 'Set PUPPETEER_EXECUTABLE_PATH to an installed Chrome browser.');
    browser = await puppeteer.launch({ executablePath, headless: true, args: process.env.CI ? ['--no-sandbox'] : [] });
    let clicks = 0;
    let pagesChecked = 0;
    for (const role of ['system_admin', 'content_admin', 'teacher', 'student', 'guest']) {
        const fixtures = JSON.parse(readFileSync(join(fixturesDirectory, `${role}.json`), 'utf8'));
        const page = await browser.newPage();
        const errors = [];
        const failures = [];
        page.on('pageerror', (error) => errors.push(error.message));
        page.on('response', (response) => {
            if (response.status() >= 400) failures.push(`${response.status()} ${new URL(response.url()).pathname}`);
        });
        await page.setRequestInterception(true);
        page.on('request', async (request) => {
            const url = new URL(request.url());
            if (url.pathname.startsWith('/build/')) {
                const file = `public${url.pathname}`;
                await request.respond({ status: existsSync(file) ? 200 : 404, contentType: url.pathname.endsWith('.css') ? 'text/css' : url.pathname.endsWith('.woff2') ? 'font/woff2' : 'application/javascript', body: existsSync(file) ? readFileSync(file) : '' });
                return;
            }
            if (request.isNavigationRequest() || request.headers()['x-inertia']) {
                const fixture = fixtures[url.pathname];
                if (!fixture || (role !== 'guest' && request.headers()['x-inertia'])) {
                    await request.respond({ status: 404, contentType: 'text/html', body: 'Navigation destination not available' });
                    return;
                }
                if (request.headers()['x-inertia']) {
                    await request.respond({ status: 200, headers: { 'X-Inertia': 'true' }, contentType: 'application/json', body: JSON.stringify(fixture) });
                    return;
                }
                const data = JSON.stringify(fixture).replace(/</g, '\\u003c');
                await request.respond({ status: 200, contentType: 'text/html', body: `<html><head><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/build/${entry.css[0]}"></head><body><script data-page="app" type="application/json">${data}</script><div id="app"></div><script type="module" src="/build/${entry.file}"></script></body></html>` });
                return;
            }
            await request.respond({ status: 200, body: '' });
        });
        const start = role === 'guest' ? '/' : '/profile';
        for (const width of [1440, 390]) {
            await page.setViewport({ width, height: 900 });
            await page.goto(`https://xplora.test${start}`);
            await page.waitForSelector('nav a');
            let scope;
            if (role === 'guest') {
                scope = 'footer';
            } else if (width === 1440) {
                scope = 'nav[aria-label="Primary"]';
            } else if (await page.$('nav[aria-label="Primary mobile"]')) {
                scope = 'nav[aria-label="Primary mobile"]';
            } else {
                await page.click('button[aria-controls="workspace-menu"]');
                scope = '#workspace-menu';
            }
            const destinations = await page.$$eval(`${scope} a[href]`, (links) => [...new Set(links.map((link) => link.getAttribute('href')).filter((href) => href.startsWith('/')))]);
            assert.ok(destinations.length >= 2, `${role} must expose navigation at width ${width}.`);
            for (const destination of destinations) {
                assert.ok(fixtures[destination], `${role} sidebar has an untested destination: ${destination}`);
                await page.goto(`https://xplora.test${start}`);
                await page.waitForSelector('nav a');
                if (scope === '#workspace-menu') await page.click('button[aria-controls="workspace-menu"]');
                const selector = `${scope} a[href="${destination}"]`;
                await page.waitForSelector(selector);
                if (role === 'guest') {
                    await page.click(selector);
                    await page.waitForFunction((path) => location.pathname === path, {}, destination);
                } else {
                    await Promise.all([page.waitForNavigation(), page.click(selector)]);
                }
                assert.equal(new URL(page.url()).pathname, destination);
                await page.waitForSelector('#main-content, main');
                clicks++;
            }
        }
        await page.setViewport({ width: 1440, height: 900 });
        for (const destination of Object.keys(fixtures)) {
            await page.goto(`https://xplora.test${destination}`);
            try {
                await page.waitForFunction(() => Boolean(document.querySelector('main')?.textContent.trim()), { timeout: 10000 });
            } catch (error) {
                throw new Error(`${role} page failed to render: ${destination}; browser errors: ${errors.join('; ')}`, { cause: error });
            }
            const linkedPages = await page.$$eval('a[href]', (links) => [...new Set(links
                .filter((link) => link.origin === location.origin && !link.getAttribute('href').startsWith('#'))
                .map((link) => link.pathname))]);
            for (const linkedPage of linkedPages) {
                if (role !== 'guest' && ['/', '/login', '/register', '/forgot-password'].includes(linkedPage)) continue;
                assert.ok(fixtures[linkedPage], `${role} ${destination} links to an unverified page: ${linkedPage}`);
            }
            pagesChecked++;
        }
        assert.deepEqual(errors, [], `${role}: browser rendering errors`);
        assert.deepEqual(failures, [], `${role}: failed navigation or asset requests`);
        console.log(`PASS: ${role} desktop/mobile navigation uses actual Laravel page responses.`);
        await page.close();
    }
    console.log(`PASS: ${clicks} navigation clicks and ${pagesChecked} rendered pages; zero 404 responses or browser errors.`);
} finally {
    await browser?.close();
    rmSync(fixturesDirectory, { recursive: true, force: true });
}
