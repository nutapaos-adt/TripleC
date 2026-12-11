import { chromium } from 'playwright-core';
import fs from 'fs';
const exe = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const outDir = 'C:/Users/User/Desktop/TripleC/.claude/worktrees/exciting-blackwell-6577cf/pitch/clip/';
fs.mkdirSync(outDir, { recursive: true });
const base = 'http://127.0.0.1:8013';
const b = await chromium.launch({ executablePath: exe });
const ctx = await b.newContext({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1, locale: 'th-TH' });
const tc = Date.now();
const p = await ctx.newPage();

// ซับไตเติลล่างจอ + เคอร์เซอร์เห็นได้ — ฉีดใหม่ทุกหน้า
await p.addInitScript(() => {
  const mk = () => {
    if (document.getElementById('__cap')) return;
    const c = document.createElement('div');
    c.id = '__cap';
    c.style.cssText = 'position:fixed;left:50%;bottom:44px;transform:translateX(-50%);z-index:99999;background:rgba(11,60,71,.92);color:#fff;font:600 40px/1.35 Anuphan,Sarabun,"Leelawadee UI",sans-serif;padding:14px 38px;border-radius:18px;max-width:80%;text-align:center;box-shadow:0 8px 30px rgba(0,0,0,.3);transition:opacity .3s';
    c.textContent = sessionStorage.getItem('cap') || '';
    c.style.opacity = c.textContent ? 1 : 0;
    document.documentElement.appendChild(c);
  };
  document.addEventListener('DOMContentLoaded', mk);
  window.__setCap = (t) => { sessionStorage.setItem('cap', t); mk(); const c = document.getElementById('__cap'); c.textContent = t; c.style.opacity = t ? 1 : 0; };
});
const cap = (t) => p.evaluate((t) => window.__setCap && window.__setCap(t), t);
const wait = (s) => p.waitForTimeout(s * 1000 * 0.88);
const smoothScroll = async (y, s) => { await p.evaluate(([y, s]) => window.scrollTo({ top: y, behavior: 'smooth' }), [y, s]); await wait(s); };

// ล็อกอิน (ก่อนเริ่มนับเวลาคลิป — ตัดช่วงนี้ทิ้งตอนตัดต่อ ถ้ามี)
await p.goto(base + '/login');
await p.fill('input[type=email]', 'homevisit@example.com');
await p.fill('input[type=password]', 'password');
await p.keyboard.press('Enter');
await p.waitForLoadState('networkidle');
const cdp = await ctx.newCDPSession(p);
const frames = [];
cdp.on("Page.screencastFrame", async (f) => { frames.push({ ts: f.metadata.timestamp, data: Buffer.from(f.data, "base64") }); try { await cdp.send("Page.screencastFrameAck", { sessionId: f.sessionId }); } catch {} });
await cdp.send("Page.startScreencast", { format: "jpeg", quality: 85, maxWidth: 1920, maxHeight: 1080, everyNthFrame: 1 });
const t0 = Date.now(); console.log("login offset", ((t0 - tc) / 1000).toFixed(1));
const log = (m) => console.log(((Date.now() - t0) / 1000).toFixed(1) + 's ' + m);

// 1) แดชบอร์ด 0–9
await p.goto(base + '/dashboard', { waitUntil: 'networkidle' });
await cap('ข้อมูลผู้ป่วยหลังจำหน่าย รวมไว้หน้าเดียว'); log('dashboard');
await wait(4);
await smoothScroll(420, 2.5);
await cap('แจ้งเตือนเคสที่ยังไม่มีนัดถัดไป'); await wait(2.5);

// 2) เคสใหม่ → AI ร่าง → พยาบาลยืนยัน 9–24
await p.goto(base + '/referrals/73/care-plan', { waitUntil: 'networkidle' });
await cap('หอส่งเคสเข้าระบบ  AI ร่างสรุปให้'); log('careplan');
await wait(3.5);
await smoothScroll(900, 3);
await cap('พยาบาลตรวจ แก้ไข แล้วยืนยันแผน'); await wait(3);
await p.evaluate(() => window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' })); await wait(3);

// 3) ตารางติดตาม 24–32
await p.goto(base + '/follow-up-plans', { waitUntil: 'networkidle' });
await cap('ระบบสร้างนัดเยี่ยมให้อัตโนมัติ'); log('plans');
await wait(4);
await smoothScroll(300, 2);
await wait(2);

// 4) บันทึกผล 32–42
await p.goto(base + '/follow-up-plans/9/record', { waitUntil: 'networkidle' });
await cap('บันทึกผลหน้างาน ฟอร์มตามประเภทเคส'); log('record');
await wait(3);
await smoothScroll(700, 3);
await smoothScroll(1500, 3);

// 5) วิเคราะห์ผล + ตัดสินใจ 42–52
await p.goto(base + '/follow-up-plans/1/review', { waitUntil: 'networkidle' });
await cap('AI วิเคราะห์ความเสี่ยง พยาบาลเป็นผู้ตัดสินใจ'); log('review');
await wait(3);
await smoothScroll(1100, 3.5);
await smoothScroll(2200, 3.5);

// 6) สรุปตัวชี้วัด 52–60
await p.goto(base + '/reports/visit-summary?period_type=month&period_value=2026-11', { waitUntil: 'networkidle' });
await cap('สรุปตัวชี้วัดงานเยี่ยมบ้านให้อัตโนมัติ'); log('summary');
await wait(3.5);
await smoothScroll(700, 3);
await cap('');
log('end');
await cdp.send("Page.stopScreencast");

console.log("frames", frames.length);
import path from "path";
const fd = "frames"; fs.rmSync(fd,{recursive:true,force:true}); fs.mkdirSync(fd);
frames.forEach((f,i)=>fs.writeFileSync(path.join(fd,String(i).padStart(5,"0")+".jpg"), f.data));
fs.writeFileSync("frames.json", JSON.stringify(frames.map(f=>f.ts)));
console.log("saved frames");
