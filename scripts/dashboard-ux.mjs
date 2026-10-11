import assert from 'node:assert/strict';
import { join } from 'node:path';
import puppeteer from 'puppeteer-core';

// Uses existing demo accounts. Fixtures only replace browser responses;
// this test never resets data or submits curriculum, profile or learning changes.
const base = process.argv[2] || 'http://localhost:8000';
const browser = await puppeteer.launch({
    executablePath: process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    headless: true,
    args: ['--disable-gpu', '--disable-save-password-bubble'],
});
const problems = [];
let passed = 0;

function check(name, condition) {
    assert.ok(condition, name);
    passed++;
    console.log(`PASS ${name}`);
}

async function fill(page, selector, value) {
    await page.$eval(selector, (input, text) => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(input, text);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }, value);
}

async function noOverflow(page, name) {
    await page.evaluate(() => document.fonts.ready);
    await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await page.waitForFunction(() => document.documentElement.scrollWidth <= innerWidth + 1, { timeout: 2500 }).catch(() => {});
    const overflow = await page.evaluate(() => ({
        width: innerWidth,
        scrollWidth: document.documentElement.scrollWidth,
        elements: [...document.querySelectorAll('body *')].filter((element) => {
            const rect = element.getBoundingClientRect();
            return rect.width > 0 && rect.right > innerWidth + 1 && !element.closest('[aria-hidden="true"]');
        }).slice(0, 12).map((element) => ({ tag: element.tagName, class: element.className, right: element.getBoundingClientRect().right, display: getComputedStyle(element).display, text: element.textContent.slice(0, 80) })),
    }));
    if (overflow.scrollWidth > overflow.width + 1) {
        console.log(JSON.stringify(overflow));
        if (process.env.DASHBOARD_SCREENSHOT_DIR) await page.screenshot({ path: join(process.env.DASHBOARD_SCREENSHOT_DIR, 'dashboard-overflow.png'), fullPage: true });
    }
    check(name, overflow.scrollWidth <= overflow.width + 1);
}

async function renderFixture(page, snapshot, props, name) {
    const payload = structuredClone(snapshot.payload);
    payload.props = { ...payload.props, ...props };
    payload.url = `${snapshot.path}?ux_fixture=${name}`;
    const html = snapshot.html.replace(
        /(<script[^>]*data-page="app"[^>]*>)[\s\S]*?(<\/script>)/,
        (_, start, end) => start + JSON.stringify(payload).replace(/</g, '\\u003c') + end,
    );
    const intercept = async (request) => {
        if (request.isNavigationRequest() && request.frame() === page.mainFrame()) {
            await request.respond({ status: 200, contentType: 'text/html', body: html });
        } else {
            await request.continue();
        }
    };
    await page.setRequestInterception(true);
    page.on('request', intercept);
    try {
        await page.goto(`${base}${payload.url}`, { waitUntil: 'networkidle0' });
        await page.waitForSelector('main h1');
    } finally {
        page.off('request', intercept);
        await page.setRequestInterception(false);
    }
}

