import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import puppeteer from 'puppeteer-core';

const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
const entry = manifest['resources/js/app.tsx'];
const rounds = [
    { index: 0, prompt: 'Find the missing value: 2x + 4 = 10', type: 'multiple_choice', options: ['x = 3', 'x = 4', 'x = 7'] },
    { index: 1, prompt: 'A shape with three sides.', type: 'multiple_choice', options: ['Triangle', 'Square'] },
    { index: 2, prompt: 'Every rectangle has four equal sides.', type: 'true_false', options: ['True', 'False'] },
    { index: 3, prompt: 'Restore the energy: 3 + 4', type: 'multiple_choice', options: ['5', '6', '7'] },
];
const correct = ['x = 3', 'Triangle', 'False', '7'];
const data = {
    component: 'Learning/Topic', url: '/learn/term/math', version: 'quest-fixture',
    props: {
        appName: 'Xplora', errors: {}, flash: {},
        auth: { user: { id: 1, username: 'explorer', display_name: 'Explorer', role: 'student', role_label: 'Student', can_take_quizzes: true } },
        term: { name: 'Term 1', slug: 'term' },
        topic: { id: 1, title: 'Math adventure', slug: 'math', short_description: 'Discover connections.', learning_objective: 'Practice math.', estimated_minutes: 10, position: 1, total: 1 },
        lesson: { id: 1, title: 'Math', introduction: 'Explore patterns.', sections: [], videos: [] },
        evaluation: null,
        activity: { id: 1, title: 'Algebra forest', instructions: null, rounds, passing_percentage: 75,
            boards: [{ round_indexes: [0, 1, 2], tiles: ['False', 'x = 3', 'Triangle'] }, { round_indexes: [3], tiles: ['7'] }],
            revision: 'a'.repeat(64), check_url: '/learn/term/math/activity/check',
            flashcards: [{ card_id: 1, term: 'What does x represent?', definition: 'An unknown value.', hint: 'Think of a missing number.' }],
        },
        progress: { started: true, lesson_viewed: true, evaluation_completed: false, activity_completed: false, completed: false, best_score: 0, activity_best_score: 0, attempts_count: 0 },
        note: { drawing: null, updated_at: null, save_url: '/notes' }, navigation: { previous: null, next: null },
    },
};
const browser = await puppeteer.launch({ executablePath: process.env.PUPPETEER_EXECUTABLE_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', headless: true, args: process.env.CI ? ['--no-sandbox'] : [] });
try {
    const page = await browser.newPage();
    const errors = [];
    let moves = 0;
    let saves = 0;
    page.on('pageerror', (error) => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', async (request) => {
        const url = new URL(request.url());
        if (url.pathname.startsWith('/build/')) {
            await request.respond({ status: 200, contentType: url.pathname.endsWith('.js') ? 'text/javascript' : url.pathname.endsWith('.css') ? 'text/css' : 'font/woff2', body: readFileSync('public' + url.pathname) });
        } else if (request.method() === 'POST' && url.pathname.endsWith('/activity/check')) {
            const payload = JSON.parse(request.postData());
            assert.equal(payload.revision, 'a'.repeat(64));
            moves++;
            await request.respond({ status: moves === 1 ? 503 : 200, contentType: 'application/json', body: JSON.stringify(moves === 1
                ? { message: 'Connection interrupted. Your stars are safe.' }
                : { correct: payload.answer === correct[payload.round], explanation: payload.answer === correct[payload.round] ? 'Check the original equation to verify the match.' : null }) });
        } else if (request.method() === 'POST' && url.pathname.endsWith('/activity')) {
            saves++;
            assert.deepEqual(JSON.parse(request.postData()).answers, { 0: 'x = 3', 1: 'Triangle', 2: 'False', 3: '7' });
            await request.respond({ status: saves === 1 ? 503 : 200, contentType: 'application/json', body: JSON.stringify(saves === 1
                ? { message: 'Saving interrupted. Please retry.' }
                : { result: { score: 4, total: 4, percentage: 100, completed: true, correct: [true, true, true, true] }, topic_completed: false }) });
        } else if (url.pathname === '/learn/term/math') {
            await request.respond({ status: 200, contentType: 'text/html; charset=utf-8', body: '<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' + entry.css.map((css) => '<link rel="stylesheet" href="/build/' + css + '">').join('') + '</head><body><script data-page="app" type="application/json">' + JSON.stringify(data).replace(/</g, '\\u003c') + '</script><div id="app"></div><script type="module" src="/build/' + entry.file + '"></script></body></html>' });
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
        await page.setViewport({ width, height: 1000 });
        await page.goto('http://127.0.0.1/learn/term/math');
        await page.waitForSelector('.arcade-shell');
        await clickText('Play Memory Trail');
        await page.waitForSelector('.quest-shell');
        await fits();
        assert.equal(await page.$$eval('.quest-island:disabled', (items) => items.length), 1);
        await page.$eval('.quest-shell', (element) => element.scrollIntoView());
        await (await page.$('.quest-shell')).screenshot({ path: join(tmpdir(), 'xplora-adventure-map-' + width + '.png') });
        await clickText('Explore discovery cards');
        await page.waitForSelector('.quest-discovery-card');
        await page.click('.quest-discovery-card');
        assert.ok(await page.$eval('.quest-discovery-card', (element) => element.textContent.includes('An unknown value.')));
        await clickText('Trail map');
        await clickText('Start adventure');
        await page.waitForSelector('[data-card-id="trail-0"]');
        await fits();
        assert.equal(await page.$eval('[data-card-id="trail-0"]', (element) => element.textContent.includes('2x')), false, 'Unrevealed card hides the clue');
        await (await page.$('.quest-shell')).screenshot({ path: join(tmpdir(), 'xplora-adventure-board-' + width + '.png') });
    }
    const turn = async (id) => { await page.click('[data-card-id="' + id + '"]'); };
    await turn('trail-0'); await turn('energy-0-1');
    await page.waitForSelector('[role="alert"]');
    assert.equal(await page.$$eval('.quest-card.is-matched', (items) => items.length), 0);
    await turn('trail-0'); await turn('energy-0-0');
    await page.waitForFunction(() => [...document.querySelectorAll('button')].some((item) => item.textContent.includes('Turn cards back')));
    await clickText('Turn cards back');
    await page.focus('[data-card-id="trail-0"]');
    await page.keyboard.press('Enter');
    await turn('energy-0-1');
    await page.waitForFunction(() => document.querySelectorAll('.quest-card.is-matched').length === 2);
    await turn('trail-1'); await turn('energy-0-2');
    await page.waitForFunction(() => document.querySelectorAll('.quest-card.is-matched').length === 4);
    assert.ok(await page.$eval('.quest-combo', (element) => element.textContent.includes('Combo ×2')));
    await turn('trail-2'); await turn('energy-0-0');
    await page.waitForFunction(() => document.querySelectorAll('.quest-card.is-matched').length === 6);
    await clickText('Explore the next trail');
    await page.waitForSelector('[data-card-id="trail-3"]');
    assert.equal(await page.$$eval('.quest-card', (items) => items.length), 2, 'Last board supports fewer than three pairs');
    await turn('trail-3'); await turn('energy-1-0');
    await page.waitForFunction(() => document.querySelectorAll('.quest-card.is-matched').length === 2);
    await clickText('Claim adventure badge');
    await page.waitForSelector('[role="alert"]');
    assert.equal(await page.$$eval('.quest-card.is-matched', (items) => items.length), 2, 'Save failure preserves matches');
    await clickText('Claim adventure badge');
    await page.waitForSelector('.quest-finish');
    assert.equal(saves, 2);
    await fits();
    await (await page.$('.quest-shell')).screenshot({ path: join(tmpdir(), 'xplora-adventure-reward-320.png') });
    await clickText('Begin a new adventure');
    assert.ok(await page.$('.quest-map'));
    assert.ok(await page.$eval('[aria-label="Adventure rewards"]', (element) => element.textContent.includes('0/4 stars')));
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    await clickText('Start adventure');
    assert.ok(await page.$eval('.quest-card-inner', (element) => parseFloat(getComputedStyle(element).transitionDuration) < 0.001));
    assert.deepEqual(errors, []);
    console.log('PASS: responsive map, discovery cards, hidden pairs, keyboard play, wrong-pair recovery, network retries, combos, partial boards, saved completion, replay and reduced motion at 1440/390/320px.');
} finally {
    const closeTimeout = setTimeout(() => browser.process()?.kill(), 5000);
    try { await browser.close(); } finally { clearTimeout(closeTimeout); }
}
