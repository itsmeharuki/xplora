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

const errors = [];
page.on('pageerror', (e) => errors.push(e.message));
page.on('console', (m) => errors.push(`[${m.type()}] ${m.text()}`));

await page.goto(`${BASE}/login`, { waitUntil: 'networkidle2' });
await page.type('input[name="username"]', 'admin');
await page.type('input[name="password"]', 'password');
await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle2' }),
    page.click('button[type="submit"]'),
]);

await page.goto(`${BASE}/admin/users`, { waitUntil: 'networkidle2' });

await page.type('input[placeholder="Grade 10"]', 'Grade 12');
await page.type('input[placeholder="Amarillo"]', 'PollProbe');
await page.evaluate(() =>
    [...document.querySelectorAll('button')]
        .find((b) => (b.textContent || '').includes('Add section'))
        ?.click(),
);

const samples = [];
for (let i = 0; i < 14; i++) {
    const snap = await page.evaluate(() => {
        const holder = document.querySelector('main')?.previousElementSibling;
        const any = document.querySelector('[role="status"]');
        return {
            hasStatus: Boolean(any),
            statusText: any ? any.innerText.slice(0, 60) : null,
            holderClass: holder ? (typeof holder.className === 'string' ? holder.className : '') : null,
            holderHtml: holder ? holder.innerHTML.slice(0, 120) : null,
            chipPresent: document.body.innerText.includes('PollProbe'),
            pageHasSectionCreated: document.body.innerText.includes('Section created'),
        };
    });
    samples.push(`${(i * 250) / 1000}s status=${snap.hasStatus} created=${snap.pageHasSectionCreated} chip=${snap.chipPresent} text=${snap.statusText ?? '-'}`);
    await new Promise((r) => setTimeout(r, 250));
}

console.log(samples.join('\n'));

const final = await page.evaluate(() => {
    const holder = document.querySelector('main')?.previousElementSibling;
    return {
        holderClass: holder ? (typeof holder.className === 'string' ? holder.className : '') : '(none)',
        holderHtml: holder ? holder.innerHTML : '(none)',
    };
});
console.log('\nFlash container:', JSON.stringify(final, null, 2));
console.log('\nconsole/page errors:', errors.slice(0, 6));

await browser.close();
