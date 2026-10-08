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

async function measure(path, width, mutate) {
    await page.setViewport({ width, height: 1400 });
    await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle2' });
    await new Promise((r) => setTimeout(r, 300));
    if (mutate) await page.evaluate(mutate);
    await new Promise((r) => setTimeout(r, 250));
    return page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
}

const setGridCols = () => {
    for (const el of document.querySelectorAll('[class*="grid"]')) {
        if (typeof el.className !== 'string') continue;
        if (/\blg:grid-cols-3\b/.test(el.className)) {
            el.style.gridTemplateColumns = 'minmax(0,1fr)';
        }
    }
};

const tracePath = () => {
    // Walk up from the overflowing card and report the chain.
    const vw = window.innerWidth;
    const out = [];
    const cards = [...document.querySelectorAll('[class*="rounded-3xl"]')];
    for (const card of cards) {
        if (card.getBoundingClientRect().right > vw + 1) {
            let p = card;
            while (p && p !== document.body) {
                out.push(`${p.tagName.toLowerCase()} [${(typeof p.className === 'string' ? p.className : '').slice(0, 80)}] w=${Math.round(p.getBoundingClientRect().width)}`);
                p = p.parentElement;
            }
            break;
        }
    }
    return out;
};

console.log('/admin/topics @390 baseline            :', await measure('/admin/topics', 390));
console.log('/admin/topics @390 explicit grid-cols-1 :', await measure('/admin/topics', 390, setGridCols));

// What is the chain?
await page.setViewport({ width: 390, height: 1400 });
await page.goto(`${BASE}/admin/topics`, { waitUntil: 'networkidle2' });
await new Promise((r) => setTimeout(r, 300));
console.log('\nancestor chain of first overflowing card:');
for (const line of await page.evaluate(tracePath)) console.log('  ' + line);

// Candidate: does the table wrapper actually scroll?
const tableInfo = await page.evaluate(() => {
    const wrap = document.querySelector('.overflow-x-auto');
    if (!wrap) return null;
    return {
        client: wrap.clientWidth,
        scroll: wrap.scrollWidth,
        ox: getComputedStyle(wrap).overflowX,
        parentClass: (typeof wrap.parentElement?.className === 'string' ? wrap.parentElement.className : '').slice(0, 90),
    };
});
console.log('\ntable wrapper:', JSON.stringify(tableInfo));

console.log('\n/admin/topics/25/edit @1280 baseline :', await measure('/admin/topics/25/edit', 1280));
console.log('/admin/topics/25/edit @1280 fieldset :', await measure(
    '/admin/topics/25/edit',
    1280,
    () => document.querySelectorAll('fieldset').forEach((el) => (el.style.minWidth = '0')),
));
console.log('/admin/topics/25/edit @1280 +card   :', await measure(
    '/admin/topics/25/edit',
    1280,
    () => {
        document.querySelectorAll('fieldset').forEach((el) => (el.style.minWidth = '0'));
        document.querySelectorAll('[class*="rounded-3xl"]').forEach((el) => (el.style.minWidth = '0'));
    },
));

await browser.close();
