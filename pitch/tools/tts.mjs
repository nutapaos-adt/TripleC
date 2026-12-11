// สร้างไฟล์เสียงบรรยายจาก Botnoi Voice  ใช้: node tools/tts.mjs 1 [2 3 ...]   (ไม่มีเลข = ทุกฉาก)
import fs from 'fs';
const env = fs.readFileSync(new URL('../.env', import.meta.url), 'utf8');
const token = env.match(/^BOTNOI_TOKEN=(.*)$/m)?.[1]?.trim();
if (!token) throw new Error('ไม่พบ BOTNOI_TOKEN ใน pitch/.env');
const SPEAKER = process.env.BOTNOI_SPEAKER || '23'; // โบ V2 (speaker 23, ผู้หญิง; เอวา V2 = 8); ห้ามใช้ endpoint V1 (generate_audio) เพราะ V1 speaker 8 = Leo ผู้ชาย)
const SPEED = Number(process.env.BOTNOI_SPEED || 1);
const lines = {
  1: 'เมื่อผู้ป่วยพร้อมกลับบ้าน พยาบาลหอผู้ป่วยกรอกข้อมูลส่งเยี่ยมบ้านครั้งเดียว ในหน้าเว็บ',
  2: 'ข้อมูลเข้าสู่ Chira Continuity Care ทันที ทีมเยี่ยมบ้านเห็นเคสใหม่ และหอผู้ป่วยติดตามสถานะเคสของตัวเองได้',
  3: 'หน้าแรกคือแดชบอร์ดของทีม บอกว่าวันนี้ต้องทำอะไร และเตือนบ้านสีแดงที่ยังไม่มีนัดถัดไป เพื่อไม่ให้ผู้ป่วยหลุดจากการติดตาม',
  4: 'จากนั้นเอไอร่างสรุปเคสไว้ให้ พยาบาลตรวจ แก้ไข แล้วกดยืนยัน เอไอเป็นเพียงร่าง คนเป็นผู้ตัดสินใจเสมอ',
  5: 'เมื่อยืนยันแผนแล้ว ระบบสร้างนัดเยี่ยมให้เองตามความรุนแรงของผู้ป่วย และพิมพ์ใบเยี่ยมพกไปหน้างานได้',
  6: 'ทีมออกเยี่ยมบ้านหรือโทรติดตามตามนัด พร้อมใบเยี่ยมที่พิมพ์ไปบันทึกข้อมูลหน้างาน',
  7: 'กลับมาบันทึกผล เอไอช่วยวิเคราะห์สัญญาณเสี่ยง แล้วพยาบาลเป็นผู้เลือก ติดตามซ้ำ ส่งต่อ หรือปิดเคส',
  8: 'ทุกการบันทึกถูกสรุปเป็นตัวชี้วัดและรายงานประจำเดือนโดยอัตโนมัติ ผู้บริหารเห็นผลได้ทันที',
};
const ids = process.argv.slice(2).length ? process.argv.slice(2).map(Number) : Object.keys(lines).map(Number);
fs.mkdirSync(new URL('../audio/', import.meta.url), { recursive: true });
for (const n of ids) {
  const r = await fetch('https://api-voice.botnoi.ai/openapi/v1/generate_audio_v2', {
    method: 'POST',
    headers: { 'botnoi-token': token, 'Content-Type': 'application/json' },
    body: JSON.stringify({ text: lines[n], speaker: SPEAKER, volume: 1, speed: SPEED, type_media: 'mp3', save_file: 'True', language: 'th', page: 'user' }),
  });
  const body = await r.text();
  let j; try { j = JSON.parse(body); } catch { console.log(n, 'HTTP', r.status, body.slice(0, 300)); continue; }
  const url = j.audio_url || j.data?.audio_url;
  if (!url) { console.log(n, 'HTTP', r.status, JSON.stringify(j).slice(0, 400)); continue; }
  const a = await fetch(url);
  fs.writeFileSync(new URL(`../audio/s${n}.mp3`, import.meta.url), Buffer.from(await a.arrayBuffer()));
  console.log(n, 'saved', (await fs.promises.stat(new URL(`../audio/s${n}.mp3`, import.meta.url))).size, 'bytes; points left:', j.point ?? j.data?.point ?? '?');
}