try {
    for (const account of [
        { username: 'admin', path: '/admin', heading: 'Admin dashboard' },
        { username: 'content', path: '/admin', heading: 'Admin dashboard' },
        { username: 'teacher', path: '/teacher', heading: 'Teacher dashboard' },
        { username: 'student', path: '/dashboard' },
    ].filter((account) => !process.env.DASHBOARD_TEST_ACCOUNTS || process.env.DASHBOARD_TEST_ACCOUNTS.split(',').includes(account.username))) {
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        page.on('pageerror', (error) => problems.push(`${account.username}: ${error.message}`));
        page.on('console', (message) => {
            if (message.type() === 'error') problems.push(`${account.username}: ${message.text()}`);
        });
        page.on('response', (response) => {
            if (response.url().startsWith(base) && response.status() >= 400) {
                problems.push(`${account.username}: HTTP ${response.status()} ${response.url()}`);
            }
        });
        await page.setViewport({ width: 1280, height: 900 });
        await page.goto(`${base}/login`, { waitUntil: 'networkidle0' });
        await fill(page, 'input[name="username"]', account.username);
        await fill(page, 'input[name="password"]', process.env.DEMO_PASSWORD || 'password');
        await page.click('button[type="submit"]');
        await page.waitForFunction((path) => location.pathname === path, {}, account.path);
        await page.goto(`${base}${account.path}`, { waitUntil: 'networkidle0' });
        await page.waitForSelector('main h1');
        check(`${account.username}: dashboard renders`, !account.heading || await page.$eval('main h1', (h1, heading) => h1.textContent === heading, account.heading));
        await noOverflow(page, `${account.username}: desktop fits`);

        const snapshot = {
            path: account.path,
            html: await page.content(),
            payload: await page.$eval('script[data-page="app"]', (script) => JSON.parse(script.textContent)),
        };
        const destinations = await page.$$eval('aside nav a', (links) => links.map((link) => link.getAttribute('href')));
        check(`${account.username}: navigation stays compact`, await page.$$eval('aside nav a', (links) => links.every((link) => link.textContent.trim().split(/\s+/).length === 1 && link.getBoundingClientRect().height < 60)));

        const wasOpen = await page.$eval('main details', (details) => details.open);
        await page.focus('main details summary');
        await page.keyboard.press('Space');
        check(`${account.username}: guide toggles with keyboard`, await page.$eval('main details', (details) => details.open) !== wasOpen);

        for (const width of [390, 320]) {
            await page.setViewport({ width, height: 844 });
            await noOverflow(page, `${account.username}: ${width}px dashboard fits`);
            await page.click('button[aria-controls="workspace-menu"]');
            await page.waitForSelector('#workspace-menu');
            const menuDestinations = await page.$$eval('#workspace-menu a', (links) => links.map((link) => link.getAttribute('href')));
            check(`${account.username}: ${width}px menu exposes all destinations`, destinations.every((href) => menuDestinations.includes(href)));
            await noOverflow(page, `${account.username}: ${width}px menu fits`);
            await page.keyboard.press('Escape');
            check(`${account.username}: Escape closes menu and restores focus`, await page.evaluate(() => !document.querySelector('#workspace-menu') && document.activeElement?.getAttribute('aria-controls') === 'workspace-menu'));
        }

        await page.click('button[aria-controls="workspace-menu"]');
        await page.click('#workspace-menu a[href="/profile"]');
        await page.waitForFunction(() => location.pathname === '/profile');
        check(`${account.username}: mobile menu navigates and closes`, await page.$('#workspace-menu') === null);

        await page.goto(`${base}${account.path}?search=dashboard-ux-no-match`, { waitUntil: 'networkidle0' });
        check(`${account.username}: filtered dashboard stays selected`, await page.$eval('aside nav a[aria-current="page"]', (link, path) => link.getAttribute('href') === path, account.path));
        await page.focus('a[href="#main-content"]');
        await page.keyboard.press('Enter');
        check(`${account.username}: skip link focuses content`, await page.evaluate(() => document.activeElement?.id === 'main-content'));

        if (process.env.DASHBOARD_SCREENSHOT_DIR) {
            await page.goto(`${base}${account.path}`, { waitUntil: 'networkidle0' });
            await page.setViewport({ width: 390, height: 844 });
            await page.screenshot({ path: join(process.env.DASHBOARD_SCREENSHOT_DIR, `${account.username}-dashboard.png`), fullPage: true });
        }

        if (account.username === 'content' || account.username === 'admin') {
            await page.goto(`${base}/admin`, { waitUntil: 'networkidle0' });
            check(`${account.username}: student metric opens progress`, await page.$('main a[href="/admin/students"]') !== null);
            check(`${account.username}: user management respects role`, (await page.$('main a[href="/admin/users"]') !== null) === (account.username === 'admin'));
            await page.click('main a[href="/admin/students"]');
            await page.waitForFunction(() => location.pathname === '/admin/students');
            check(`${account.username}: student progress is accessible`, await page.$eval('main h1', (h1) => h1.textContent === 'Student progress'));

            if (account.username === 'admin') {
                await page.goto(`${base}/admin/users`, { waitUntil: 'networkidle0' });
                const usersSnapshot = {
                    path: '/admin/users',
                    html: await page.content(),
                    payload: await page.$eval('script[data-page="app"]', (script) => JSON.parse(script.textContent)),
                };
                check('admin: account list excludes administrators and self', usersSnapshot.payload.props.users.every((user) => ['student', 'teacher'].includes(user.role) && user.id !== usersSnapshot.payload.props.auth.user.id));
                check('admin: account review appears before teacher setup', await page.evaluate(() => {
                    const account = document.querySelector('main [data-account]');
                    const setup = document.querySelector('main details');
                    return setup && !setup.open && (!account || !!(account.compareDocumentPosition(setup) & Node.DOCUMENT_POSITION_FOLLOWING));
                }));
                await page.$eval('[aria-label="Account status"]', (group) => [...group.querySelectorAll('button')].find((button) => button.textContent.startsWith('Pending')).click());
                await page.waitForFunction(() => new URLSearchParams(location.search).get('status') === 'pending');
                check('admin: pending filter is visibly selected', await page.$eval('[aria-label="Account status"] button[aria-pressed="true"]', (button) => button.textContent.startsWith('Pending')));
                await fill(page, 'main input[type="search"]', 'ux-no-account');
                await page.$eval('main input[type="search"]', (input) => input.form.requestSubmit());
                await page.waitForFunction(() => new URLSearchParams(location.search).get('search') === 'ux-no-account');
                check('admin: search preserves approval filter', new URL(page.url()).searchParams.get('status') === 'pending');
                await page.$eval('main input[type="search"]', (input) => [...input.form.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Clear').click());
                await page.waitForFunction(() => !new URLSearchParams(location.search).has('search'));
                check('admin: clearing search preserves approval filter', new URL(page.url()).searchParams.get('status') === 'pending');

                const userBase = { display_name: null, role: 'student', role_label: 'Student', email: null, id_number: '2026-1234', grade_level: 'Grade 10', section: 'Amarillo', topics_completed: 0, sections: [], last_login_at: null, created_at: 'Oct 11, 2026' };
                const reviewUsers = [
                    { ...userBase, id: 987001, username: 'waiting-one', display_name: 'LongName'.repeat(12), email: `${'long'.repeat(40)}@example.test`, section: 'LongSection'.repeat(7), approval_status: 'pending' },
                    { ...userBase, id: 987002, username: 'waiting-two', approval_status: 'pending' },
                    { ...userBase, id: 987003, username: 'accepted-student', approval_status: 'approved' },
                    { ...userBase, id: 987004, username: 'rejected-student', approval_status: 'rejected' },
                ];
                await renderFixture(page, usersSnapshot, { users: reviewUsers, summary: { pending: 2, approved: 1, rejected: 1 }, filters: { status: 'all', search: '' }, pagination: { current_page: 1, last_page: 1, total: 4 } }, 'account-review');
                check('admin: pending accounts show decisions and a disabled sign-in explanation', await page.$eval('[data-account="waiting-one"]', (row) => row.textContent.includes('Cannot sign in yet') && row.querySelector('[aria-label="Accept waiting-one"]') !== null && row.querySelector('[aria-label="Reject waiting-one"]') !== null));
                check('admin: active and rejected accounts have clear states', await page.evaluate(() => document.querySelector('[data-account="accepted-student"]').textContent.includes('Active') && document.querySelector('[data-account="rejected-student"]').textContent.includes('Sign-in is disabled')));
                for (const width of [1280, 390, 320]) {
                    await page.setViewport({ width, height: 900 });
                    await noOverflow(page, `admin: ${width}px account list and long details fit`);
                }

                const decisions = [];
                const interceptReview = async (request) => {
                    if (request.method() === 'PATCH' && /\/admin\/users\/\d+\/approval$/.test(new URL(request.url()).pathname)) {
                        const id = Number(new URL(request.url()).pathname.split('/')[3]);
                        const status = JSON.parse(request.postData()).approval_status;
                        decisions.push({ id, status });
                        const response = structuredClone(usersSnapshot.payload);
                        response.props.users = reviewUsers.map((user) => user.id === id ? { ...user, approval_status: status } : user);
                        response.props.summary = { pending: 0, approved: 0, rejected: 0 };
                        for (const user of response.props.users) response.props.summary[user.approval_status]++;
                        response.props.filters = { status: 'all', search: '' };
                        response.props.pagination = { current_page: 1, last_page: 1, total: 4 };
                        response.url = '/admin/users';
                        await new Promise((resolve) => setTimeout(resolve, 300));
                        await request.respond({ status: 200, contentType: 'application/json', headers: { 'X-Inertia': 'true' }, body: JSON.stringify(response) });
                    } else {
                        await request.continue();
                    }
                };
                await page.setRequestInterception(true);
                page.on('request', interceptReview);
                try {
                    await page.click('[aria-label="Reject waiting-one"]');
                    await page.waitForSelector('[role="dialog"]');
                    check('admin: reject confirmation focuses Cancel', await page.evaluate(() => document.activeElement?.textContent.trim() === 'Cancel'));
                    await page.keyboard.down('Shift');
                    await page.keyboard.press('Tab');
                    await page.keyboard.up('Shift');
                    check('admin: reject confirmation keeps keyboard focus inside', await page.evaluate(() => document.querySelector('[role="dialog"]').contains(document.activeElement)));
                    await page.keyboard.press('Escape');
                    check('admin: Escape cancels rejection and restores focus', await page.evaluate(() => !document.querySelector('[role="dialog"]') && document.activeElement?.getAttribute('aria-label') === 'Reject waiting-one'));
                    check('admin: cancelling rejection sends no decision', decisions.length === 0);
                    await page.click('[aria-label="Accept waiting-one"]');
                    await page.waitForFunction(() => !document.querySelector('[data-account="waiting-one"] [aria-label="Accept waiting-one"]'));
                    check('admin: Accept sends the correct decision and shows Active', decisions.length === 1 && decisions[0].id === 987001 && decisions[0].status === 'approved' && await page.$eval('[data-account="waiting-one"]', (row) => row.textContent.includes('Active')));
                    reviewUsers[0].approval_status = 'approved';
                    await page.click('[aria-label="Reject waiting-two"]');
                    await page.waitForSelector('[role="dialog"]');
                    await noOverflow(page, 'admin: reject confirmation fits mobile');
                    await page.$eval('[role="dialog"]', (dialog) => [...dialog.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Reject account').click());
                    await page.waitForFunction(() => !document.querySelector('[role="dialog"]') && document.querySelector('[data-account="waiting-two"]').textContent.includes('Sign-in is disabled'));
                    check('admin: confirmed rejection sends the correct decision and closes dialog', decisions.length === 2 && decisions[1].id === 987002 && decisions[1].status === 'rejected');
                    if (process.env.DASHBOARD_SCREENSHOT_DIR) await page.screenshot({ path: join(process.env.DASHBOARD_SCREENSHOT_DIR, 'admin-users-mobile.png'), fullPage: true });
                } finally {
                    page.off('request', interceptReview);
                    await page.setRequestInterception(false);
                }

                for (const [name, stats, action] of [
                    ['no-terms', { terms: 0, published_topics: 0, draft_topics: 0 }, 'Create your first term'],
                    ['no-topics', { terms: 1, published_topics: 0, draft_topics: 0 }, 'Add a topic'],
                    ['draft-topics', { terms: 1, published_topics: 0, draft_topics: 2 }, 'Manage draft topics'],
                    ['published', { terms: 1, published_topics: 2, draft_topics: 0 }, 'View student progress'],
                ]) {
                    await renderFixture(page, snapshot, { stats: { ...snapshot.payload.props.stats, ...stats } }, name);
                    check(`admin: ${name} suggests correct next step`, await page.$eval('section[aria-labelledby="admin-next-heading"] a', (link, text) => link.textContent.trim() === text, action));
                }
            }
        }

        if (account.username === 'student') {
            const term = { id: 1, name: 'Term 1', slug: 'term-1', completed: 0, total: 2, percentage: 0 };
            const target = { term: { name: 'Term 1', slug: 'term-1' }, topic: { title: 'First lesson', slug: 'first-lesson' }, estimated_minutes: 10 };
            await renderFixture(page, snapshot, { terms: [term], continue: target, recentActivity: [], needsReview: [], assessments: [] }, 'first-visit');
            check('student: first visit has an expanded guide and explicit start', await page.evaluate(() => document.querySelector('main details').open && document.querySelector('section[aria-labelledby="continue-heading"] a').textContent.includes('Start this lesson')));
            await renderFixture(page, snapshot, { welcome: 'LongName'.repeat(20), terms: [term], continue: { ...target, term: { ...target.term, name: 'LongTerm'.repeat(15) }, topic: { ...target.topic, title: 'LongTopic'.repeat(20) } }, recentActivity: [] }, 'long-titles');
            await page.setViewport({ width: 320, height: 844 });
            await noOverflow(page, 'student: long names and lesson titles fit mobile');
            await renderFixture(page, snapshot, { terms: [{ ...term, completed: 2, percentage: 100 }], continue: target, needsReview: [] }, 'completed');
            check('student: completed course offers revision instead of unfinished lesson', await page.$eval('section[aria-labelledby="continue-heading"] a', (link) => link.getAttribute('href') === '/learn' && link.textContent.includes('Revisit lessons')));
            await renderFixture(page, snapshot, { terms: [], continue: null, recentActivity: [], needsReview: [], assessments: [] }, 'empty');
            check('student: empty course explains where lessons will appear', await page.$eval('#continue-heading', (heading) => heading.textContent.includes('coming soon')));
            await page.click('a[href="#assessment-section"]');
            check('student: assessment shortcut reaches a real section', await page.evaluate(() => document.activeElement?.id === 'assessment-section'));
            await noOverflow(page, 'student: empty course fits mobile');
        }

        if (account.username === 'teacher') {
            await page.goto(`${base}/teacher`, { waitUntil: 'networkidle0' });
            await fill(page, 'input[aria-label="Find a submission"]', 'ux-no-submission');
            await page.$eval('#submissions-section form', (form) => form.requestSubmit());
            await page.waitForFunction(() => new URLSearchParams(location.search).get('pending_search') === 'ux-no-submission');
            await fill(page, 'input[aria-label="Find a student"]', 'ux-no-student');
            await page.$eval('#students-section form', (form) => form.requestSubmit());
            await page.waitForFunction(() => new URLSearchParams(location.search).get('search') === 'ux-no-student');
            check('teacher: student search preserves submission filter', new URL(page.url()).searchParams.get('pending_search') === 'ux-no-submission');
            await page.$eval('#students-section form', (form) => [...form.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Clear').click());
            await page.waitForFunction(() => !new URLSearchParams(location.search).has('search'));
            check('teacher: clearing student search preserves other filter', new URL(page.url()).searchParams.get('pending_search') === 'ux-no-submission');
            const emptyPage = { current_page: 1, last_page: 1, total: 0 };
            await renderFixture(page, snapshot, {
                sections: [{ id: 1, name: 'LongSection'.repeat(20), grade_level: 'Grade 10', students: 1 }],
                students: [{ id: 1, name: 'LongName'.repeat(20), username: 'student', avatar: null, id_number: null, grade_level: 'Grade 10', section: 'LongSection'.repeat(20), completed_topics: 1, topics_total: 4, percentage: 25, evaluations_taken: 1, evaluations_average: 60, assessments_taken: 0, assessments_average: null, last_active_at: null }],
                pending: [{ id: 1, kind: 'evaluation', title: 'LongTopic'.repeat(20), student: 'LongName'.repeat(20), percentage: 60, passed: false, submitted_at: null, url: '/results/evaluations/1' }],
                summary: { sections: 1, students: 1, to_check: 1, class_average: 60 }, filters: {},
                pagination: { ...emptyPage, total: 1 }, pending_pagination: { ...emptyPage, total: 1 },
            }, 'long-submissions');
            await page.setViewport({ width: 320, height: 844 });
            await noOverflow(page, 'teacher: long sections and submissions fit mobile');
            await page.setViewport({ width: 1024, height: 900 });
            await noOverflow(page, 'teacher: student progress fits compact desktop');
            check('teacher: progress bar remains visible on desktop', await page.$eval('#students-section [role="progressbar"]', (bar) => bar.getBoundingClientRect().width > 100));
            await page.setViewport({ width: 320, height: 844 });
            await renderFixture(page, snapshot, { sections: [], students: [], pending: [], summary: { sections: 0, students: 0, to_check: 0, class_average: null }, pagination: emptyPage, pending_pagination: emptyPage, filters: {} }, 'unassigned');
            check('teacher: unassigned account gets setup instructions', await page.$eval('section[aria-labelledby="teacher-next-heading"]', (section) => section.textContent.includes('system administrator') && section.textContent.includes('assign your sections')));
            check('teacher: no false unchecked or checked status', await page.$eval('main', (main) => !/All checked|Nothing waiting|Submissions waiting/.test(main.textContent)));
            await noOverflow(page, 'teacher: unassigned dashboard fits mobile');
        }

        await context.close();
    }
    assert.deepEqual(problems, [], 'No browser errors or failed local responses');
    console.log(`${passed} dashboard UX checks passed; no browser errors.`);
} finally {
    await browser.close();
}
