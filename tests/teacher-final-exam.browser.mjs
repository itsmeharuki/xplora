import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import puppeteer from 'puppeteer-core';

const entry = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'))['resources/js/app.tsx'];
const pagination = { current_page: 1, last_page: 1, total: 0 };
const row = (section, term, completed, total, exam = null) => ({
    section_id: section, section: `Grade 10 · Section ${section}`, term_id: term, term: `Term ${term}`,
    topics_count: 20, generate_url: `/teacher/sections/${section}/terms/${term}/final-exam`,
    completion: { completed, total, ready: total > 0 && completed === total }, exam,
});
const fixture = {
    component: 'Teacher/Dashboard', url: '/teacher', version: 'teacher-final-exam-gate',
    props: {
        appName: 'Xplora', errors: {}, flash: {},
        auth: { user: { id: 1, username: 'teacher', display_name: 'Teacher', role: 'teacher', role_label: 'Teacher', can_take_quizzes: false } },
        sections: [], students: [], pending: [], filters: {}, section_options: [],
        pagination, sections_pagination: pagination, pending_pagination: pagination,
        summary: { sections: 2, students: 2, to_check: 0, class_average: null },
        final_exams: [
            row(1, 1, 0, 1, { id: 1, title: 'Term 1 final exam', questions_count: 800, passing_score: 60, current: true }),
            row(1, 2, 1, 1), row(1, 3, 0, 0),
            row(2, 1, 1, 1, { id: 2, title: 'Term 1 final exam', questions_count: 800, passing_score: 60, current: false }),
        ],
    },
};
const browser = await puppeteer.launch({ executablePath: process.env.PUPPETEER_EXECUTABLE_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', headless: true, args: process.env.CI ? ['--no-sandbox'] : [] });
try {
    const page = await browser.newPage();
    const errors = [];
    const requests = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', async (request) => {
        const url = new URL(request.url());
        if (url.pathname.startsWith('/build/')) {
            await request.respond({ status: 200, contentType: url.pathname.endsWith('.js') ? 'application/javascript' : url.pathname.endsWith('.css') ? 'text/css' : 'font/woff2', body: readFileSync('public' + url.pathname) });
        } else if (request.method() === 'POST' && url.pathname.endsWith('/final-exam')) {
            requests.push(url.pathname);
            await request.respond({ status: 202, contentType: 'application/json', body: JSON.stringify({ id: 'exam-job' }) });
        } else if (url.pathname.startsWith('/generation/')) {
            await request.respond({ status: 200, contentType: 'application/json', body: JSON.stringify({ status: 'completed', progress: 100 }) });
        } else if (request.headers()['x-inertia']) {
            await request.respond({ status: 200, contentType: 'application/json', headers: { 'X-Inertia': 'true' }, body: JSON.stringify(fixture) });
        } else {
            await request.respond({ status: 200, contentType: 'text/html; charset=utf-8', body: `<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/build/${entry.css[0]}"></head><body><script data-page="app" type="application/json">${JSON.stringify(fixture).replace(/</g, '\\u003c')}</script><div id="app"></div><script type="module" src="/build/${entry.file}"></script></body></html>` });
        }
    });
    for (const width of [1440, 390, 320]) {
        await page.setViewport({ width, height: 1000 });
        await page.goto('http://teacher.test/teacher');
        await page.waitForSelector('#final-exams-section li');
        const controls = await page.$$eval('#final-exams-section li', (items) => items.map((item) => ({
            label: item.querySelector('button').textContent.trim(), disabled: item.querySelector('button').disabled, copy: item.textContent,
        })));
        assert.equal(controls[0].disabled, true, 'An existing saved exam cannot bypass an incomplete section.');
        assert.equal(controls[0].label, 'Complete section first');
        assert.ok(!controls[0].copy.includes('Exam ready'));
        assert.equal(controls[1].disabled, false, 'Completion in Term 2 is independent of Term 1.');
        assert.equal(controls[2].disabled, true, 'An empty section cannot generate an exam.');
        assert.equal(controls[3].disabled, false, 'A complete section can update its term exam.');
        assert.ok(!await page.evaluate(() => document.body.textContent.includes('You can prepare the exam now')));
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
        await page.$eval('#final-exams-section li button', (button) => button.click());
        assert.equal(requests.length, 0);
    }
    await page.$eval('#final-exams-section li:nth-child(2) button', (button) => button.click());
    await page.waitForFunction(() => document.body.textContent.includes('Preparing the final exam') || !document.querySelector('#final-exams-section li:nth-child(2) button')?.disabled);
    await new Promise((resolve) => setTimeout(resolve, 300));
    assert.deepEqual(requests, ['/teacher/sections/1/terms/2/final-exam']);
    assert.deepEqual(errors, []);
    console.log('PASS: incomplete and empty sections locked, saved exams cannot bypass completion, term/section isolation, and the correct generation endpoint at 1440/390/320px.');
} finally {
    await browser.close();
}
