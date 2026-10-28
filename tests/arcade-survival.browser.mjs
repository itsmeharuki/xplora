import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import puppeteer from 'puppeteer-core';

const entry = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'))['resources/js/app.tsx'];
const answers = ['x = 3', '14', 'True', '8'];
const fixture = {
    component: 'Learning/Topic', url: '/learn/term/algebra', version: 'arcade-fixture',
    props: {
        appName: 'Xplora', errors: {}, flash: {},
        auth: { user: { id: 1, username: 'pilot', display_name: 'Pilot', role: 'student', role_label: 'Student', can_take_quizzes: true } },
        term: { name: 'Term 1', slug: 'term' },
        topic: { id: 1, title: 'Algebra', slug: 'algebra', short_description: 'Equations and expressions.', learning_objective: 'Solve equations.', estimated_minutes: 10, position: 1, total: 1 },
        lesson: { id: 1, title: 'Algebra', introduction: 'Solve for x.', videos: [], sections: [] },
        evaluation: { id: 1, title: 'Algebra quiz', instructions: null, passing_score: 60, question_count: 2 },
        activity: { id: 1, title: 'Algebra practice', instructions: null, passing_percentage: 75, revision: 'a'.repeat(64), check_url: '/learn/term/algebra/activity/check',
            rounds: [
                { index: 0, type: 'multiple_choice', prompt: 'Solve 2x + 4 = 10.', options: ['x = 3', 'x = 4', 'x = 5', 'x = 6'] },
                { index: 1, type: 'arithmetic', prompt: 'Evaluate 3x + 2 when x = 4.', options: Array.from({ length: 20 }, (_, index) => String(index + 1)) },
                { index: 2, type: 'true_false', prompt: 'When x = 5, x + 2 = 7.', options: ['True', 'False'] },
                { index: 3, type: 'arithmetic', prompt: 'Solve 4x = 32. Enter x.', options: [] },
            ],
            boards: [{ round_indexes: [0, 1, 2], tiles: ['x = 3', '14', 'True'] }, { round_indexes: [3], tiles: ['8'] }],
            flashcards: [{ card_id: 1, term: 'How do you undo multiplication?', definition: 'Divide both sides by the same nonzero number.', hint: 'Use the inverse operation.' }],
        },
        progress: { started: true, lesson_viewed: true, evaluation_completed: false, activity_completed: false, completed: false, best_score: 0, activity_best_score: 0, attempts_count: 0 },
        note: { drawing: null, updated_at: null, save_url: '/notes' }, navigation: { previous: null, next: null },
    },
};
const browser = await puppeteer.launch({ executablePath: process.env.PUPPETEER_EXECUTABLE_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', headless: true, args: process.env.CI ? ['--no-sandbox'] : [] });
try {
    const page = await browser.newPage();
    const errors = [];
    let shots = 0;
    let saves = 0;
    let loseConnection = true;
    let rejectSave = true;
    let quizVisits = 0;
    let quizGenerations = 0;
    let slowResponse = false;
    page.on('pageerror', (error) => errors.push(error.message));
    await page.evaluateOnNewDocument(() => {
        window.arcadeClockOffset = 0;
        const actualNow = performance.now.bind(performance);
        Object.defineProperty(performance, 'now', { value: () => actualNow() + window.arcadeClockOffset });
    });
    await page.setRequestInterception(true);
    page.on('request', async (request) => {
        const url = new URL(request.url());
        if (url.pathname.startsWith('/generation/')) quizGenerations++;
        if (url.pathname.startsWith('/build/')) {
            await request.respond({ status: 200, contentType: url.pathname.endsWith('.js') ? 'application/javascript' : url.pathname.endsWith('.css') ? 'text/css' : 'font/woff2', body: readFileSync('public' + url.pathname) });
        } else if (request.method() === 'POST' && url.pathname.endsWith('/activity/check')) {
            const payload = JSON.parse(request.postData());
            assert.equal(payload.revision, 'a'.repeat(64));
            assert.equal(typeof payload.answer, 'string');
            assert.ok(payload.round >= 0 && payload.round < 4);
            shots++;
            if (slowResponse) await new Promise((resolve) => setTimeout(resolve, 250));
            if (loseConnection) {
                loseConnection = false;
                await request.respond({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Connection interrupted.' }) });
            } else {
                const correct = payload.answer === answers[payload.round];
                await request.respond({ status: 200, contentType: 'application/json', body: JSON.stringify({ correct, explanation: correct ? 'Substitute the value into the original expression to verify it.' : null }) });
            }
        } else if (request.method() === 'POST' && url.pathname.endsWith('/activity')) {
            assert.deepEqual(JSON.parse(request.postData()), { answers: { 0: 'x = 3', 1: '14', 2: 'True', 3: '8' } });
            saves++;
            await request.respond({ status: rejectSave ? 503 : 200, contentType: 'application/json', body: JSON.stringify(rejectSave ? { message: 'Save interrupted. Retry safely.' } : { result: { score: 4, total: 4, percentage: 100, completed: true, correct: [true, true, true, true] }, topic_completed: false }) });
        } else if (url.pathname === '/learn/term/algebra/evaluation') {
            quizVisits++;
            await request.respond({ status: 200, contentType: 'application/json', headers: { 'X-Inertia': 'true' }, body: JSON.stringify(fixture) });
        } else if (url.pathname === '/learn/term/algebra') {
            await request.respond({ status: 200, contentType: 'text/html; charset=utf-8', body: `<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/build/${entry.css[0]}"></head><body><script data-page="app" type="application/json">${JSON.stringify(fixture).replace(/</g, '\\u003c')}</script><div id="app"></div><script type="module" src="/build/${entry.file}"></script></body></html>` });
        } else await request.respond({ status: 200, body: '' });
    });
    const clickText = async (text) => {
        const handle = await page.evaluateHandle((label) => [...document.querySelectorAll('button')].find((button) => {
            const copy = button.cloneNode(true);
            copy.querySelectorAll('svg, [aria-hidden="true"]').forEach((element) => element.remove());
            return copy.textContent.replace(/\s+/g, ' ').trim() === label;
        }), text);
        assert.ok(handle.asElement(), `Missing button: ${text}`);
        await handle.asElement().evaluate((element) => element.scrollIntoView({ block: 'center' }));
        await handle.asElement().click();
        await handle.dispose();
    };
    const choose = async (answer) => {
        const target = await page.evaluateHandle((text) => [...document.querySelectorAll('[data-target-answer]')].find((button) => button.dataset.targetAnswer === text), answer);
        assert.ok(target.asElement(), `Missing math target: ${answer}`);
        await target.asElement().evaluate((element) => element.scrollIntoView({ block: 'center' }));
        await target.asElement().click();
        await target.dispose();
    };
    const waitText = (text) => page.waitForFunction((value) => document.querySelector('.arcade-shell')?.textContent.replace(/\s/g, '').includes(value.replace(/\s/g, '')), {}, text);
    const fit = async () => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, 'The arcade must fit the viewport.');
    for (const width of [1440, 390, 320]) {
        await page.setViewport({ width, height: 1000 });
        await page.goto('http://xplora.test/learn/term/algebra');
        await page.waitForSelector('.arcade-shell');
        assert.equal(await page.$$eval('button', (buttons) => buttons.find((button) => button.textContent.includes('Start topic quiz'))?.disabled), true, 'Quiz stays locked before the practice game is completed.');
        await fit();
        await (await page.$('.arcade-shell')).screenshot({ path: join(tmpdir(), `xplora-arcade-menu-${width}.png`) });
        await clickText('Review topic cards');
        await page.click('[aria-label="Flip topic card"]');
        await waitText('Divide both sides by the same nonzero number.');
        await clickText('Back to mission');
        await clickText('Launch arcade');
        await page.waitForSelector('[data-target-answer]');
        assert.equal(await page.$('[aria-label="Time before impact"]'), null, 'Arcade mode has no countdown.');
        assert.match(await page.$eval('.arcade-challenge', (element) => element.textContent), /Solve 2x\s*\+\s*4\s*=\s*10/);
        await fit();
        await (await page.$('.arcade-shell')).screenshot({ path: join(tmpdir(), `xplora-arcade-playing-${width}.png`) });
    }
    await choose('x = 4');
    slowResponse = true;
    const shotCount = shots;
    await page.focus('.arcade-playfield');
    await page.keyboard.press('Space');
    await page.keyboard.press('Space');
    await page.waitForSelector('.arcade-error');
    assert.equal(shots, shotCount + 1, 'Repeated fire cannot duplicate an in-flight check.');
    assert.ok(await page.$('[aria-label="3 shields remaining"]'), 'A network failure does not cost a shield.');
    slowResponse = false;
    for (let lives = 2; lives >= 0; lives--) {
        await clickText('Fire at target');
        await page.waitForSelector(`[aria-label="${lives} shields remaining"]`);
        if (lives) await clickText('Try this wave again');
    }
    await waitText('Shields down. Come back stronger.');
    assert.equal(saves, 0, 'Losing lives must not award topic completion.');
    await clickText('Repair and continue');
    await choose('x = 3');
    await page.focus('.arcade-playfield');
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('ArrowLeft');
    await page.keyboard.press('Space');
    await waitText('Wave cleared.');
    await clickText('Next wave');
    await waitText('Evaluate 3x + 2');
    assert.equal(await page.$$eval('[data-target-answer]', (buttons) => buttons.length), 4, 'Large option lists become four playable targets.');
    await choose('14');
    await clickText('Fire at target');
    await waitText('Combo ×2');
    await clickText('Next wave');
    await choose('True');
    await clickText('Fire at target');
    await waitText('Combo ×3');
    await clickText('Next wave');
    await page.waitForSelector('[aria-label="Your math answer"]');
    await page.type('[aria-label="Your math answer"]', '8');
    await page.keyboard.press('Enter');
    await waitText('Retry saving mission');
    assert.equal(saves, 1);
    assert.equal(await page.$eval('.arcade-summary .arcade-primary:last-child', (button) => button.disabled), true, 'Do not discard a mission whose score has not saved.');
    rejectSave = false;
    await clickText('Retry saving mission');
    await waitText('Topic practice complete');
    assert.equal(saves, 2);
    assert.equal(await page.$$eval('button', (buttons) => buttons.find((button) => button.textContent.includes('Start topic quiz'))?.disabled), false, 'A saved passing game unlocks the quiz.');
    assert.match(await page.$eval('.arcade-saved', (element) => element.textContent), /100%/);
    await fit();
    await (await page.$('.arcade-shell')).screenshot({ path: join(tmpdir(), 'xplora-arcade-results-320.png') });
    await clickText('Play another mission');
    await page.click('[aria-label="Choose game mode"] button:last-child');
    await clickText('Launch survival');
    await page.waitForSelector('[aria-label="Seconds until impact"]');
    await clickText('Pause');
    await waitText('Mission paused');
    await page.evaluate(() => { window.arcadeClockOffset += 100000; });
    assert.ok(await page.$('[aria-label="3 shields remaining"]'));
    await clickText('Resume mission');
    await page.waitForSelector('[aria-label="Seconds until impact"]');
    const resumedTime = await page.$eval('[aria-label="Seconds until impact"]', (element) => Number(element.textContent.replace('s', '')));
    await page.waitForFunction((initial) => Number(document.querySelector('[aria-label="Seconds until impact"]').textContent.replace('s', '')) < initial, {}, resumedTime);
    await page.evaluate(() => { window.arcadeClockOffset += 100000; });
    await waitText('Impact! One shield lost.');
    assert.ok(await page.$('[aria-label="2 shields remaining"]'));
    await clickText('Try this wave again');
    await page.waitForFunction(() => Number(document.querySelector('[aria-label="Seconds until impact"]').textContent.replace('s', '')) > 30);
    await page.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, value: true }); document.dispatchEvent(new Event('visibilitychange')); });
    await waitText('Mission paused');
    await page.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, value: false }); });
    await clickText('Resume mission');
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    assert.equal(await page.$eval('.arcade-arena', (element) => getComputedStyle(element).animationName), 'none');
    for (const answer of ['x = 3', '14', 'True']) {
        await choose(answer);
        await clickText('Fire at target');
        await page.waitForFunction(() => !!document.querySelector('.arcade-message .arcade-text-button'));
        if (answer !== 'True') await clickText('Next wave');
    }
    assert.ok(await page.$('[aria-label="3 shields remaining"]'), 'Three cleared waves recharge the shield lost at impact.');
    await clickText('Next wave');
    await page.type('[aria-label="Your math answer"]', '7');
    for (let lives = 2; lives >= 0; lives--) {
        await clickText('Fire at target');
        await page.waitForSelector(`[aria-label="${lives} shields remaining"]`);
        if (lives) await clickText('Try this wave again');
    }
    await clickText('Repair and continue');
    assert.equal(await page.$eval('[aria-label="Waves cleared"]', (element) => element.getAttribute('aria-valuenow')), '3', 'Repair preserves cleared topic rounds.');
    await page.$eval('[aria-label="Your math answer"]', (input) => input.select());
    await page.type('[aria-label="Your math answer"]', '8');
    await page.keyboard.press('Enter');
    await waitText('Topic practice complete');
    assert.equal(saves, 3, 'Both modes use the same server-checked completion contract.');
    await fit();
    await clickText('Start topic quiz');
    await page.waitForFunction(() => !document.querySelector('[role="progressbar"][aria-label="Preparing your topic quiz…"]'));
    await new Promise((resolve) => setTimeout(resolve, 300));
    assert.equal(quizVisits, 1, 'A saved manual quiz opens directly.');
    assert.equal(quizGenerations, 0, 'Opening a saved manual quiz must not request AI generation.');
    assert.deepEqual(errors, []);
    console.log('PASS: arcade/survival, topic questions, target selection, keyboard controls, shields, network-safe shots, repair, combos, free answers, authoritative saves, replay, pause/background recovery, timeout and reduced motion at 1440/390/320px.');
} finally {
    const timeout = setTimeout(() => browser.process()?.kill(), 5000);
    try { await browser.close(); } finally { clearTimeout(timeout); }
}
