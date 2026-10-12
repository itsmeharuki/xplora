import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import puppeteer from 'puppeteer-core';

const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
const entry = manifest['resources/js/app.tsx'];
const shared = {
    appName: 'Xplora', errors: {}, flash: {},
    auth: { user: { id: 1, username: 'editor-tester', display_name: 'Editor Tester', role: 'content_admin', role_label: 'Content admin', can_manage_content: true, can_manage_system: false } },
};
const questions = Array.from({ length: 53 }, (_, index) => ({
    id: index + 1, prompt: `Question ${index + 1}: Explain the relationship between these algebraic expressions.`,
    type: 'multiple_choice', points: 1, status: 'published', explanation: 'Use the distributive property to simplify the expression.',
    correct_answer: null, in_evaluation: true,
    choices: [{ id: index * 2 + 1, label: 'Correct option', value: 'a', is_correct: true }, { id: index * 2 + 2, label: 'Other option', value: 'b', is_correct: false }],
}));
let empty = false;
let manual = false;
const editor = () => ({ component: 'Admin/TopicEditor', url: '/admin/topics/1/edit', version: 'editor-fixture', props: {
    ...shared,
    topic: { id: 1, title: 'Algebra and linear equations', slug: 'algebra', short_description: null, learning_objective: null, estimated_minutes: 10, order: 1, status: 'published', term_id: 1 },
    terms: [{ id: 1, name: 'Term 1' }],
    lesson: { id: 1, title: 'Algebra', introduction: 'An introduction to algebra.', status: 'published', video: null,
        sections: [{ id: 1, title: 'Understanding variables', body: 'A long lesson with an unbroken expression: ' + 'x'.repeat(240) }, { id: 2, title: 'Solving equations', body: 'Solve each equation step by step.' }] },
    activity: empty ? null : { id: 1, title: 'Algebra practice', type: 'mixed', generator: 'source', generated_at: null,
        rounds: Array.from({ length: 12 }, (_, index) => ({ type: 'multiple_choice', prompt: `Practice ${index + 1}: Simplify this expression.`, options: ['a', 'b'], answer: 'a' })) },
    questions: empty ? [{ ...questions[0], in_evaluation: false }] : questions,
    evaluation: { id: 1, title: 'Algebra assessment', passing_score: 60, status: 'published', questions_count: empty ? 0 : 53, generator: 'source', is_current: true },
    document: manual ? null : { name: 'algebra-module.pdf', status: 'ready', error: null, auto_publish: false },
    document_formats: ['pdf', 'docx', 'txt'], document_max_bytes: 5368709120,
    document_categories: manual ? [] : Array.from({ length: 17 }, (_, index) => ({ id: index + 1, title: `Category ${index + 1}: Algebra concepts`, status: 'published' })),
} });
const exams = { component: 'Admin/Assessments', url: '/admin/assessments', version: 'editor-fixture', props: {
    ...shared, filters: {}, terms: [{ id: 1, name: 'Term 1', assessments: [{ id: 1, title: 'Algebra final exam', passing_score: 60, status: 'published', questions_count: 53,
        questions: questions.map((question) => ({ ...question, answer: 'Correct option' })) }] }],
} };

