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

const DIAG = () => {
    const vw = document.documentElement.clientWidth;
    const roots = [];

    const walk = (el) => {
        const rect = el.getBoundingClientRect();
        const ox = getComputedStyle(el).overflowX;
        const scrollable = ox === 'auto' || ox === 'scroll' || ox === 'hidden';

        const isTopmost = (() => {
            let p = el.parentElement;
            while (p && p !== document.body) {
                if (p.getBoundingClientRect().right > rect.right + 1) return false;
                const pox = getComputedStyle(p).overflowX;
                if (pox === 'auto' || pox === 'scroll' || pox === 'hidden') return false;
                p = p.parentElement;
            }
            return true;
        })();

        if (rect.right > vw + 1 && rect.width > 0 && isTopmost) {
            const cls = (typeof el.className === 'string' ? el.className : '').slice(0, 130);
            roots.push({
                tag: el.tagName.toLowerCase(),
                cls,
                right: Math.round(rect.right),
                width: Math.round(rect.width),
                scrollable,
                text: (el.textContent || '').trim().slice(0, 45),
            });
        }
        for (const child of el.children) walk(child);
    };
    walk(document.body);

    return { vw, docWidth: document.documentElement.scrollWidth, roots };
};

for (const [path, width] of [
    ['/admin/topics', 390],
    ['/admin/topics/25/edit', 1280],
    ['/admin/topics/25/edit', 390],
]) {
    await page.setViewport({ width, height: 1400 });
    await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle2' });
    await new Promise((r) => setTimeout(r, 500));
    const info = await page.evaluate(DIAG);
    console.log(`\n=== ${path} @${width} (viewport ${info.vw}, doc ${info.docWidth}) ===`);
    for (const o of info.roots.slice(0, 12)) {
        console.log(`  <${o.tag}> right=${o.right} w=${o.width} scrollable=${o.scrollable}`);
        console.log(`      class: ${o.cls || '(no class)'}`);
        console.log(`      text : "${o.text}"`);
    }
}

await browser.close();
