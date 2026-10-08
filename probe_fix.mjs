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

const cases = [
    ['/admin/topics', 390],
    ['/admin/topics', 1280],
    ['/admin/topics/25/edit', 1280],
    ['/admin/topics/25/edit', 390],
];

const variants = {
    baseline: '',
    fieldset: `fieldset{min-width:0}`,
    minw0: `[class*="rounded-3xl"]{min-width:0}`,
    fieldsetMinw0: `fieldset{min-width:0} [class*="rounded-3xl"]{min-width:0}`,
    mainOx: `main *{} `,
};

for (const [path, width] of cases) {
    await page.setViewport({ width, height: 1400 });
    console.log(`\n=== ${path} @${width} ===`);
    for (const [name, css] of Object.entries(variants)) {
        await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle2' });
        await page.addStyleTag({ content: css || 'body{margin-top:0}' }).catch(() => {});
        await new Promise((r) => setTimeout(r, 250));
        const info = await page.evaluate(() => ({
            doc: document.documentElement.scrollWidth,
            vw: window.innerWidth,
        }));
        const overflow = info.doc - info.vw;
        console.log(`  ${name.padEnd(16)} overflow=${overflow}${overflow <= 1 ? '  OK' : ''}`);
    }
}

await browser.close();
