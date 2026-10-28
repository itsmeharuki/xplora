import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import puppeteer from 'puppeteer-core';

const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
const entry = manifest['resources/js/app.tsx'];
const shared = { appName: 'Xplora', errors: {}, flash: {}, auth: { user: { id: 1, username: 'math-tester', display_name: 'Math Tester', role: 'student', role_label: 'Student', can_take_quizzes: true } } };
const rounds = [
    { index: 0, type: 'multiple_choice', prompt: 'Find the missing symbol: 3 □ 4 = 7', options: ['+', '−', '×', '÷'] },
    { index: 1, type: 'multiple_choice', prompt: 'Match the shape with three sides.', options: ['Triangle', 'Square'] },
    { index: 2, type: 'true_false', prompt: 'A square has four equal sides.', options: ['True', 'False'] },
    { index: 3, type: 'multiple_choice', prompt: 'Match the name of the unknown in an equation.', options: ['Variable', 'Constant'] },
];
const questions = [
    { id: 11, type: 'numeric', prompt: 'Solve the equation.\n2x + 4 = 10\nFind x.', points: 1, choices: [] },
    { id: 12, type: 'numeric', prompt: 'Evaluate 1/2 + 3/4. Then compare x^2 = 9 and sqrt(9).', points: 1, choices: [] },
];
const fixture = (pathname) => ({ component: pathname === '/assessments/1' ? 'Assessment/Take' : 'Learning/Topic', url: pathname, version: 'math-fixture', props: pathname === '/assessments/1' ? {
    ...shared, assessment: { id: 1, title: 'Algebra final exam', instructions: 'Solve each problem.', passing_score: 85, attempts: 0, term: { name: 'Term 1', slug: 'term' } }, questions,
} : {
    ...shared, term: { name: 'Term 1', slug: 'term' },
    topic: { id: 1, title: 'Math connections', slug: 'math', short_description: 'Explore algebra.', learning_objective: 'Recognize mathematical connections.', estimated_minutes: 10, position: 1, total: 1 },
    lesson: { id: 1, title: 'Algebra lesson', introduction: 'Keep both sides balanced.', videos: [], sections: [{ id: 1, title: 'Equations', body: 'Read\u200Bthe\u200Bcomplete example.\n\nA fraction represents a part.\n1/2 + 3/4 = 5/4\n\nUse the equation to check your answer.' }] },
    evaluation: null, activity: { id: 1, title: 'Math connections', instructions: null, rounds, passing_percentage: 75 },
    progress: { started: true, lesson_viewed: true, evaluation_completed: false, activity_completed: false, completed: false, best_score: 0, activity_best_score: 0, attempts_count: 0 },
    note: { drawing: null, updated_at: null, save_url: '/notes' }, navigation: { previous: null, next: null },
} });
const browser = await puppeteer.launch({ executablePath: process.env.PUPPETEER_EXECUTABLE_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', headless: true, args: process.env.CI ? ['--no-sandbox'] : [] });
try {
    const page = await browser.newPage();
    const errors = [];
    let submissions = 0;
    page.on('pageerror', (error) => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', async (request) => {
        const url = new URL(request.url());
        if (url.pathname.startsWith('/build/')) {
            await request.respond({ status: 200, contentType: url.pathname.endsWith('.js') ? 'text/javascript' : url.pathname.endsWith('.css') ? 'text/css' : 'font/woff2', body: readFileSync('public' + url.pathname) });
        } else if (request.method() === 'POST' && url.pathname.endsWith('/activity')) {
            submissions++;
            assert.deepEqual(JSON.parse(request.postData()).answers, { 0: '+', 1: 'Triangle', 2: 'True', 3: 'Variable' });
            await request.respond({ status: submissions === 1 ? 503 : 200, contentType: 'application/json', body: JSON.stringify(submissions === 1 ? { message: 'Connection interrupted. Try again.' } : { result: { score: 4, total: 4, percentage: 100, completed: true, correct: [true, true, true, true] }, topic_completed: false }) });
        } else if (url.pathname === '/assessments/1' || url.pathname === '/learn/term/math') {
            const data = JSON.stringify(fixture(url.pathname)).replace(/</g, '\\u003c');
            await request.respond({ status: 200, contentType: 'text/html; charset=utf-8', body: `<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/build/${entry.css[0]}"></head><body><script data-page="app" type="application/json">${data}</script><div id="app"></div><script type="module" src="/build/${entry.file}"></script></body></html>` });
        } else await request.respond({ status: 200, body: '' });
    });
    const clickText = async (text) => {
        const handle = await page.evaluateHandle((label) => [...document.querySelectorAll('button')].find((button) => {
            const clone = button.cloneNode(true);
            clone.querySelectorAll('svg').forEach((icon) => icon.remove());
            return clone.textContent.trim().replace(/\s+/g, ' ') === label;
        }), text);
        assert.ok(handle.asElement(), 'Missing button: ' + text);
        await handle.asElement().click();
        await handle.dispose();
    };
    const fits = async () => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, 'Horizontal overflow');
    for (const width of [1440, 390, 320]) {
        await page.setViewport({ width, height: 900 });
        await page.goto('http://127.0.0.1/assessments/1');
        await page.waitForSelector('math');
        await fits();
        await page.type('#question-11', '3');
        await page.type('#working-11', 'Subtract 4 from both sides.');
        await clickText('Next');
        await page.waitForSelector('mfrac');
        assert.ok(await page.$('msup'), 'Powers must use mathematical superscripts');
        assert.ok(await page.$('msqrt'), 'Roots must use mathematical radicals');
        await fits();
        await clickText('Previous');
        assert.equal(await page.$eval('#question-11', (input) => input.value), '3');
        assert.equal(await page.$eval('#working-11', (input) => input.value), 'Subtract 4 from both sides.');
        await page.screenshot({ path: join(tmpdir(), 'xplora-math-' + width + '.png'), fullPage: true });

        await page.goto('http://127.0.0.1/learn/term/math');
        await page.waitForSelector('button[aria-label^="Clue 1:"]');
        await fits();
        await page.click('[aria-label="Topic stages"] button:nth-child(2)');
        await page.waitForSelector('.lesson-content');
        const lessonText = await page.$eval('.lesson-content', (element) => element.textContent);
        assert.ok(lessonText.includes('Read the complete example.'), lessonText);
        assert.equal(await page.$$eval('.lesson-content > p', (items) => items.length), 3);
        await fits();
        await page.click('[aria-label="Topic stages"] button:nth-child(3)');
        await page.waitForSelector('button[aria-label^="Clue 1:"]');
        await page.screenshot({ path: join(tmpdir(), 'xplora-game-' + width + '.png'), fullPage: true });
    }
    await page.focus('button[aria-label^="Clue 1:"]');
    await page.keyboard.press('Enter');
    await clickText('+');
    await clickText('Triangle');
    await clickText('True');
    await clickText('Next constellation');
    await page.click('button[aria-label^="Clue 4:"]');
    await clickText('Variable');
    await clickText('Previous board');
    assert.equal(await page.$$eval('button[aria-label^="Clue "]', (items) => items.every((item) => !item.textContent.includes('Connect a tile here'))), true);
    await clickText('Next constellation');
    await clickText('Light up my constellation');
    await page.waitForSelector('[role="alert"]');
    assert.equal(submissions, 1);
    await clickText('Light up my constellation');
    await page.waitForSelector('.constellation-celebration');
    assert.equal(submissions, 2);
    assert.equal(await page.evaluate(() => document.body.textContent.includes('Your constellation is shining!')), true);
    await fits();
    await clickText('Play again');
    assert.equal(await page.$$eval('button[aria-label^="Clue "]', (items) => items.every((item) => item.textContent.includes('Connect a tile here'))), true);
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    assert.deepEqual(errors, []);
    console.log('PASS: math notation, lesson spacing, mobile layouts, solution retention, keyboard matching, board navigation, server result, retry and replay at 1440/390/320px.');
} catch (error) {
    console.error(error);
    throw error;
} finally {
    const closeTimeout = setTimeout(() => browser.process()?.kill(), 5000);
    try { await browser.close(); } finally { clearTimeout(closeTimeout); }
}
