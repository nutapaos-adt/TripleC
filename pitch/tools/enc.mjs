import fs from 'fs';
import { spawn } from 'child_process';
const ts = JSON.parse(fs.readFileSync('frames.json'));
const out = process.argv[2];
const FPS = 20, start = ts[0], dur = ts[ts.length - 1] - start;
const ff = spawn('C:/Users/User/AppData/Local/ms-playwright/ffmpeg-1011/ffmpeg-win64.exe',
  ['-y', '-f', 'image2pipe', '-framerate', String(FPS), '-c:v', 'mjpeg', '-i', 'pipe:0', '-c:v', 'libvpx', '-b:v', '4M', '-pix_fmt', 'yuv420p', '-an', out],
  { stdio: ['pipe', 'inherit', 'inherit'] });
ff.stdin.on('error', (e) => console.log('stdin err', e.code));
let j = 0, n = Math.floor(dur * FPS);
for (let k = 0; k < n; k++) {
  const t = start + k / FPS;
  while (j + 1 < ts.length && ts[j + 1] <= t) j++;
  const buf = fs.readFileSync('frames/' + String(j).padStart(5, '0') + '.jpg');
  if (!ff.stdin.write(buf)) await new Promise((r) => ff.stdin.once('drain', r));
}
ff.stdin.end();
await new Promise((r) => ff.on('close', r));
console.log('done', n / FPS, 's');
