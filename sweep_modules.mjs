import puppeteer from 'puppeteer-core';

const CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const BASE = 'http://127.0.0.1:8000';

const browser = await puppeteer.launch({
    executablePath: CHROME,
    headless: true,
    args: ['--no-sandbox', '--disable-dev-shm-usage'],
});

const results = [];
const record = (role, path, ok, detail = '') => results.push({ role, path, ok, detail });

const isAppError = (msg) => !/status of (403|404)/.test(msg);

async function login(user) {
    const context = await browser.createBrowserContext();
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(`js: ${e.message}`));
    page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
    await page.goto(`${BASE}/login`, { waitUntil: 'networkidle2' });
    await page.type('input[name="username"]', user);
    await page.type('input[name="password"]', 'password');
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle2' }),
        page.click('button[type="submit"]'),
    ]);
    return { page, errors, close: async () => { await page.close(); await context.close(); } };
}

async function sweep(role, pages, session = null) {
    let ctx = session;
    let ownContext = null;

    if (!ctx) {
        ownContext = await browser.createBrowserContext();
        const page = await ownContext.newPage();
        ctx = { page, errors: [] };
    }

    const { page, errors } = ctx;
    errors.length = 0;

    for (const width of [1280, 390]) {
        await page.setViewport({ width, height: 1400 });
        for (const [path, expected] of pages) {
            const resp = await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle2' });
            await new Promise((r) => setTimeout(r, 350));
            const status = resp.status();
            const overflow = await page.evaluate(
                () => document.documentElement.scrollWidth - window.innerWidth,
            );
            const statusOk = expected === 'redirect'
                ? status >= 300 && status < 400
                : status === expected;
            const ok = statusOk && overflow <= 1 && errors.filter(isAppError).length === 0;
            record(role, `${path} @${width}`, ok,
                `status=${status}${statusOk ? '' : ` want=${expected}`} overflow=${overflow}` +
                (errors.filter(isAppError).length ? ` errors=${errors.filter(isAppError).join(' | ')}` : ''));
            errors.length = 0;
        }
    }

    if (ownContext) await ownContext.close();
}

const GUEST = [
    ['/', 200], ['/about', 200], ['/contact', 200], ['/login', 200],
    ['/register', 200], ['/forgot-password', 200],
];

await sweep('guest', GUEST);

const student = await login('student');
await sweep('student', [
    ['/dashboard', 200],
    ['/learn', 200],
    ['/learn/term-1', 200],
    ['/learn/term-1/linear-equations', 200],
    ['/learn/term-1/linear-equations/evaluation', 200],
    ['/assessments/5', 200],
    ['/progress', 200],
    ['/profile', 200],
    // A student is not a teacher: forbidden, not redirected.
    ['/teacher', 403],
], student);
await student.close();

const teacher = await login('teacher');
await sweep('teacher', [
    // Page loads (puppeteer follows the 302), URL is asserted below.
    ['/dashboard', 200],
    ['/teacher', 200],
    ['/profile', 200],
    ['/learn', 200],
    ['/admin', 403],
    ['/admin/students', 403],
], teacher);

await teacher.page.setViewport({ width: 1280, height: 900 });
await teacher.page.goto(`${BASE}/dashboard`, { waitUntil: 'networkidle2' });
record('teacher', '/dashboard lands on /teacher', teacher.page.url().endsWith('/teacher'), teacher.page.url());
await teacher.close();

const admin = await login('admin');
await sweep('admin', [
    ['/dashboard', 200],
    ['/admin', 200],
    ['/admin/terms', 200],
    ['/admin/topics', 200],
    ['/admin/topics/25/edit', 200],
    ['/admin/assessments', 200],
    ['/admin/students', 200],
    ['/admin/students/48', 200],
    ['/admin/users', 200],
    ['/teacher', 403],
], admin);
await admin.close();

await browser.close();

let failed = 0;
for (const r of results) {
    if (!r.ok) failed++;
    console.log(`${r.ok ? 'PASS' : 'FAIL'}  ${r.role.padEnd(8)} ${r.path.padEnd(46)} ${r.detail}`);
}
console.log(`\n${results.length - failed}/${results.length} page checks passed`);
process.exit(failed === 0 ? 0 : 1);
