{{-- สไตล์ร่วมของหน้าผลติดตาม/ผลการเยี่ยม/รายละเอียดเคส (ดีไซน์ใหม่) — ฝังในหน้าเพื่อไม่ต้อง build CSS ใหม่ตอนอัปขึ้นเซิร์ฟเวอร์ --}}
<style>
.rs-hero{display:flex;gap:var(--space-4);align-items:center;flex-wrap:wrap;border-left:6px solid var(--color-neutral-300);padding:var(--space-4) var(--space-5);}
.rs-hero.risk{border-left-color:var(--color-risk);}.rs-hero.watch{border-left-color:#D9A22B;}.rs-hero.ok{border-left-color:var(--color-success);}
.rs-hero-actions{display:flex;gap:var(--space-2);flex-wrap:wrap;justify-content:flex-end;margin-left:auto;}
@media (max-width:700px){.rs-hero-actions{justify-content:flex-start;width:100%;}}
.rs-hero .rs-name{font-size:19px;font-weight:700;line-height:1.3;}
.rs-av{width:46px;height:46px;border-radius:50%;background:var(--color-primary-100);color:var(--color-primary-700);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:16px;flex-shrink:0;}
.rs-av.risk{background:var(--color-risk-tint);color:var(--color-risk);}.rs-av.watch{background:var(--color-warning-tint);color:var(--color-warning);}.rs-av.ok{background:var(--color-success-tint);color:var(--color-success);}
.rs-steps{display:flex;align-items:center;gap:6px;font-size:12.5px;flex-wrap:wrap;}
.rs-step{padding:3px 12px;border-radius:999px;background:var(--color-neutral-100);color:var(--color-neutral-500);}
.rs-step.done{background:var(--color-success-tint);color:var(--color-success);}
.rs-step.now{background:var(--color-primary-100);color:var(--color-primary-700);border:1.5px solid var(--color-primary-700);font-weight:700;}
.rs-alert{background:var(--color-risk-tint);border:1px solid #F3B8B2;border-radius:var(--radius-lg);padding:var(--space-4) var(--space-5);}
.rs-sec{font-size:13px;font-weight:700;color:var(--color-primary-700);margin:0 0 var(--space-3);display:flex;align-items:center;gap:8px;}
.rs-sec::after{content:"";flex:1;height:1px;background:var(--color-neutral-200);}
.rs-alert .rs-sec{color:var(--color-risk);}.rs-alert .rs-sec::after{background:#F3B8B2;}
.rs-tiles{display:flex;gap:var(--space-3);flex-wrap:wrap;}
.rs-tile{background:var(--color-primary-50);border-radius:var(--radius-md);padding:8px 14px;flex:1 1 90px;max-width:200px;}
.field.rs-blk{margin-bottom:0;}
.field-grid:has(.rs-blk){gap:14px var(--space-5);}
.rs-tile .k{display:block;font-size:12.5px;color:var(--color-neutral-500);}
.rs-tile b{display:block;font-size:19px;line-height:1.25;}
.rs-tile.bad{background:var(--color-risk-tint);}.rs-tile.bad b{color:var(--color-risk);}
.rs-quote{border-left:3px solid var(--color-primary-300);padding:2px 12px;color:var(--color-neutral-700);white-space:pre-line;}
.rs-kv{display:flex;gap:10px;padding:4px 0;border-bottom:1px dashed var(--color-neutral-200);}
.rs-kv:last-child{border-bottom:0;}.rs-kv>span:first-child{min-width:150px;color:var(--color-neutral-500);}
details.rs-fold{border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);margin-top:8px;overflow:hidden;}
details.rs-fold>summary{background:var(--color-primary-50);padding:9px 12px;font-weight:700;cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center;gap:8px;}
details.rs-fold>summary::-webkit-details-marker{display:none;}
details.rs-fold>summary::after{content:"▸";color:var(--color-neutral-500);transition:transform .15s;}
details.rs-fold[open]>summary::after{transform:rotate(90deg);}
details.rs-fold>.rs-body{padding:8px 12px;}
.rs-stack{display:flex;flex-direction:column;gap:var(--space-4);}
.rs-tiles.top .rs-tile{background:#fff;border:1px solid var(--color-neutral-200);box-shadow:var(--shadow-sm,0 1px 2px rgba(16,24,40,.06));padding:12px 16px;}
.rs-tiles.top .rs-tile.bad{background:var(--color-risk-tint);border-color:#F3B8B2;}
.rs-filters{display:flex;gap:8px;flex-wrap:wrap;align-items:center;}
.rs-fpill{border:1.5px solid var(--color-neutral-200);background:#fff;border-radius:999px;padding:6px 14px;font-size:13.5px;color:var(--color-neutral-900);text-decoration:none;}
.rs-fpill.on{border-color:var(--color-primary-700);background:var(--color-primary-100);color:var(--color-primary-800);font-weight:700;}
.rs-fpill .n{font-weight:700;margin-left:4px;}
.rs-pcard{display:flex;gap:var(--space-4);align-items:center;flex-wrap:wrap;border-left:6px solid var(--color-neutral-300);transition:transform .12s,box-shadow .12s;padding:var(--space-4) var(--space-5);}
.rs-pcard:hover{transform:translateY(-1px);box-shadow:var(--shadow-md);}
.rs-pcard.risk{border-left-color:var(--color-risk);}.rs-pcard.watch{border-left-color:#D9A22B;}.rs-pcard.ok{border-left-color:var(--color-success);}
.rs-pcard .mid{flex:1;min-width:240px;}.rs-pcard .side{text-align:right;min-width:150px;}
.rs-tl{display:flex;gap:var(--space-4);}
.rs-rail{width:20px;display:flex;flex-direction:column;align-items:center;padding-top:24px;flex-shrink:0;}
.rs-dot{width:14px;height:14px;border-radius:50%;background:var(--color-neutral-300);border:3px solid #fff;box-shadow:0 0 0 1.5px var(--color-neutral-300);flex-shrink:0;}
.rs-dot.risk{background:var(--color-risk);box-shadow:0 0 0 1.5px var(--color-risk);}
.rs-line{flex:1;width:2px;background:var(--color-neutral-200);margin-top:4px;}
.rs-tabs{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;padding:6px;background:#fff;border:1px solid var(--color-neutral-200);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);}
.rs-tab{display:flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:8px 12px;cursor:pointer;color:var(--color-neutral-700);border:0;background:transparent;border-radius:var(--radius-md);font:inherit;font-size:16px;font-weight:600;line-height:1.3;transition:background .12s,color .12s,box-shadow .12s;}
.rs-tab svg{width:20px;height:20px;flex-shrink:0;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;}
.rs-tab:hover{background:var(--color-primary-50);color:var(--color-primary-700);}
.rs-tab.on{background:var(--color-primary-700);color:#fff;font-weight:700;box-shadow:0 2px 6px rgba(23,112,127,.35);}
.rs-tab .n{display:inline-block;min-width:22px;padding:0 7px;border-radius:999px;background:var(--color-primary-100);color:var(--color-primary-800);font-size:13px;font-weight:700;line-height:22px;text-align:center;}
.rs-tab.on .n{background:rgba(255,255,255,.22);color:#fff;}
@media (max-width:700px){.rs-tabs{grid-template-columns:repeat(2,minmax(0,1fr));}.rs-tab{font-size:15px;min-height:44px;}}
.rs-pane{display:none;}.rs-pane.on{display:block;}
.rs-strip{display:flex;flex-wrap:wrap;gap:4px 22px;align-items:baseline;background:#fff;border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);padding:7px 14px;font-size:13.5px;color:var(--color-neutral-500);}
.rs-strip b{color:var(--color-neutral-900);font-size:15px;margin-left:4px;}
.rs-strip .bad,.rs-strip .bad b{color:var(--color-risk);}
.rs-tlcard{padding:8px 14px 4px;}
.rs-tlhead{font-size:13px;font-weight:700;color:var(--color-neutral-700);}
.rs-tlcard .rs-hs .chip{font-size:11.5px;padding:0 8px;line-height:18px;margin:0;}
.rs-htl{display:flex;overflow-x:auto;padding:0 2px 4px;}
.rs-hs{flex:1;min-width:116px;position:relative;display:flex;flex-direction:column;align-items:center;text-align:center;gap:0;padding-top:20px;font-size:13px;line-height:1.35;}
.rs-hs::before{content:"";position:absolute;top:7px;left:-50%;right:50%;height:3px;background:var(--color-primary-500);}
.rs-hs:first-child::before{display:none;}
.rs-hs.next::before{background:repeating-linear-gradient(90deg,var(--color-neutral-300) 0 6px,transparent 6px 11px);}
.rs-hs.next.first-next::before{background:var(--color-primary-500);}
.rs-hs .hd{position:absolute;top:1px;left:50%;margin-left:-7px;width:14px;height:14px;border-radius:50%;background:var(--color-primary-500);border:3px solid #fff;box-shadow:0 0 0 1.5px var(--color-primary-500);}
.rs-hs.risk .hd{background:var(--color-risk);box-shadow:0 0 0 1.5px var(--color-risk);}
.rs-hs.next .hd{background:#fff;box-shadow:0 0 0 2px var(--color-neutral-300);}
.rs-hs.next.first-next .hd{background:var(--color-primary-100);box-shadow:0 0 0 2px var(--color-primary-700);}
.rs-hs b{font-size:14px;}.rs-hs span{font-size:12.5px;color:var(--color-neutral-700);padding:0 6px;}.rs-hs em{font-style:normal;margin-top:3px;}
.addr-card{border:1px solid var(--color-neutral-200);border-left:5px solid var(--color-primary-500);border-radius:var(--radius-md);padding:var(--space-3) var(--space-4);background:#fff;}
.addr-card.pending{border-left-color:#D9A22B;background:var(--color-warning-tint);}
.addr-head{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px;}
.addr-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:var(--space-3);}
.addr-zone{margin-top:var(--space-3);padding-top:var(--space-3);border-top:1px dashed #D9A22B;}
.rs-decide-bar{position:sticky;bottom:0;z-index:5;background:var(--color-primary-900);color:#fff;border-radius:var(--radius-lg);padding:12px 18px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;box-shadow:0 -4px 16px rgba(11,60,71,.25);}
</style>
