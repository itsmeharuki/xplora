import puppeteer from 'puppeteer-core';

const CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const BASE = 'http://127.0.0.1:8000';

const browser = await puppeteer.launch({
    executablePath: CHROME,
    headless: true,
    args: ['--no-sandbox', '--disable-dev-shm-usage'],
});

const results = [];
const check = (name, ok, detail = '') => results.push({ name, ok, detail });

async function login(user) {
    const context = await browser.createBrowserContext();
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
    page.on('response', (res) => {
        const type = res.headers()['content-type'] || '';
        if (!type.includes('json')) return;
        res.json()
            .then((json) => page.__props.push({ url: res.url(), flash: json.props?.flash ?? null }))
            .catch(() => {});
    });
    page.__props = [];
    // Report any request that never finishes (explains the networkidle timeout).
    const pending = new Map();
    page.on('request', (r) => pending.set(r, Date.now()));
    page.on('requestfinished', (r) => pending.delete(r));
    page.on('requestfailed', (r) => pending.delete(r));
    page.__pending = pending;
    await page.goto(`${BASE}/login`, { waitUntil: 'networkidle2' });
    await page.type('input[name="username"]', user);
    await page.type('input[name="password"]', 'password');
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle2' }),
        page.click('button[type="submit"]'),
    ]);
    return { page, errors, close: async () => { await page.close(); await context.close(); } };
}

const clickByText = async (page, selector, text) => {
    const t0 = Date.now();
    const found = await page.evaluate(
        (sel, needle) => {
            const el = [...document.querySelectorAll(sel)].find(
                (node) => (node.textContent || '').trim().includes(needle),
            );
            if (!el) return false;
            el.click();
            return true;
        },
        selector,
        text,
    );
    if (found) {
        // networkidle never settles here (some long-lived request), and a 30s
        // block would outlive the 6s flash — poll for the flash instead.
        await new Promise((r) => setTimeout(r, 500));
        console.log(`   [timing] click+500ms waited: ${Date.now() - t0}ms`);
    }
    return found;
};

/** Poll the DOM until `text` appears — flash messages land a beat after the
 *  redirect, so a fixed sleep would race them. Returns true if it showed up. */
const waitForText = async (page, text, timeout = 6000) => {
    const deadline = Date.now() + timeout;
    let statusSeen = null;
    let flashSeen = null;
    while (Date.now() < deadline) {
        const found = await page.evaluate((needle) => {
            const status = document.querySelector('[role="status"]');
            return {
                text: document.body.innerText.includes(needle),
                status: status ? status.innerText.slice(0, 60) : null,
            };
        }, text);
        if (found.text) return { ok: true };
        if (found.status) statusSeen = found.status;
        flashSeen = statusSeen;
        await new Promise((r) => setTimeout(r, 200));
    }
    return { ok: false, statusSeen: flashSeen };
};

/* ---------------- 1. contact form (guest) ---------------- */
{
    const context = await browser.createBrowserContext();
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));

    await page.goto(`${BASE}/contact`, { waitUntil: 'networkidle2' });
    await page.type('input[name="name"]', 'Maria Santos');
    await page.type('input[name="subject"]', 'Section inquiry');
    await page.type('input[name="email"]', 'maria@example.test');
    await page.type('textarea[name="message"]', 'Which section covers probability?');
    // Inertia submits without a document navigation, so wait on the network.
    await page.click('form button[type="submit"]');
    await page.waitForNetworkIdle({ idleTime: 500 }).catch(() => {});

    await new Promise((r) => setTimeout(r, 700));
    const body = await page.evaluate(() => document.body.innerText);
    check(
        'contact form shows a success flash',
        body.includes('Thanks! Your message has been sent'),
        body.includes('Thanks!') ? '' : body.slice(0, 120),
    );
    check('contact form had no JS errors', errors.length === 0, errors.join(' | '));
    await page.close();
    await context.close();
}

