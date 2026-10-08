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

const captured = [];
page.on('response', async (res) => {
    const url = res.url();
    if (!url.includes('/admin/users')) return;
    const req = res.request();
    const isXhr = req.headers()['x-inertia'] === 'true';
    const type = res.headers()['content-type'] || '';
    if (!type.includes('json')) return;
    try {
        const json = await res.json();
        captured.push({
            method: req.method(),
            inertia: isXhr,
            flash: json.props?.flash ?? '(no flash key)',
            component: json.component,
        });
    } catch (e) {
        captured.push({ method: req.method(), error: String(e) });
    }
});

await page.goto(`${BASE}/login`, { waitUntil: 'networkidle2' });
await page.type('input[name="username"]', 'admin');
await page.type('input[name="password"]', 'password');
await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle2' }),
    page.click('button[type="submit"]'),
]);

await page.goto(`${BASE}/admin/users`, { waitUntil: 'networkidle2' });
captured.length = 0;

await page.type('input[placeholder="Grade 10"]', 'Grade 12');
await page.type('input[placeholder="Amarillo"]', 'FlashProbe');
await page.evaluate(() =>
    [...document.querySelectorAll('button')]
        .find((b) => (b.textContent || '').includes('Add section'))
        ?.click(),
);
await page.waitForNetworkIdle({ idleTime: 700 }).catch(() => {});
await new Promise((r) => setTimeout(r, 900));

console.log('--- responses on /admin/users ---');
console.log(JSON.stringify(captured, null, 2));

const dom = await page.evaluate(() => ({
    statusNodes: [...document.querySelectorAll('[role="status"]')].map((n) => n.innerText.slice(0, 100)),
    hasSectionCreated: document.body.innerText.includes('Section created'),
    // Does the component tree even contain Flash's markup?
    mainChildCount: document.querySelector('main')?.children.length ?? 0,
}));
console.log('\n--- dom ---');
console.log(JSON.stringify(dom, null, 2));

await browser.close();
