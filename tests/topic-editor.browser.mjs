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
    id: index + 1, prompt: `Question ${index + 1}: Explain the relationship between these algebraic expressions.` + (index === 0 ? ' Compare each variable and explain your reasoning before choosing an answer.'.repeat(20) : ''),
    type: 'multiple_choice', points: 1, status: 'published', explanation: 'Use the distributive property to simplify the expression.' + (index === 0 ? ' Combine like terms and verify the result by substitution.'.repeat(20) : ''),
    correct_answer: null, in_evaluation: true,
    choices: [{ id: index * 2 + 1, label: 'Correct option', value: 'a', is_correct: true }, { id: index * 2 + 2, label: 'Other option' + (index === 0 ? ' Compare the coefficients before simplifying.'.repeat(20) : ''), value: 'b', is_correct: false }],
}));
let empty = false;
let manual = false;
const editor = () => ({ component: 'Admin/TopicEditor', url: '/admin/topics/1/edit', version: 'editor-fixture', props: {
    ...shared,
    topic: { id: 1, title: 'Algebra and linear equations', slug: 'algebra', short_description: null, learning_objective: null, estimated_minutes: 10, order: 1, status: 'published', term_id: 1 },
    terms: [{ id: 1, name: 'Term 1' }],
    lesson: { id: 1, title: 'Algebra', introduction: 'An introduction to algebra. '.repeat(30), status: 'published', video: null,
        sections: [{ id: 1, title: 'Understanding variables', body: 'A long lesson with an unbroken expression: ' + 'x'.repeat(240) + '\nUse variables to represent unknown values.\n'.repeat(20) }, { id: 2, title: 'Solving equations', body: 'Solve each equation step by step.' }, ...Array.from({ length: 5 }, (_, index) => ({ id: index + 3, title: `Module section ${index + 3}`, body: 'Use the worked example to review algebraic expressions.' }))] },
    activity: empty ? null : { id: 1, title: 'Algebra practice', type: 'mixed', generator: 'source', generated_at: null,
        rounds: Array.from({ length: 12 }, (_, index) => ({ type: 'multiple_choice', prompt: `Practice ${index + 1}: Simplify this expression.` + (index === 0 ? ' Explain how each step preserves the equality.'.repeat(20) : ''), options: ['a', 'b'], answer: 'a' })) },
    questions: empty ? [{ ...questions[0], in_evaluation: false }] : questions,
    evaluation: { id: 1, title: 'Algebra assessment', passing_score: 60, status: 'published', questions_count: empty ? 0 : 53, generator: 'source', is_current: true },
    document: manual ? null : { name: 'algebra-module.pdf', status: 'ready', error: null, auto_publish: false },
    document_formats: ['pdf', 'docx', 'txt'], document_max_bytes: 5368709120,
    document_categories: manual ? [] : Array.from({ length: 17 }, (_, index) => ({ id: index + 1, title: `Category ${index + 1}: Algebra concepts`, status: 'published' })),
} });
const exams = { component: 'Teacher/Dashboard', url: '/teacher', version: 'editor-fixture', props: {
    ...shared, auth: { user: { ...shared.auth.user, role: 'teacher', role_label: 'Teacher', can_manage_content: false } },
    filters: {}, sections: [], students: [], pending: [], section_options: [],
    pagination: { current_page: 1, last_page: 1, total: 0 },
    pending_pagination: { current_page: 1, last_page: 1, total: 0 },
    sections_pagination: { current_page: 1, last_page: 1, total: 0 },
    summary: { sections: 1, students: 20, to_check: 0, class_average: null },
    final_exams: [
        { section_id: 1, section: 'Grade 10 Orchid', term_id: 1, term: 'Term 1', topics_count: 2,
            generate_url: '/teacher/sections/1/terms/1/final-exam', completion: { completed: 0, total: 20, ready: false }, exam: null },
        { section_id: 1, section: 'Grade 10 Orchid', term_id: 2, term: 'Term 2', topics_count: 2,
            generate_url: '/teacher/sections/1/terms/2/final-exam', completion: { completed: 20, total: 20, ready: true },
            exam: { id: 1, title: 'Algebra final exam', questions_count: 53, passing_score: 60, current: true } },
    ],
} };