/* ---------------- 2. admin: section + teacher + assignment ---------------- */
{
    const s = await login('admin');
    const { page } = s;

    // Unique names: unique constraints would otherwise reject the run.
    const stamp = String(Date.now()).slice(-6);
    const sectionName = `Beta${stamp}`;
    const username = `bteach${stamp}`;

    await page.goto(`${BASE}/admin/users`, { waitUntil: 'networkidle2' });

    // 2a. create a class section
    await page.type('input[placeholder="Grade 10"]', 'Grade 12');
    await page.type('input[placeholder="Amarillo"]', sectionName);
    const added = await clickByText(page, 'button', 'Add section');
    const sectionFlash = await waitForText(page, 'Section created.');
    const propLog = await page.evaluate(() => (window.__propsLog || []).length);
    if (!sectionFlash.ok) {
        const hanging = [...page.__pending.entries()].map(([req, t]) => `${req.method()} ${req.url()} (${Math.round((Date.now() - t) / 1000)}s)`);
        console.log('  [debug] props:', JSON.stringify(page.__props.slice(-4)));
        console.log('  [debug] hanging requests:', JSON.stringify(hanging));
    }
    let body = await page.evaluate(() => document.body.innerText);
    check('admin can create a class section via the form', added && body.includes(sectionName),
        added ? '' : 'button not found');
    check('new section flash is shown', sectionFlash.ok,
        sectionFlash.ok ? '' : `no text; status node seen: ${JSON.stringify(sectionFlash.statusSeen)}`);

    // 2b. create a teacher account
    await page.type('input[name="username"]', username);
    await page.type('input[name="password"]', 'teach-pass-1');
    const created = await clickByText(page, 'button', 'Create teacher');
    const teacherFlash = await waitForText(page, 'Teacher account created.');
    body = await page.evaluate(() => document.body.innerText);
    check('admin can create a teacher via the form', created && body.includes(username),
        created ? '' : 'button not found');
    check('teacher creation flash is shown', teacherFlash.ok,
        teacherFlash.ok ? '' : `no text; status node seen: ${JSON.stringify(teacherFlash.statusSeen)}`);

    // 2c. assign sections to that teacher
    const selected = await page.evaluate((name) => {
        const select = [...document.querySelectorAll('select')].find((el) =>
            [...el.options].some((o) => o.textContent.includes(name)),
        );
        if (!select) return false;
        const option = [...select.options].find((o) => o.textContent.includes(name));
        select.value = option.value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
    }, username);
    await new Promise((r) => setTimeout(r, 300));

    const picked = await clickByText(page, 'button', `Grade 12 · ${sectionName}`);
    const saved = await clickByText(page, 'button', 'Save sections');
    const assignFlash = await waitForText(page, 'Sections updated.');
    body = await page.evaluate(() => document.body.innerText);
    check('admin can pick a section for a teacher', selected && picked, !selected ? 'teacher not listed' : 'chip not found');
    check('assignment flash is shown', assignFlash.ok,
        assignFlash.ok ? '' : `no text; status node seen: ${JSON.stringify(assignFlash.statusSeen)}`);

    const assigned = await page.evaluate((name) => {
        const row = [...document.querySelectorAll('tr')].find((tr) => tr.textContent.includes(name));
        return row ? row.textContent : '';
    }, username);
    check('assigned section appears on the teacher row', assigned.includes(sectionName), assigned.slice(0, 90));

    check('admin form flow had no unexpected JS errors',
        s.errors.filter((e) => !/status of (403|404)/.test(e)).length === 0,
        s.errors.join(' | '));

    await s.close();
}

/* ---------------- 3. student: profile save ---------------- */
{
    const s = await login('student');
    const { page } = s;

    await page.goto(`${BASE}/profile`, { waitUntil: 'networkidle2' });
    const input = await page.$('input[name="display_name"]');
    let profileFlash = false;
    if (input) {
        await input.click({ clickCount: 3 });
        await input.type(`Demo Student ${String(Date.now()).slice(-4)}`);
        await clickByText(page, 'button', 'Save profile');
        profileFlash = (await waitForText(page, 'Profile updated.')).ok;
    }
    const body = await page.evaluate(() => document.body.innerText);
    check('student can save profile and sees a flash', profileFlash,
        profileFlash ? '' : body.slice(0, 200));
    check('section stays read-only after save', body.includes('Sections are assigned by your administrator'), '');
    check('profile flow had no JS errors', s.errors.length === 0, s.errors.join(' | '));

    await s.close();
}

await browser.close();

let failed = 0;
for (const r of results) {
    if (!r.ok) failed++;
    console.log(`${r.ok ? 'PASS' : 'FAIL'}  ${r.name}${r.detail ? `  [${r.detail}]` : ''}`);
}
console.log(`\n${results.length - failed}/${results.length} form checks passed`);
process.exit(failed === 0 ? 0 : 1);
