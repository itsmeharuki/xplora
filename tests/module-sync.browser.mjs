import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import puppeteer from 'puppeteer-core';

const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
const entry = manifest['resources/js/app.tsx'];
const browser = await puppeteer.launch({ executablePath: process.env.PUPPETEER_EXECUTABLE_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', headless: true, args: process.env.CI ? ['--no-sandbox'] : [] });
try {
    const page = await browser.newPage();
    await page.setViewport({ width: 390, height: 844 });
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    let editRequests = 0;
    let syncRequests = 0;
    let completed = false;
    const fixture = () => ({ component: 'Admin/TopicEditor', url: '/admin/topics/68/edit', version: 'sync-fixture', props: {
        appName: 'Xplora', errors: {}, flash: {},
        auth: { user: { id: 1, username: 'sync-tester', display_name: 'Sync Tester', role: 'content_admin', role_label: 'Content admin', can_manage_content: true, can_manage_system: false, can_take_quizzes: false } },
        topic: { id: 68, title: 'Algebra', slug: 'algebra', short_description: null, learning_objective: null, estimated_minutes: 10, order: 1, status: completed ? 'published' : 'draft', term_id: 1 },
        terms: [{ id: 1, name: 'Term 1' }], lesson: null, activity: null, questions: [],
        evaluation: { id: 1, title: 'Algebra assessment', passing_score: 60, status: 'draft', questions_count: 0, generator: null, is_current: true },
        document: { name: 'algebra.pdf', status: completed ? 'ready' : 'queued', error: null, auto_publish: !completed },
        document_formats: ['pdf', 'docx', 'docs', 'txt'], document_max_bytes: 5368709120,
        document_categories: [{ id: 68, title: 'Algebra', status: completed ? 'published' : 'draft' }],
    } });
    const state = () => ({ status: completed ? 'completed' : 'running', progress: completed ? 100 : 40,
        message: completed ? 'Module synced. Ready for students.' : 'Preparing category assessment.', error: null,
        categories: [{ id: 68, title: 'Algebra', questions: completed ? 50 : 5, required: 50, quiz_ready: completed, game_ready: completed, status: completed ? 'published' : 'draft' }],
    });
    await page.setRequestInterception(true);
    page.on('request', async (request) => {
        const url = new URL(request.url());
        if (url.pathname.startsWith('/build/')) {
            const body = readFileSync(`public${url.pathname}`);
            await request.respond({ status: 200, contentType: url.pathname.endsWith('.js') ? 'text/javascript' : url.pathname.endsWith('.css') ? 'text/css' : 'font/woff2', body });
        } else if (url.pathname === '/admin/topics/68/document/sync') {
            if (request.method() === 'POST') {
                syncRequests++;
                if (syncRequests === 1) {
                    await request.respond({ status: 422, contentType: 'application/json', body: JSON.stringify({ errors: { document: ['Provider rate limited. Completed steps are saved. Retry sync to continue.'] } }) });
                    return;
                }
                completed = true;
            }
            await request.respond({ status: 200, contentType: 'application/json', body: JSON.stringify(state()) });
        } else if (url.pathname === '/admin/topics/68/edit') {
            editRequests++;
            if (request.headers()['x-inertia']) {
                await request.respond({ status: 200, headers: { 'X-Inertia': 'true' }, contentType: 'application/json', body: JSON.stringify(fixture()) });
            } else {
                const data = JSON.stringify(fixture()).replace(/</g, '\\u003c');
                await request.respond({ status: 200, contentType: 'text/html', body: `<html><head><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/build/${entry.css[0]}"></head><body><script data-page="app" type="application/json">${data}</script><div id="app"></div><script type="module" src="/build/${entry.file}"></script></body></html>` });
            }
        } else {
            await request.respond({ status: 200, body: '' });
        }
    });
    await page.goto('http://xplora.test/admin/topics/68/edit');
    try {
        await page.waitForFunction(() => document.body.innerText.includes('Provider rate limited'), { timeout: 10000 });
    } catch (error) {
        console.log(JSON.stringify({ errors, editRequests, syncRequests, body: (await page.evaluate(() => document.body.innerText)).slice(0, 1600) }));
        throw error;
    }
    await new Promise((resolve) => setTimeout(resolve, 3000));
    assert.equal(editRequests, 1, 'Sync errors must not repeatedly refresh the editor.');
    await page.locator('form[aria-label="Sync module"] button[type="submit"]').click();
    await page.waitForFunction(() => document.body.innerText.includes('Module synced. Ready for students.'));
    await new Promise((resolve) => setTimeout(resolve, 4500));
    assert.equal(editRequests, 2, 'Completion must refresh content exactly once.');
    assert.equal(syncRequests, 2, 'Retry must resume sync without duplicate submissions.');
    assert.deepEqual(errors, []);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth);
    assert.equal(overflow, false, 'The mobile sync form must fit the viewport.');
    console.log('PASS: sync error, saved progress, retry, one completion refresh, and mobile layout.');
} finally {
    await browser.close();
}
