import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import puppeteer from 'puppeteer-core';

const entry = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'))['resources/js/app.tsx'];
const browser = await puppeteer.launch({ executablePath: process.env.PUPPETEER_EXECUTABLE_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', headless: true, args: process.env.CI ? ['--no-sandbox'] : [] });
try {
    for (const width of [1440, 390, 320]) {
        const page = await browser.newPage();
        const errors = [];
        let savedDrawing = null;
        let saveRequests = 0;
        let completionRequests = 0;
        let completed = false;
        let rejectSave = true;
        page.on('pageerror', (error) => errors.push(error.message));
        const fixture = (validationErrors = {}) => ({
            component: 'Learning/Topic', url: '/learn/term/math', version: 'lesson-notebook-fixture',
            props: {
                appName: 'Xplora', errors: validationErrors, flash: {},
                auth: { user: { id: 1, username: 'reader', display_name: 'Reader', role: 'student', role_label: 'Student', can_take_quizzes: true } },
                term: { name: 'Term 1', slug: 'term' },
                topic: { id: 1, title: 'Division', slug: 'math', short_description: 'Basics of division', learning_objective: 'Check quotients by multiplication.', estimated_minutes: 10, position: 1, total: 1 },
                lesson: { id: 1, title: 'Division lesson', introduction: 'Explore division at your own pace.', videos: [], sections: [
                    { id: 1, title: 'Equal groups', body: 'Divide 12 by 3 to get 4. Check: 3 × 4 = 12.' },
                    { id: 2, title: 'Worked examples', body: Array.from({ length: 45 }, (_, index) => `Example ${index + 1}: divide ${12 + index * 3} by 3. Multiply the quotient by 3 to check your answer.`).join('\n\n') },
                ] },
                evaluation: null, activity: null,
                progress: { started: true, lesson_viewed: completed, evaluation_completed: false, activity_completed: false, completed: false, best_score: 0, activity_best_score: 0, attempts_count: 0 },
                note: { drawing: savedDrawing, updated_at: savedDrawing ? '2026-10-18T12:00:00Z' : null, save_url: '/learn/term/math/note' },
                navigation: { previous: null, next: null },
            },
        });
        await page.setRequestInterception(true);
        page.on('request', async (request) => {
            const url = new URL(request.url());
            if (url.pathname.startsWith('/build/')) {
                await request.respond({ status: 200, contentType: url.pathname.endsWith('.js') ? 'application/javascript' : url.pathname.endsWith('.css') ? 'text/css' : 'font/woff2', body: readFileSync('public' + url.pathname) });
                return;
            }
            let validationErrors = {};
            if (request.method() === 'PUT' && url.pathname.endsWith('/note')) {
                saveRequests++;
                const payload = JSON.parse(request.postData());
                assert.match(payload.drawing, /^data:image\/png;base64,/);
                if (rejectSave) validationErrors = { drawing: 'Unable to save. Try again.' };
                else savedDrawing = payload.drawing;
            } else if (request.method() === 'POST' && url.pathname.endsWith('/lesson-viewed')) {
                completed = true;
                completionRequests++;
            }
            const data = fixture(validationErrors);
            if (request.headers()['x-inertia']) {
                await request.respond({ status: 200, headers: { 'X-Inertia': 'true' }, contentType: 'application/json', body: JSON.stringify(data) });
            } else {
                await request.respond({ status: 200, contentType: 'text/html', body: `<html><head><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/build/${entry.css[0]}"></head><body><script data-page="app" type="application/json">${JSON.stringify(data).replace(/</g, '\\u003c')}</script><div id="app"></div><script type="module" src="/build/${entry.file}"></script></body></html>` });
            }
        });
        const clickText = async (label) => {
            const button = await page.evaluateHandle((text) => [...document.querySelectorAll('button')].find((element) => element.textContent.trim() === text), label);
            assert.ok(button.asElement(), `Missing button: ${label}`);
            await button.asElement().evaluate((element) => element.scrollIntoView({ block: 'center' }));
            await button.asElement().click();
            await button.dispose();
        };
        const assertInk = async () => page.waitForFunction(() => {
            const canvas = document.querySelector('canvas[aria-label="Notebook drawing area"]');
            if (!canvas || canvas.width < 10) return false;
            const pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
            for (let index = 0; index < pixels.length; index += 4) {
                if (pixels[index + 3] > 0 && pixels[index] < 200) return true;
            }
            return false;
        });
        const openNotebook = async () => {
            if (width < 1280) {
                await page.locator('#open-topic-notebook').click();
                await page.waitForFunction(() => document.querySelector('#open-topic-notebook')?.getAttribute('aria-expanded') === 'true');
            }
            await page.waitForSelector('#topic-notebook canvas', { visible: true });
        };
        await page.setViewport({ width, height: 900 });
        await page.goto('http://xplora.test/learn/term/math');
        await page.waitForSelector('.lesson-content');
        assert.equal(await page.$('[aria-label="Section read time"]'), null);
        assert.doesNotMatch(await page.$eval('main', (element) => element.innerText), /Estimated time|\d+s\b|~10 minutes/);
        await page.waitForFunction(() => [...document.querySelectorAll('button')].some((button) => button.textContent.includes('Next section') && !button.disabled), { timeout: 2000 });
        assert.equal(await page.$eval('[aria-label="Topic stages"] button:nth-child(3)', (button) => button.disabled), true);
        await openNotebook();
        const canvas = await page.$('canvas[aria-label="Notebook drawing area"]');
        await canvas.evaluate((element) => element.scrollIntoView({ block: 'center' }));
        const rect = await canvas.boundingBox();
        await page.mouse.move(rect.x + 30, rect.y + 40);
        await page.mouse.down();
        await page.mouse.move(rect.x + 100, rect.y + 80, { steps: 6 });
        await page.mouse.up();
        await assertInk();
        if (width < 1280) {
            await page.click('[aria-label="Close notebook"]');
            await page.waitForFunction(() => document.activeElement?.id === 'open-topic-notebook');
        }
        await clickText('Next section');
        await page.waitForFunction(() => document.querySelector('.lesson-content')?.textContent.includes('Example 45'));
        assert.equal(await page.evaluate(() => [...document.querySelectorAll('button')].find((button) => button.textContent.includes("I've read this")).disabled), true);
        await clickText('notes');
        await page.waitForSelector('#topic-notebook canvas', { visible: true });
        await assertInk();
        await clickText('lesson');
        await openNotebook();
        await assertInk();
        await clickText('Save notebook');
        await page.waitForSelector('#topic-notebook [role="alert"]');
        await assertInk();
        rejectSave = false;
        await clickText('Save notebook');
        await page.waitForFunction(() => [...document.querySelectorAll('#topic-notebook button')].some((button) => button.textContent.includes('Save notebook') && button.disabled));
        assert.equal(saveRequests, 2);
        assert.equal(completionRequests, 0, 'Saving notes must not complete a lesson.');
        assert.match(savedDrawing, /^data:image\/png;base64,/);
        await page.screenshot({ path: join(tmpdir(), `xplora-reading-notebook-${width}.png`) });
        if (width < 1280) await page.click('[aria-label="Close notebook"]');
        await page.$eval('.lesson-content', (element) => element.scrollIntoView({ block: 'end' }));
        await page.waitForFunction(() => [...document.querySelectorAll('button')].some((button) => button.textContent.includes("I've read this") && !button.disabled), { timeout: 2000 });
        await clickText("I've read this");
        await page.waitForFunction(() => document.querySelector('[aria-label="Topic stages"] [aria-current="step"]')?.textContent.trim() === 'practice');
        assert.equal(completionRequests, 1);
        await clickText('notes');
        await page.waitForSelector('#topic-notebook canvas', { visible: true });
        await assertInk();
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
        await page.screenshot({ path: join(tmpdir(), `xplora-lesson-notebook-${width}.png`), fullPage: true });
        await page.reload();
        await page.waitForSelector('[aria-label="Topic stages"]');
        await clickText('notes');
        await assertInk();
        assert.deepEqual(errors, []);
        await page.close();
        console.log(`PASS: untimed sections, reading gates, lesson notebook, retained drafts, save failure/retry, completion and saved reload at ${width}px.`);
    }
} finally {
    await browser.close();
}