const browser = await puppeteer.launch({ executablePath: process.env.PUPPETEER_EXECUTABLE_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', headless: true });
try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', async (request) => {
        const url = new URL(request.url());
        if (url.pathname.startsWith('/build/')) {
            await request.respond({ status: 200, contentType: url.pathname.endsWith('.js') ? 'text/javascript' : url.pathname.endsWith('.css') ? 'text/css' : 'font/woff2', body: readFileSync(`public${url.pathname}`) });
        } else if (url.pathname === '/admin/topics/1/edit' || url.pathname === '/admin/assessments') {
            const fixture = url.pathname === '/admin/assessments' ? exams : editor();
            const data = JSON.stringify(fixture).replace(/</g, '\\u003c');
            await request.respond({ status: 200, contentType: 'text/html', body: `<html><head><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/build/${entry.css[0]}"></head><body><script data-page="app" type="application/json">${data}</script><div id="app"></div><script type="module" src="/build/${entry.file}"></script></body></html>` });
        } else {
            await request.respond({ status: 200, body: '' });
        }
    });
    const overflowCheck = async () => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, 'Content must fit the viewport.');
    const clickSection = async (value) => {
        await page.click(`button[aria-controls="topic-${value}"]`);
        await page.waitForSelector(`#topic-${value}`, { visible: true });
        assert.equal(await page.$$eval('[id^="topic-"]', (panels) => panels.filter((panel) => !panel.hidden).length), 1, 'Only the selected section should be visible.');
    };
    for (const width of [1440, 390, 320]) {
        await page.setViewport({ width, height: 900 });
        await page.goto('http://xplora.test/admin/topics/1/edit');
        await page.waitForSelector('#topic-overview', { visible: true });
        assert.equal(await page.$$eval('[aria-label="Document categories"] a', (links) => links.length), 6);
        await page.locator('[aria-label="Document categories"] nav button:last-child').click();
        assert.match(await page.$eval('[aria-label="Document categories"]', (node) => node.innerText), /Category 7:/);
        await overflowCheck();
        await clickSection('lesson');
        await page.click('#topic-lesson summary');
        await overflowCheck();
        await clickSection('practice');
        assert.equal(await page.$$eval('[aria-label="Practice rounds"] > li', (items) => items.length), 5);
        await page.locator('#topic-practice nav button:last-child').click();
        assert.match(await page.$eval('#topic-practice', (node) => node.innerText), /Practice 6:/);
        await overflowCheck();
        await clickSection('assessment');
        assert.equal(await page.$$eval('[aria-label="Assessment questions"] > li', (items) => items.length), 5);
        assert.equal(await page.$eval('#topic-assessment details', (node) => node.open), false);
        await page.click('#topic-assessment summary');
        assert.match(await page.$eval('#topic-assessment details', (node) => node.innerText), /Answer: Correct option/);
        await page.focus('#topic-assessment summary');
        await page.keyboard.press('Space');
        assert.equal(await page.$eval('#topic-assessment details', (node) => node.open), false, 'Answers must also be collapsible with the keyboard.');
        if (width !== 320) await page.screenshot({ path: join(tmpdir(), `xplora-assessment-${width}.png`), fullPage: true });
        await page.locator('#topic-assessment nav button:last-child').click();
        assert.match(await page.$eval('#topic-assessment', (node) => node.innerText), /Question 6:/);
        for (let index = 0; index < 9; index++) await page.locator('#topic-assessment nav button:last-child').click();
        assert.equal(await page.$$eval('[aria-label="Assessment questions"] > li', (items) => items.length), 3);
        assert.equal(await page.$eval('#topic-assessment nav button:last-child', (button) => button.disabled), true);
        assert.equal(await page.$$eval('#topic-assessment button', (buttons) => buttons.some((button) => /generate/i.test(button.innerText))), false);
        await overflowCheck();
        await page.goto('http://xplora.test/admin/assessments');
        await page.waitForSelector('main details summary');
        await page.click('main details summary');
        assert.equal(await page.$$eval('[aria-label="Assessment questions"] > li', (items) => items.length), 5);
        await page.locator('main nav[aria-label="Pagination"] button:last-child').click();
        assert.match(await page.$eval('[aria-label="Assessment questions"]', (node) => node.innerText), /Question 6:/);
        await overflowCheck();
    }
    empty = true;
    await page.goto('http://xplora.test/admin/topics/1/edit');
    await clickSection('assessment');
    assert.match(await page.$eval('#topic-assessment', (node) => node.innerText), /No questions are ready yet/);
    await clickSection('practice');
    assert.match(await page.$eval('#topic-practice', (node) => node.innerText), /Practice rounds will appear/);
    manual = true;
    await page.goto('http://xplora.test/admin/topics/1/edit');
    await page.waitForSelector('#topic-overview', { visible: true });
    await page.type('#topic-overview input:not([type="number"])', ' updated');
    await clickSection('lesson');
    await clickSection('overview');
    assert.match(await page.$eval('#topic-overview input:not([type="number"])', (input) => input.value), /updated/);
    await clickSection('practice');
    assert.equal(await page.$$eval('#topic-practice button', (buttons) => buttons.some((button) => button.innerText === 'Generate')), true);
    assert.deepEqual(errors, []);
    console.log('PASS: populated module tabs, quiz/game/category pagination, answer disclosure, empty states, preserved form edits, final exams, and responsive layout at 1440/390/320px.');
} finally {
    await browser.close();
}
