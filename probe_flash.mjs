import puppeteer from 'puppeteer-core';

const CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const BASE = 'http://127.0.0.1:8000';

const browser = await puppeteer.launch({
    executablePath: CHROME,
    headless: true,
    args: ['--no-sandbox', '--disable-dev-shm-usage'],
});
const context = await browser.createBrowserContext();
const page = await context.newPage();

await page.goto(`${BASE}/login`, { waitUntil: 'networkidle2' });
await page.type('input[name="username"]', 'admin');
await page.type('input[name="password"]', 'password');
await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle2' }),
    page.click('button[type="submit"]'),
]);

const flashRequests = [];
page.on('request', (r) => {
    if (r.method() === 'POST' || r.method() === 'PATCH') flashRequests.push(`${r.method()} ${r.url()}`);
});
page.on('response', (r) => {
    if (r.request().method() === 'POST' || r.request().method() === 'PATCH') {
        flashRequests.push(`  -> ${r.status()} ${r.url()}`);
    }
});

await page.goto(`${BASE}/admin/users`, { waitUntil: 'networkidle2' });

// Create a section through the form, then inspect everything.
await page.type('input[placeholder="Grade 10"]', 'Grade 12');
await page.type('input[placeholder="Amarillo"]', 'ProbeSec');
await page.evaluate(() => {
    const btn = [...document.querySelectorAll('button')].find((b) =>
        (b.textContent || '').includes('Add section'),
    );
    btn?.click();
});
await page.waitForNetworkIdle({ idleTime: 600 }).catch(() => {});
await new Promise((r) => setTimeout(r, 800));

const dump = await page.evaluate(() => {
    const flashEl = document.querySelector('[role="status"]');
    return {
        roleStatusText: flashEl ? flashEl.innerText : null,
        bodyHasSectionCreated: document.body.innerText.includes('Section created'),
        bodyHasAnyFlash: document.body.innerText.includes('created'),
        hasFlashNode: Boolean(flashEl),
        allStatusNodes: [...document.querySelectorAll('[role="status"]')].map((n) => n.innerText.slice(0, 80)),
    };
});
console.log('--- after section create ---');
console.log(JSON.stringify(dump, null, 2));
console.log('network:', flashRequests.join('\n'));

// Fetch the Inertia props directly to see whether flash survives the redirect.
const props = await page.evaluate(async () => {
    const version = document.querySelector('meta[name="x-inertia-version"]')?.content ?? '';
    const res = await fetch('/admin/users', {
        headers: { 'X-Inertia': 'true', 'X-Inertia-Version': version },
    });
    const ct = res.headers.get('content-type') || '';
    const raw = await res.text();
    let parsed = null;
    try { parsed = JSON.parse(raw); } catch { /* not JSON */ }
    return {
        status: res.status,
        contentType: ct,
        bodyStart: raw.slice(0, 160),
        flash: parsed?.props?.flash ?? null,
        hasComponent: parsed?.component ?? null,
        version,
    };
});
console.log('\n--- X-Inertia props ---');
console.log(JSON.stringify(props, null, 2));

// And what the server shares right after a fresh POST redirect.
const live = await page.evaluate(async () => {
    const form = new URLSearchParams({ grade_level: 'Grade 12', name: 'ProbeFlash' });
    const res = await fetch('/admin/sections', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: form.toString(),
        redirect: 'manual',
    });
    return { postStatus: res.status, location: res.headers.get('location') };
});
console.log('\n--- direct POST ---');
console.log(JSON.stringify(live, null, 2));

await browser.close();