const browser = await puppeteer.launch({ executablePath: process.env.PUPPETEER_EXECUTABLE_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', headless: true, args: process.env.CI ? ['--no-sandbox'] : [] });
try {
    const page = await browser.newPage();
    const errors = [];
    let editorRequests = 0;
    let writeRequests = 0;
    page.on('pageerror', (error) => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', async (request) => {
        if (request.method() !== 'GET') writeRequests++;
        const url = new URL(request.url());
        if (url.pathname.startsWith('/build/')) {
            await request.respond({ status: 200, contentType: url.pathname.endsWith('.js') ? 'text/javascript' : url.pathname.endsWith('.css') ? 'text/css' : 'font/woff2', body: readFileSync(`public${url.pathname}`) });
        } else if (url.pathname === '/admin/topics/1/edit' || url.pathname === '/teacher') {
            if (url.pathname === '/admin/topics/1/edit') editorRequests++;
            const fixture = url.pathname === '/teacher' ? exams : editor();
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
    const checkReadMore = async (scope, label) => {
        const selector = `${scope} button[aria-label="Read more ${label}"]`;
        await page.waitForSelector(selector, { visible: true });
        const controlledId = await page.$eval(selector, (button) => button.getAttribute('aria-controls'));
        const height = () => page.evaluate((id) => document.getElementById(id).getBoundingClientRect().height, controlledId);
        const collapsedHeight = await height();
        await page.$eval(selector, (button) => button.scrollIntoView({ block: 'center' }));
        await page.locator(selector).click();
        assert.ok(await height() > collapsedHeight, 'Read more must reveal the full long text.');
        const collapse = `${scope} button[aria-label="Show less ${label}"]`;
        assert.equal(await page.$eval(collapse, (button) => button.getAttribute('aria-expanded')), 'true');
        await page.focus(collapse);
        await page.keyboard.press('Enter');
        await page.waitForSelector(selector, { visible: true });
        assert.equal(await height(), collapsedHeight, 'Keyboard collapse must restore the compact preview.');
    };
    const turnEditorPage = async (direction, expected, footer = false) => {
        const navigation = footer ? 'Topic editor pages footer' : 'Topic editor pages';
        const selector = `nav[aria-label="${navigation}"] button:${direction === 'next' ? 'last' : 'first'}-child`;
        await page.$eval(selector, (button) => button.scrollIntoView({ block: 'center' }));
        await page.locator(selector).click();
        await page.waitForSelector(`#topic-${expected}`, { visible: true });
        assert.equal(await page.$$eval('[id^="topic-"]', (panels) => panels.filter((panel) => !panel.hidden).length), 1);
        assert.equal(await page.evaluate(() => document.activeElement === document.querySelector('main h2[tabindex="-1"]')), true, 'Changing the editor page must focus its heading.');
        assert.ok(await page.$eval('main h2[tabindex="-1"]', (heading) => heading.getBoundingClientRect().top >= 0 && heading.getBoundingClientRect().top < innerHeight), 'Next/Previous must return to the top of the workspace.');
    };
    for (const width of [1440, 390, 320]) {
        await page.setViewport({ width, height: 900 });
        await page.goto('http://xplora.test/admin/topics/1/edit');
        await page.waitForSelector('#topic-overview', { visible: true });
        const initialRequests = editorRequests;
        assert.equal(await page.$eval('nav[aria-label="Topic editor pages"] button:first-child', (button) => button.disabled), true);
        assert.match(await page.$eval('nav[aria-label="Topic editor pages"]', (nav) => nav.innerText), /Step 1 of 4/);
        await turnEditorPage('next', 'lesson');
        await turnEditorPage('next', 'practice', true);
        await turnEditorPage('next', 'assessment', true);
        assert.match(await page.$eval('nav[aria-label="Topic editor pages"]', (nav) => nav.innerText), /Step 4 of 4/);
        assert.equal(await page.$eval('nav[aria-label="Topic editor pages"] button:last-child', (button) => button.disabled), true);
        await turnEditorPage('previous', 'practice', true);
        await turnEditorPage('previous', 'lesson');
        await turnEditorPage('previous', 'overview');
        assert.equal(editorRequests, initialRequests, 'Editor pagination must not reload the page.');
        assert.equal(await page.$$eval('[aria-label="Document categories"] a', (links) => links.length), 6);
        await page.locator('[aria-label="Document categories"] nav button:last-child').click();
        assert.match(await page.$eval('[aria-label="Document categories"]', (node) => node.innerText), /Category 7:/);
        await overflowCheck();
        await clickSection('lesson');
        await checkReadMore('#topic-lesson', 'lesson introduction');
        await page.$eval('#topic-lesson summary', (summary) => summary.scrollIntoView({ block: 'center' }));
        await page.locator('#topic-lesson summary').click();
        await checkReadMore('#topic-lesson', 'Understanding variables');
        assert.equal(await page.$$eval('#topic-lesson > div > details', (sections) => sections.length), 3);
        await page.locator('#topic-lesson nav[aria-label="Pagination"] button:last-child').click();
        assert.match(await page.$eval('#topic-lesson', (panel) => panel.innerText), /Module section 4/);
        await page.locator('#topic-lesson nav[aria-label="Pagination"] button:first-child').click();
        await overflowCheck();
        await clickSection('practice');
        await checkReadMore('#topic-practice', 'practice prompt');
        assert.equal(await page.$$eval('[aria-label="Practice rounds"] > li', (items) => items.length), 5);
        await page.locator('#topic-practice nav button:last-child').click();
        assert.match(await page.$eval('#topic-practice', (node) => node.innerText), /Practice 6:/);
        await overflowCheck();
        await clickSection('assessment');
        await checkReadMore('#topic-assessment', 'question 1');
        await checkReadMore('#topic-assessment', 'choice');
        assert.equal(await page.$$eval('#topic-assessment li li:first-child button', (buttons) => buttons.length), 0, 'Short choices should not show unnecessary toggles.');
        assert.equal(await page.$$eval('[aria-label="Assessment questions"] > li', (items) => items.length), 5);
        assert.equal(await page.$eval('#topic-assessment details', (node) => node.open), false);
        await page.click('#topic-assessment summary');
        assert.match(await page.$eval('#topic-assessment details', (node) => node.innerText), /Answer: Correct option/);
        await checkReadMore('#topic-assessment', 'explanation');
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
        await page.goto('http://xplora.test/teacher');
        await page.waitForSelector('#final-exams-section');
        assert.equal(await page.$eval('#final-exams-section li:first-child button', (button) => button.disabled), true, 'Teachers must wait for every approved student to complete the term.');
        assert.equal(await page.$eval('#final-exams-section li:last-child button', (button) => button.disabled), true, 'A current exam must not be generated again.');
        assert.match(await page.$eval('#final-exams-section', (node) => node.innerText), /53 questions/);
        assert.equal(await page.$eval('#final-score-1-2', (input) => input.value), '60');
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
    await turnEditorPage('next', 'lesson');
    await turnEditorPage('previous', 'overview', true);
    assert.match(await page.$eval('#topic-overview input:not([type="number"])', (input) => input.value), /updated/);
    await clickSection('practice');
    assert.equal(await page.$$eval('#topic-practice button', (buttons) => buttons.some((button) => button.innerText === 'Generate')), true);
    assert.deepEqual(errors, []);
    assert.equal(writeRequests, 0, 'Page navigation must not submit forms or save content.');
    console.log('PASS: whole-editor Previous/Next and page boundaries, focus/scroll restoration, preserved edits without requests, read-more, quiz/game/category pagination and layout at 1440/390/320px.');
} finally {
    await browser.close();
}
