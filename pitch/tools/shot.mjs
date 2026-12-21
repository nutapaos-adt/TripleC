import { chromium } from 'playwright-core';
const exe = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const out = 'C:/Users/User/Desktop/TripleC/.claude/worktrees/exciting-blackwell-6577cf/pitch/screenshots/';
const base = 'http://127.0.0.1:8012';
const b = await chromium.launch({ executablePath: exe });
const p = await (await b.newContext({ viewport: { width: 1600, height: 1000 }, locale: 'th-TH' })).newPage();
await p.goto(base + '/login');
await p.fill('input[type=email]', 'homevisit@example.com');
await p.fill('input[type=password]', 'password');
await p.keyboard.press('Enter');
await p.waitForLoadState('networkidle');
const shots = [
  ['1-dashboard', '/dashboard', null],
  ['2-careplan', '/referrals/73/care-plan', null],
  ['3-plans', '/follow-up-plans', null],
  ['4-record', '/follow-up-plans/9/record', null],
  ['5-review', '/follow-up-plans/26/review', null],
  ['6-summary', '/reports/visit-summary?period_type=month&period_value=2026-11', null],
  ['7-summary-table', '/reports/visit-summary?period_type=year&period_value=2026', 'full'],
];
for (const [name, path, full] of shots) {
  const r = await p.goto(base + path, { waitUntil: 'networkidle' });
  await p.waitForTimeout(900);
  await p.screenshot({ path: out + name + '.png', fullPage: false });
  console.log(name, r.status(), p.url());
}
await b.close();
