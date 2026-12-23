import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const BASE = 'http://localhost/Edunexa';
const SHOT_DIR = path.resolve('tests/screenshots');
fs.mkdirSync(SHOT_DIR, { recursive: true });

const pages = [
  { name: 'payroll',    url: `${BASE}/pages/shared/payroll.php` },
  { name: 'reports',    url: `${BASE}/pages/principal/reports.php` },
  { name: 'attendance', url: `${BASE}/pages/principal/attendance.php` },
  { name: 'fees',       url: `${BASE}/pages/principal/fees.php` },
];

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
const page = await context.newPage();

const consoleErrors = [];
const failedRequests = [];
page.on('console', (msg) => {
  if (msg.type() === 'error') consoleErrors.push(`[${page.url()}] ${msg.text()}`);
});
page.on('pageerror', (err) => {
  consoleErrors.push(`[PAGEERROR ${page.url()}] ${err.message}`);
});
page.on('response', (res) => {
  if (res.url().includes('/api/') && res.status() >= 400) {
    failedRequests.push(`${res.status()} ${res.url()}`);
  }
});

// Log in via real login form
await page.goto(`${BASE}/pages/login.php`, { waitUntil: 'networkidle' });
await page.fill('#email', 'principal@demo.caspa');
await page.fill('#password', 'demo123');
await Promise.all([
  page.waitForNavigation({ waitUntil: 'networkidle' }),
  page.click('#btnLogin'),
]);
console.log('Logged in ->', page.url());

const results = [];

for (const p of pages) {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto(p.url, { waitUntil: 'networkidle' });
  await page.waitForTimeout(800);

  const metrics = await page.evaluate(() => {
    const bodyText = document.body.innerText;
    const inputs = Array.from(document.querySelectorAll('input[type="date"], input[type="month"]'))
      .map(el => ({ id: el.id, val: el.value }));
    const tables = Array.from(document.querySelectorAll('table tbody')).map(tb => tb.querySelectorAll('tr').length);
    const canvases = Array.from(document.querySelectorAll('canvas')).map(c => ({ id: c.id, w: c.width, h: c.height }));
    const kpiIds = ['prTotCount','prTotBasic','prTotNet','ekStudents','ekTeachers','ekAttRate','ekCollected','ekPending','ekExp','ovRate','ovPresent','ovAbsent','ovLeave','kpiBudget','kpiExpenditure','kpiRemaining','kpiCollected','kpiPending','kpiScholarships','kpiConcessions'];
    const kpis = {};
    kpiIds.forEach(id => {
      const el = document.getElementById(id);
      if (el) kpis[id] = el.textContent.trim();
    });
    return { inputs, tables, canvases, kpis, hasDash: Object.values(kpis).some(v => v === '—' || v === '') };
  });

  await page.screenshot({ path: path.join(SHOT_DIR, `${p.name}_1280.png`), fullPage: true });

  await page.setViewportSize({ width: 375, height: 812 });
  await page.waitForTimeout(300);
  await page.screenshot({ path: path.join(SHOT_DIR, `${p.name}_375.png`), fullPage: true });

  results.push({ name: p.name, ...metrics });
}

await browser.close();

console.log('\n=== PLAYWRIGHT RESULTS ===');
console.log(JSON.stringify({ results, consoleErrors, failedRequests }, null, 2));

const hasFail = consoleErrors.length > 0
  || failedRequests.length > 0
  || results.some(r => r.hasDash || r.tables.every(c => c === 0));

process.exit(hasFail ? 1 : 0);
