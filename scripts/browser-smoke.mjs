/**
 * Browser smoke test: drives the real UI in headless Chrome and fails on
 * any console error, page error, or 4xx/5xx response.
 *
 * Usage: node scripts/browser-smoke.mjs [base_url]
 */
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync, statSync } from 'node:fs';
import puppeteer from 'puppeteer-core';

const BASE = process.argv[2] || 'http://127.0.0.1:8899';
const CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const LOG_PATH = 'storage/logs/laravel.log';

const problems = [];
const steps = [];

/* Probes must be self-contained (page.evaluate serializes them). */
const bodyIncludes = (text) =>
    document.body.innerText.toLowerCase().includes(String(text).toLowerCase());
const pathIs = (path) => location.pathname === path;
const pathEnds = (suffix) => location.pathname.endsWith(suffix);
const pathStarts = (prefix) => location.pathname.startsWith(prefix);

function record(name, ok, detail = '') {
    steps.push({ name, ok, detail });
    console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail ? ` — ${detail}` : ''}`);
}

/**
 * Reset the demo state the script depends on, so the run is repeatable.
 * Requires PHP on PATH (for example Herd's php.bat shim).
 */
function resetDemoState() {
    const result = spawnSync('php.bat scripts/reset-demo.php', {
        shell: true,
        encoding: 'utf8',
    });

    if (result.status !== 0) {
        console.warn('warning: demo state reset failed (is php.bat on PATH?)');
        console.warn(String(result.stderr || result.stdout || '').slice(0, 500));
    }
}

async function waitFor(page, probe, args = [], { timeout = 15000, label = 'condition' } = {}) {
    const started = Date.now();

    while (Date.now() - started < timeout) {
        if (await page.evaluate(probe, ...args)) return;
        await new Promise((resolve) => setTimeout(resolve, 200));
    }

    throw new Error(`Timed out waiting for ${label}`);
}

async function clickByText(page, selector, text) {
    const clicked = await page.evaluate(
        (sel, txt) => {
            const element = [...document.querySelectorAll(sel)].find((node) =>
                (node.textContent || '').replace(/\s+/g, ' ').trim().includes(txt),
            );

            if (!element) return false;
            element.click();

            return true;
        },
        selector,
        text,
    );

    if (!clicked) throw new Error(`clickByText: no ${selector} containing "${text}"`);
}

/**
 * Set a (React-controlled) input's value the way React sees it: prototype
 * setter + `input` event. Keyboard input cannot be used reliably — Chrome's
 * save-password bubble steals window focus ~2s after a password login, and
 * key events are then dropped, while this path never needs focus.
 */
async function clearAndType(element, text) {
    await element.evaluate((el, value) => {
        const prototype =
            el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
        const setter = Object.getOwnPropertyDescriptor(prototype, 'value').set;
        setter.call(el, value);
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }, text);
}

/** Focus-proof page-level typing by selector (first match). */
async function setType(page, selector, text) {
    const handle = await page.$(selector);
    if (!handle) throw new Error(`setType: no element matching ${selector}`);
    await clearAndType(handle, text);
}

/** Find the <form> that contains a button with the given label. */
async function formWithButton(page, buttonText) {
    const handle = await page.evaluateHandle(
        (txt) => {
            const button = [...document.querySelectorAll('button')].find((node) =>
                (node.textContent || '').replace(/\s+/g, ' ').trim().includes(txt),
            );
            return button ? button.closest('form') : null;
        },
        buttonText,
    );

    const form = handle.asElement();
    if (!form) throw new Error(`formWithButton: no form with a "${buttonText}" button`);

    return form;
}

/** Read reset links the mailer wrote to the log after the given byte offset. */
function readResetLink(offset) {
    if (!existsSync(LOG_PATH)) return null;

    const tail = readFileSync(LOG_PATH).subarray(offset).toString('utf8');
    const matches = [
        ...tail.matchAll(/https?:\/\/[^\s"'<>\\]+\/reset-password\/[A-Za-z0-9]+[^\s"'<>\\]*/g),
    ];

    return matches.length > 0 ? matches[matches.length - 1][0] : null;
}

async function main() {
    resetDemoState();

    const browser = await puppeteer.launch({
        executablePath: CHROME,
        headless: true,
        args: ['--no-sandbox', '--disable-gpu', '--window-size=1280,900'],
    });

    const page = await browser.newPage();
    await page.setViewport({ width: 1280, height: 900 });

    page.on('console', (message) => {
        if (message.type() === 'error') problems.push(`console.error: ${message.text()}`);
    });
    page.on('pageerror', (error) => problems.push(`pageerror: ${error.message}`));
    page.on('response', (response) => {
        if (response.status() >= 400) problems.push(`http ${response.status()} ${response.url()}`);
    });
    page.on('requestfailed', (request) => {
        problems.push(`request failed: ${request.url()} (${request.failure()?.errorText})`);
    });

    // --- Guest: landing page renders through React ---
    await page.goto(`${BASE}/`, { waitUntil: 'networkidle0' });
    record('landing hero renders', await page.evaluate(bodyIncludes, 'Explore Mathematics'));

    // --- Login through the real form ---
    await page.goto(`${BASE}/login`, { waitUntil: 'networkidle0' });
    await setType(page, 'input[name="username"]', 'student');
    await setType(page, 'input[name="password"]', 'password');
    await Promise.all([
        waitFor(page, pathIs, ['/dashboard'], { label: 'dashboard url' }),
        page.click('button[type="submit"]'),
    ]);
    await waitFor(page, bodyIncludes, ['Continue learning'], { label: 'dashboard content' });
    record('login lands on rendered dashboard', true);

    // --- Learn: terms → topics ---
    await page.goto(`${BASE}/learn`, { waitUntil: 'networkidle0' });
    await clickByText(page, 'a', 'Term 1');
    await waitFor(page, pathIs, ['/learn/term-1'], { label: 'term-1 url' });
    record('term topic list renders', await page.evaluate(bodyIncludes, 'Linear Equations'));

    // --- Topic learning flow: intro → start → lesson → practice ---
    // Uses a topic the demo student has never opened.
    await page.goto(`${BASE}/learn/term-2/triangle-properties`, { waitUntil: 'networkidle0' });
    const sawIntro = await page.evaluate(bodyIncludes, 'What you will learn');
    record('fresh topic shows intro stage', sawIntro);
    await clickByText(page, 'button', 'Start topic');
    await waitFor(page, bodyIncludes, ["I've read this"], { label: 'lesson stage' });
    record('start → lesson transition', true);
    await clickByText(page, 'button', "I've read this");
    await waitFor(page, bodyIncludes, ['Start evaluation'], { label: 'practice stage' });
    record('lesson → practice transition', true);

    // --- Evaluation: answer, submit through modal, land on result ---
    await clickByText(page, 'a', 'Start evaluation');
    await waitFor(page, pathEnds, ['/evaluation'], { label: 'evaluation url' });
    await page.waitForSelector('input[type="text"]', { timeout: 10000 });
    await setType(page, 'input[type="text"]', '70');
    await clickByText(page, 'button', 'Next');
    await new Promise((resolve) => setTimeout(resolve, 400));
    await clickByText(page, 'label', 'Equilateral');
    await clickByText(page, 'button', 'Submit evaluation');
    await page.waitForSelector('[role="dialog"]', { timeout: 10000 });
    await Promise.all([
        waitFor(page, pathStarts, ['/results/evaluations'], { label: 'result url' }),
        clickByText(page, '[role="dialog"] button', 'Submit'),
    ]);
    await waitFor(page, bodyIncludes, ['Answer review'], { label: 'answer review' });
    record('evaluation result page renders feedback', true);

    // --- Mini-game renders on the topic page ---
    await page.goto(`${BASE}/learn/term-1/quadratic-equations`, { waitUntil: 'networkidle0' });
    const gameOk =
        (await page.evaluate(bodyIncludes, 'Number Match')) &&
        (await page.evaluate(bodyIncludes, 'Round 1/5'));
    record('mini-game renders rounds', gameOk);

    // --- Progress + profile ---
    await page.goto(`${BASE}/progress`, { waitUntil: 'networkidle0' });
    record('progress page renders', await page.evaluate(bodyIncludes, 'Term overview'));
    await page.goto(`${BASE}/profile`, { waitUntil: 'networkidle0' });
    record('profile page renders', await page.evaluate(bodyIncludes, 'Change password'));

    // --- Account settings: social-style avatar + username changes ---
    record(
        'account settings page renders',
        await page.evaluate(bodyIncludes, 'Account settings'),
    );

    const avatarPatch = page
        .waitForResponse(
            (response) =>
                response.request().method() === 'PATCH' &&
                new URL(response.url()).pathname === '/profile',
            { timeout: 5000 },
        )
        .catch(() => null);

    const avatarPicked = await page.evaluate(() => {
        const buttons = [...document.querySelectorAll('button[aria-label^="Choose "]')];
        const current = buttons.find((node) => node.getAttribute('aria-pressed') === 'true');
        const next = buttons.find((node) => node !== current);
        if (!next) return null;
        next.click();
        return next.getAttribute('aria-label');
    });
    record('avatar picker offers choices', avatarPicked !== null);
    if (avatarPicked) await avatarPatch;
    await page.reload({ waitUntil: 'networkidle0' });
    const avatarPersisted = avatarPicked
        ? await page.evaluate((label) => {
              const selected = [...document.querySelectorAll('button[aria-label^="Choose "]')].find(
                  (node) => node.getAttribute('aria-pressed') === 'true',
              );
              return !!selected && selected.getAttribute('aria-label') === label;
          }, avatarPicked)
        : false;
    record('avatar change persists after reload', avatarPersisted);

    // Username change confirmed with the password (then changed back).
    for (const handle of ['smoke-handle', 'student']) {
        const form = await formWithButton(page, 'Update username');
        await clearAndType(await form.$('input[name="username"]'), handle);
        await clearAndType(await form.$('input[name="current_password"]'), 'password');
        await Promise.all([
            waitFor(page, bodyIncludes, [`username changed to @${handle}`], {
                label: `username flash for ${handle}`,
            }),
            form.$eval('button[type="submit"]', (button) => button.click()),
        ]);
    }
    record('username change works with password confirmation', true);

    // --- Assessment page ---
    await page.goto(`${BASE}/assessments/2`, { waitUntil: 'networkidle0' });
    record('assessment page renders questions', await page.evaluate(bodyIncludes, 'Question 1 of'));

    // --- Admin UI in a separate, cookie-free browser context ---
    const adminContext = await browser.createBrowserContext();
    const adminPage = await adminContext.newPage();
    await adminPage.setViewport({ width: 1280, height: 900 });
    adminPage.on('console', (message) => {
        if (message.type() === 'error') problems.push(`admin console.error: ${message.text()}`);
    });
    adminPage.on('pageerror', (error) => problems.push(`admin pageerror: ${error.message}`));
    adminPage.on('response', (response) => {
        if (response.status() >= 400) problems.push(`admin http ${response.status()} ${response.url()}`);
    });

    await adminPage.goto(`${BASE}/login`, { waitUntil: 'networkidle0' });
    await setType(adminPage, 'input[name="username"]', 'admin');
    await setType(adminPage, 'input[name="password"]', 'password');
    await Promise.all([
        waitFor(adminPage, pathIs, ['/dashboard'], { label: 'admin dashboard url' }),
        adminPage.click('button[type="submit"]'),
    ]);

    await adminPage.goto(`${BASE}/admin/terms`, { waitUntil: 'networkidle0' });
    record('admin terms page renders', await adminPage.evaluate(bodyIncludes, 'Academic terms'));

    // Create a term through the admin form, then verify it appears.
    const nameInput = await adminPage.$('form input[type="text"], form input:not([type])');
    let termCreated = false;
    if (nameInput) {
        await clearAndType(nameInput, 'Browser UI Term');
        await clickByText(adminPage, 'button', 'Create term');
        await waitFor(adminPage, bodyIncludes, ['Browser UI Term'], {
            label: 'created term row',
        })
            .then(() => {
                termCreated = true;
            })
            .catch(() => null);
    }
    record('admin creates term through UI', termCreated);

    await adminPage.goto(`${BASE}/admin/topics`, { waitUntil: 'networkidle0' });
    record('admin topics page renders', await adminPage.evaluate(bodyIncludes, 'All topics'));

    // Open the first topic editor.
    await clickByText(adminPage, 'a', 'Edit');
    await waitFor(adminPage, pathEnds, ['/edit'], { label: 'topic editor url' }).catch(() => null);
    await waitFor(adminPage, bodyIncludes, ['Topic details'], { label: 'topic editor content' });
    record('admin topic editor renders', true);

    await adminPage.goto(`${BASE}/admin/assessments`, { waitUntil: 'networkidle0' });
    record(
        'admin assessments page renders',
        await adminPage.evaluate(bodyIncludes, 'Term assessments'),
    );

    await adminPage.goto(`${BASE}/admin/users`, { waitUntil: 'networkidle0' });
    record('admin users page renders', await adminPage.evaluate(bodyIncludes, 'accounts'));

    // Admins manage their own credentials through the same settings page.
    await clickByText(adminPage, 'a', 'Settings');
    await waitFor(adminPage, pathIs, ['/profile'], { label: 'admin settings url' });
    record(
        'admin settings link opens account settings',
        await adminPage.evaluate(bodyIncludes, 'Account settings'),
    );

    // --- Registration flow in a third, cookie-free context ---
    const guestContext = await browser.createBrowserContext();
    const guestPage = await guestContext.newPage();
    guestPage.on('pageerror', (error) => problems.push(`guest pageerror: ${error.message}`));
    guestPage.on('response', (response) => {
        if (response.status() >= 400) problems.push(`guest http ${response.status()} ${response.url()}`);
    });

    await guestPage.goto(`${BASE}/register`, { waitUntil: 'networkidle0' });
    record(
        'register page renders',
        await guestPage.evaluate(bodyIncludes, 'Create your account'),
    );
    await setType(guestPage, 'input[name="username"]', 'uitest');
    await setType(guestPage, 'input[name="email"]', 'uitest@xplora.test');
    await setType(guestPage, 'input[name="password"]', 'secret-password');
    await setType(guestPage, 'input[name="password_confirmation"]', 'secret-password');
    await setType(guestPage, 'input[name="id_number"]', 'SMOKE-REGISTER-001');
    const grade = await guestPage.$eval('select[name="grade_level"]', (select) => [...select.options].find((option) => option.value)?.value);
    await guestPage.select('select[name="grade_level"]', grade);
    await guestPage.waitForFunction(() => document.querySelector('select[name="section"]').options.length > 1);
    const section = await guestPage.$eval('select[name="section"]', (select) => [...select.options].find((option) => option.value)?.value);
    await guestPage.select('select[name="section"]', section);
    await Promise.all([
        waitFor(guestPage, pathIs, ['/login'], { label: 'post-register login url' }),
        guestPage.click('button[type="submit"]'),
    ]);
    await waitFor(guestPage, bodyIncludes, ['Wait for an admin to accept your account'], {
        label: 'registration approval message',
    });
    record('register form creates an account awaiting admin approval', true);
    await guestContext.close().catch(() => null);

    // --- Forgot password: email link → reset → sign in with new password ---
    const recoveryContext = await browser.createBrowserContext();
    const recoveryPage = await recoveryContext.newPage();
    recoveryPage.on('pageerror', (error) => problems.push(`recovery pageerror: ${error.message}`));
    recoveryPage.on('response', (response) => {
        if (response.status() >= 400) problems.push(`recovery http ${response.status()} ${response.url()}`);
    });

    await recoveryPage.goto(`${BASE}/login`, { waitUntil: 'networkidle0' });
    await clickByText(recoveryPage, 'a', 'Forgot password?');
    await waitFor(recoveryPage, pathIs, ['/forgot-password'], { label: 'forgot password url' });
    record('login links to forgot password', true);

    const logOffset = existsSync(LOG_PATH) ? statSync(LOG_PATH).size : 0;

    await setType(recoveryPage, 'input[name="email"]', 'student@xplora.test');
    await Promise.all([
        recoveryPage.waitForResponse(
            (response) =>
                response.url().includes('/forgot-password') &&
                response.request().method() === 'POST' &&
                response.status() < 400,
        ),
        recoveryPage.click('button[type="submit"]'),
    ]);
    await waitFor(recoveryPage, bodyIncludes, ['password reset link'], {
        label: 'reset link confirmation',
    });
    record('forgot password form confirms without leaking accounts', true);

    const resetLink = readResetLink(logOffset);
    record('reset link was mailed to the log', resetLink !== null);

    if (resetLink !== null) {
        const resetUrl = new URL(resetLink);
        await recoveryPage.goto(`${BASE}${resetUrl.pathname}${resetUrl.search}`, {
            waitUntil: 'networkidle0',
        });
        record(
            'emailed link opens the reset form',
            await recoveryPage.evaluate(bodyIncludes, 'Choose a new password'),
        );

        await setType(recoveryPage, 'input[name="password"]', 'smoke-reset-123');
        await setType(recoveryPage, 'input[name="password_confirmation"]', 'smoke-reset-123');
        await Promise.all([
            waitFor(recoveryPage, pathIs, ['/login'], { label: 'post-reset login url' }),
            recoveryPage.click('button[type="submit"]'),
        ]);
        record(
            'password reset succeeds and returns to login',
            await recoveryPage.evaluate(bodyIncludes, 'Password changed'),
        );

        await setType(recoveryPage, 'input[name="username"]', 'student');
        await setType(recoveryPage, 'input[name="password"]', 'smoke-reset-123');
        await Promise.all([
            waitFor(recoveryPage, pathIs, ['/dashboard'], { label: 'recovered dashboard url' }),
            recoveryPage.click('button[type="submit"]'),
        ]);
        await waitFor(recoveryPage, bodyIncludes, ['Continue learning'], {
            label: 'recovered dashboard content',
        });
        record('sign in works with the reset password', true);

        // Restore the demo password through the settings card (covers change-password).
        await recoveryPage.goto(`${BASE}/profile`, { waitUntil: 'networkidle0' });
        const passwordForm = await formWithButton(recoveryPage, 'Update password');
        await clearAndType(await passwordForm.$('input[name="current_password"]'), 'smoke-reset-123');
        await clearAndType(await passwordForm.$('input[name="password"]'), 'password');
        await clearAndType(
            await passwordForm.$('input[name="password_confirmation"]'),
            'password',
        );
        await Promise.all([
            waitFor(recoveryPage, bodyIncludes, ['Password updated'], {
                label: 'password updated flash',
            }),
            passwordForm.$eval('button[type="submit"]', (button) => button.click()),
        ]);
        record('change password card works', true);
    }

    await recoveryContext.close().catch(() => null);

    await browser.close();
    await adminContext.close().catch(() => null);

    console.log('\n--- problems captured ---');
    if (problems.length === 0) {
        console.log('none');
    } else {
        [...new Set(problems)].forEach((problem) => console.log(problem));
    }

    const failed = steps.filter((step) => !step.ok);
    console.log(`\n${steps.length - failed.length}/${steps.length} steps passed`);
    process.exit(failed.length > 0 || problems.length > 0 ? 1 : 0);
}

main().catch((error) => {
    console.error('SMOKE TEST CRASHED:', error.message);
    console.error('problems so far:', [...new Set(problems)]);
    process.exit(1);
});
