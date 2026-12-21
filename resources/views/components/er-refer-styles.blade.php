{{-- สไตล์ของโมดูล "ติดตามผู้ป่วย Refer out" (ER) — ฝังในหน้าเพื่อไม่ต้อง build CSS ใหม่ตอนอัปขึ้นเซิร์ฟเวอร์ (เหมือน results-styles)
     คัดจาก prototypes/v8-er-refer-out/er-refer-out.html เฉพาะส่วนที่ resources/css/design-system.css ยังไม่มี หรือมีแต่หน้าตาต่างกัน
     ส่วนที่ชนกับคลาสเดิม (wb-sum, radio-card, choice-opt, timeline, info-list, kpi-tile, modal) กำหนดภายใต้ .er-page เท่านั้น --}}
<style>
.er-page{display:flex;flex-direction:column;gap:var(--space-6);}
.er-page .hide,.hide{display:none!important;}
.er-page [hidden]{display:none!important;}
.er-page .caption{font-size:12.5px;line-height:18px;}
.er-page .crumb{font-size:13px;color:var(--color-neutral-700);margin-bottom:4px;}
.er-page .crumb a{color:var(--color-primary-700);font-weight:700;}
.er-page .crumb a:hover{text-decoration:underline;}
.er-page .page-head .h1{font-size:26px;line-height:34px;font-weight:800;}
.er-page .btn-lg{min-height:52px;font-size:16px;padding:12px 28px;}
.er-page .btn-sm{min-height:38px;}
.er-page a.btn{text-decoration:none;}
.er-page .linkbtn{background:none;border:0;padding:0;font:inherit;color:inherit;cursor:pointer;text-align:left;}
.er-page .linkbtn:hover{text-decoration:underline;text-underline-offset:3px;}
.er-page .tnum{font-variant-numeric:tabular-nums;}

/* ---- chips / tags (ข้อความควบคู่สีเสมอ) ---- */
.chip-mil{background:#E8F0FA;color:#2B6CB0;border:1px solid #C5D8F0;}
.alg-tag{display:inline-flex;align-items:center;font-size:11.5px;line-height:18px;font-weight:700;padding:0 8px;border-radius:var(--radius-pill);background:var(--color-risk-tint);color:var(--color-risk);border:1px solid #F3C1BB;overflow-wrap:anywhere;}
.mil-tag{display:inline-flex;align-items:center;font-size:11.5px;line-height:18px;font-weight:700;padding:0 8px;border-radius:var(--radius-pill);background:#E8F0FA;color:#2B6CB0;border:1px solid #C5D8F0;white-space:nowrap;}
.chip-t-stroke_fast_track{background:var(--color-primary-100);color:var(--color-primary-700);}
.chip-t-stemi{background:#E8F0FA;color:#2B6CB0;}
.chip-t-trauma{background:var(--color-warning-tint);color:var(--color-warning);}
.chip-t-other{background:var(--color-neutral-100);color:var(--color-neutral-700);}
.btn-hv{background:var(--color-success);color:#fff;box-shadow:0 1px 2px rgba(0,0,0,.14),0 4px 12px rgba(31,122,58,.28);}
.btn-hv:hover{background:#186230;}
.zone-note{font-size:13px;font-weight:600;color:var(--color-neutral-700);}
.hv-line{display:flex;align-items:center;gap:10px;flex-wrap:wrap;}

/* ---- KPI (กดเพื่อกรอง) ---- */
.er-page .kpi-grid{grid-template-columns:repeat(3,1fr);}
.er-page a.kpi-tile{text-decoration:none;color:inherit;cursor:pointer;}
.er-page .kpi-tile.sel{outline:3px solid rgba(23,112,127,.35);outline-offset:1px;}
.er-page .kpi-value small{font-size:14px;font-weight:600;}
.kpi-tile.k-red{background:linear-gradient(180deg,#FDECEA,#fff 70%);border-color:#F3C1BB;} .k-red .kpi-ico{background:#C8321F;}
.k-red .kpi-value{color:var(--color-risk);}

/* ---- แถบเตือน ---- */
.er-page .wb-alert{flex-wrap:wrap;}
.er-page .wb-alert .txt{min-width:200px;}
.er-page .note{border-radius:var(--radius-md);padding:var(--space-3) var(--space-4);font-size:14px;line-height:22px;margin-top:var(--space-3);}
.er-page .note.info{background:var(--color-primary-100);color:var(--color-primary-800);}
.er-page .note.ok{background:var(--color-success-tint);color:var(--color-success);}
.er-page .note.risk{background:var(--color-risk-tint);color:var(--color-risk);}
.er-page .note.warn{background:var(--color-warning-tint);color:var(--color-warning);}
.er-page .banner-text p{margin:2px 0 0;}
.er-err{font-size:12.5px;color:var(--color-risk);margin-top:6px;font-weight:600;}
.er-errbox{background:var(--color-risk-tint);border:1px solid var(--color-risk);border-left-width:6px;border-radius:var(--radius-lg);padding:var(--space-4) var(--space-5);color:var(--color-risk);}
.er-errbox ul{margin:6px 0 0;padding-left:20px;}
.er-page .has-error input,.er-page .has-error select,.er-page .has-error textarea{border-color:var(--color-risk);background:var(--color-risk-tint);}

/* ---- ตัวกรอง ---- */
.er-page .pill{cursor:pointer;color:inherit;text-decoration:none;}
.er-page .pill.is-on{color:#fff;}
.pill-label{font-size:13px;font-weight:700;color:var(--color-neutral-700);align-self:center;min-width:44px;}
.filter-rows{display:flex;gap:var(--space-3);flex-wrap:wrap;align-items:flex-end;}
.filter-rows .field{margin:0;flex:1;min-width:240px;}
.er-page .card-head{flex-wrap:wrap;gap:var(--space-3);}
.er-page input[type="search"],.er-page input[type="time"]{width:100%;background:#fff;border:1.5px solid var(--color-neutral-300);border-radius:var(--radius-md);padding:11px 14px;font-family:inherit;font-size:15px;color:var(--color-neutral-900);min-height:46px;line-height:1.4;}
.er-page input[type="search"]:focus,.er-page input[type="time"]:focus{outline:none;border-color:var(--color-primary-700);box-shadow:0 0 0 4px rgba(23,112,127,.26);}
.er-page input[type="time"],.er-page input[type="date"],.er-page input[type="datetime-local"],.er-page input[type="text"],.er-page input[type="tel"],.er-page input[type="number"],.er-page select{min-height:46px;box-sizing:border-box;line-height:1.4;}
.er-page input[type="time"],.er-page input[type="datetime-local"]{-webkit-appearance:none;appearance:none;display:block;}
.er-page input[type="time"]::-webkit-datetime-edit,.er-page input[type="datetime-local"]::-webkit-datetime-edit{padding:0;}
.er-page input[type="time"]::-webkit-calendar-picker-indicator,.er-page input[type="datetime-local"]::-webkit-calendar-picker-indicator{cursor:pointer;opacity:.7;}
.er-page .field input[readonly]{background:var(--color-neutral-100);color:var(--color-neutral-700);}

/* ---- รายการเคส (การ์ด 3 โซน) ---- */
.er-page .wb-list>li.wb-empty{text-align:center;}
.er-page .wb-sum{grid-template-columns:minmax(380px,1.3fr) minmax(0,1fr) 300px;gap:0;padding:0;align-items:stretch;}
.wb-z{padding:var(--space-3) var(--space-4);min-width:0;display:flex;flex-direction:column;justify-content:center;gap:4px;}
.wb-z+.wb-z{border-left:1px solid var(--color-neutral-200);}
.wb-z1{flex-direction:row;align-items:center;justify-content:flex-start;gap:var(--space-3);}
.wb-z3{align-items:flex-end;gap:8px;min-width:0;flex-direction:row;flex-wrap:wrap;justify-content:flex-end;align-content:center;}
.wb-chips{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:4px;}
.wb-sub{font-size:13px;color:var(--color-neutral-500);font-variant-numeric:tabular-nums;}
.wb-hosp{font-weight:700;font-size:14.5px;overflow-wrap:anywhere;}
.wb-dxl{font-size:13.5px;color:var(--color-neutral-700);overflow-wrap:anywhere;}
.wb-inl{display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--color-neutral-700);font-variant-numeric:tabular-nums;width:fit-content;}
.wb-inl svg{width:14px;height:14px;flex:none;color:var(--color-primary-700);}
.wb-acts{display:flex;gap:8px;align-items:center;flex-wrap:wrap;justify-content:flex-end;}
.er-page .wb-detail .wb-dl{margin-bottom:var(--space-3);}
.er-page .wb-foot{margin:0 var(--space-5) var(--space-5);}
@media (max-width:1180px){
  .er-page .wb-sum{grid-template-columns:minmax(0,1fr) minmax(0,1fr);}
  .wb-z3{grid-column:1/-1;border-left:0!important;border-top:1px solid var(--color-neutral-200);min-width:0;justify-content:space-between;flex-wrap:wrap;}
}
@media (max-width:700px){
  .er-page .wb-sum{grid-template-columns:minmax(0,1fr);padding:0;}
  .wb-z+.wb-z{border-left:0;border-top:1px solid var(--color-neutral-200);}
  .wb-z3{justify-content:flex-start;}
  .wb-acts{justify-content:flex-start;}
  .er-page .btn-lg{width:100%;}
}

/* ---- ฟอร์ม ---- */
.call-steps{display:flex;flex-direction:column;gap:var(--space-5);}
.q-card .card-head{padding-bottom:var(--space-4);border-bottom:1px solid var(--color-neutral-100);}
.q-card .card-head .h2{display:flex;align-items:center;gap:10px;}
.qn{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:50%;background:var(--color-primary-700);color:#fff;font-size:13px;font-weight:800;flex:none;}
.qn.sq{border-radius:8px;width:28px;height:28px;}
.sec-tag{font-size:12px;font-weight:700;padding:2px 10px;border-radius:var(--radius-pill);background:var(--color-primary-100);color:var(--color-primary-700);}
.er-page .field label,.er-page .field .label{display:block;font-size:13.5px;font-weight:700;color:var(--color-neutral-900);margin-bottom:var(--space-2);}
.req{color:var(--color-risk);}
.g12{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:var(--space-5);padding:var(--space-5);align-items:start;}
.fgroup .g12{padding-top:0;}
.g12 .field{margin:0;min-width:0;}
.g12 .c2{grid-column:span 2;}.g12 .c3{grid-column:span 3;}.g12 .c4{grid-column:span 4;}.g12 .c6{grid-column:span 6;}.g12 .c8{grid-column:span 8;}.g12 .c12{grid-column:1/-1;}
.g12 .end{align-self:end;}
.g12 .end .btn{width:100%;min-height:46px;}
.fgroup{padding-bottom:var(--space-2);}
.fgroup+.fgroup{border-top:1px solid var(--color-neutral-100);padding-top:var(--space-4);}
.fg-h{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:0 var(--space-5);margin-bottom:var(--space-4);font-size:13px;font-weight:800;letter-spacing:.03em;color:var(--color-primary-700);}
.fgroup:first-of-type{padding-top:var(--space-4);}
.q-card .g12>.c12>.banner{margin:0;}
.seg-row{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;}
.seg-row .choice-opt.box{justify-content:flex-start;min-height:46px;padding:8px 12px;font-size:14px;}
.form-actions{display:flex;gap:var(--space-3);flex-wrap:wrap;align-items:center;padding:var(--space-2) 0 var(--space-6);}
.tag-row{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;}
.tag-row .btn{min-height:34px;padding:4px 10px;font-size:13px;}
.er-page .choice-row{display:flex;flex-wrap:wrap;gap:8px 20px;align-items:center;}
.er-page .choice-opt{display:flex;align-items:center;gap:8px;font-size:14.5px;color:var(--color-neutral-900);cursor:pointer;white-space:normal;}
.er-page .choice-opt.box{border:1.5px solid var(--color-neutral-300);border-radius:var(--radius-md);padding:8px 14px;background:#fff;}
.er-page .choice-opt.box:has(input:checked){border-color:var(--color-primary-700);background:var(--color-primary-100);color:#115C69;font-weight:700;}
.er-page .choice-opt input{width:22px;height:22px;}
.er-page .field label.choice-opt{display:flex;margin-bottom:0;font-size:14.5px;font-weight:400;}
.zone-box{display:flex;align-items:center;gap:var(--space-3);flex-wrap:wrap;padding:var(--space-3) var(--space-4);border-radius:var(--radius-md);background:var(--color-neutral-100);font-size:14px;}
.zone-lock .choice-row{pointer-events:none;opacity:.75;}
.er-page .field .hint{margin-top:4px;}
@media (max-width:1100px){.g12 .c3,.g12 .c4,.g12 .c8{grid-column:span 6;}.g12 .c2{grid-column:span 3;}}
@media (max-width:700px){.g12{gap:var(--space-4);padding:var(--space-4);}.fgroup .g12{padding-top:0;}.fg-h{padding:0 var(--space-4);}.g12 .c2,.g12 .c3,.g12 .c4,.g12 .c6,.g12 .c8{grid-column:1/-1;}.seg-row{grid-template-columns:1fr;}.form-actions .btn{width:100%;}}

/* ---- แพทย์เวร Consult (หลายแถว) ---- */
.doc-list{display:flex;flex-direction:column;gap:var(--space-3);margin-bottom:var(--space-3);}
.doc-head,.doc-row{display:grid;grid-template-columns:190px minmax(0,1fr) 46px;gap:var(--space-3);align-items:center;}
.doc-head{font-size:12.5px;font-weight:700;color:var(--color-neutral-500);margin-bottom:-4px;}
.doc-row select{border-left-width:5px;}
.doc-row.r-staff select{border-left-color:var(--color-primary-700);}
.doc-row.r-intern select{border-left-color:#2B6CB0;}
.doc-del{width:46px;height:46px;padding:0;display:inline-flex;align-items:center;justify-content:center;background:#fff;border:1.5px solid var(--color-neutral-300);border-radius:var(--radius-md);color:var(--color-neutral-700);cursor:pointer;transition:background .15s ease,border-color .15s ease,color .15s ease;}
.doc-del svg{width:20px;height:20px;}
.doc-del:hover:not(:disabled){background:var(--color-risk-tint);border-color:var(--color-risk);color:var(--color-risk);}
.doc-del:focus-visible{outline:3px solid var(--color-primary-700);outline-offset:2px;}
.doc-del:disabled{opacity:.4;cursor:not-allowed;}
.doc-foot{display:flex;flex-wrap:wrap;align-items:center;gap:var(--space-3);}
.doc-foot .hint{margin:0;}
@media (max-width:700px){
 .doc-head{display:none;}
 .doc-row{grid-template-columns:minmax(0,1fr) 46px;padding:var(--space-3);border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);background:var(--color-neutral-100);}
 .doc-row select{grid-column:1/2;}
 .doc-row .doc-del{grid-column:2/3;grid-row:1;}
 .doc-row input{grid-column:1/-1;}
}

/* ---- หน้าบันทึกผลการติดตาม ---- */
.strip{padding:var(--space-4) var(--space-5);display:flex;flex-direction:column;gap:var(--space-4);border-left:6px solid var(--color-neutral-300);}
.strip.sev-red{border-left-color:#D92D20;}.strip.sev-yellow{border-left-color:#E5A00D;}.strip.sev-green{border-left-color:#2E9E4F;}.strip.sev-palliative{border-left-color:#17707F;}
.strip-head{display:flex;align-items:center;gap:var(--space-4);flex-wrap:wrap;}
.strip-head .t{font-weight:800;font-size:17px;display:flex;flex-wrap:wrap;align-items:center;gap:4px 10px;}
.strip-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1px;background:var(--color-neutral-200);border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);overflow:hidden;}
.sg{background:var(--color-primary-50);padding:10px 14px;min-width:0;}
.sg .l{font-size:12.5px;color:var(--color-neutral-500);font-weight:600;line-height:18px;}
.sg .v{font-weight:700;font-size:15px;overflow-wrap:anywhere;}
.sg .caption{margin-top:2px;}
.strip-reason{font-size:14px;color:var(--color-neutral-700);}
.er-page .wb-avatar{flex:none;}
.q-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:var(--space-6);padding:var(--space-5);}
.q-item{min-width:0;}
.q-item.full{grid-column:1/-1;}
.q-item.sep{border-top:1px solid var(--color-neutral-200);padding-top:var(--space-5);}
.q-title{display:flex;align-items:center;gap:10px;font-weight:700;font-size:16px;margin-bottom:var(--space-3);}
.q-grid .field{margin-bottom:0;}
.status-cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:var(--space-3);}
.er-page .radio-card{position:relative;border:1.5px solid var(--color-neutral-300);background:#fff;border-radius:var(--radius-md);padding:var(--space-4);cursor:pointer;display:block;}
.er-page .radio-card:hover{background:var(--color-neutral-100);border-color:var(--color-primary-500);}
.er-page .radio-card:has(input:checked){border-color:var(--color-primary-700);background:var(--color-primary-100);box-shadow:0 0 0 1px var(--color-primary-700);}
.er-page .radio-card:has(input:checked) .rc-title{color:var(--color-primary-700);}
.er-page .radio-card.danger:has(input:checked){border-color:var(--color-risk);background:var(--color-risk-tint);box-shadow:0 0 0 1px var(--color-risk);}
.er-page .radio-card.danger:has(input:checked) .rc-title{color:var(--color-risk);}
.er-page .radio-card:has(input:focus-visible){outline:2px solid var(--color-primary-700);outline-offset:2px;}
.status-cards .radio-card{min-height:84px;}
.sub-panel{margin-top:var(--space-4);padding:var(--space-4);background:var(--color-primary-50);border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);}
.calls{display:grid;grid-template-columns:1fr 1fr;gap:var(--space-3);padding:0 var(--space-5) var(--space-5);}
.callbox{border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);padding:var(--space-3) var(--space-4);background:#fff;}
.callbox.fut{border-style:dashed;border-color:var(--color-neutral-500);background:var(--color-neutral-100);}
.callbox .row{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;align-items:center;}
.callbox .by{font-size:13px;color:var(--color-neutral-700);margin-top:2px;}
.sched{background:var(--color-primary-50);border:1px solid var(--color-primary-300);border-radius:var(--radius-lg);padding:var(--space-5);}
.sched .h3{margin-bottom:var(--space-3);}
.action-bar{position:sticky;bottom:0;z-index:5;display:flex;gap:var(--space-3);flex-wrap:wrap;align-items:center;padding:12px var(--space-5);background:#fff;border-top:1px solid var(--color-neutral-200);box-shadow:0 -3px 10px rgba(18,38,44,.05);border-radius:0 0 var(--radius-lg) var(--radius-lg);}
.action-bar .btn-lg{min-height:48px;}
fieldset.er-fs{border:0;margin:0;padding:0;min-width:0;}
.er-page .grid-2,.er-page .grid-3{align-items:start;}
.er-page .grid-2 .field,.er-page .grid-3 .field{margin-bottom:0;}
@media (max-width:1100px){.status-cards{grid-template-columns:repeat(2,minmax(0,1fr));}.er-page .kpi-grid{grid-template-columns:repeat(2,1fr);}}
@media (max-width:860px){.q-grid{grid-template-columns:minmax(0,1fr);}.calls{grid-template-columns:1fr;}.strip-grid{grid-template-columns:repeat(2,minmax(0,1fr));}.er-page .info-row{flex-direction:column;gap:2px;}.er-page .grid-2,.er-page .grid-3{grid-template-columns:1fr;}}
@media (max-width:520px){.er-page .kpi-grid,.status-cards{grid-template-columns:1fr;}.strip-grid{grid-template-columns:1fr;}}

/* ---- ไทม์ไลน์ ---- */
.er-page .timeline{position:relative;margin:var(--space-5) var(--space-5) var(--space-5) var(--space-6);padding-left:var(--space-6);border-left:2px solid var(--color-neutral-300);}
.er-page .timeline-dot{left:-33px;width:16px;height:16px;border-width:3px;}
.er-page .timeline-dot.ok{border-color:var(--color-success);}
.er-page .timeline-dot.future{border:2px dashed var(--color-neutral-500);background:var(--color-primary-50);}
.er-page .timeline-date{font-size:12.5px;}
.er-page .timeline-title{font-size:15px;font-weight:700;display:flex;gap:8px;flex-wrap:wrap;align-items:center;}
.er-page .timeline-title.future{color:var(--color-neutral-500);font-weight:600;}
.er-page .info-list{display:flex;flex-direction:column;margin-top:var(--space-2);background:var(--color-primary-50);border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);padding:2px var(--space-4);}
.er-page .info-row{display:flex;gap:var(--space-4);padding:var(--space-2) 0;}
.er-page .info-row .info-label{width:170px;flex-shrink:0;font-size:13px;font-weight:600;color:var(--color-neutral-700);}
.er-page .info-row .info-value{flex:1;font-size:14.5px;overflow-wrap:anywhere;}

/* ---- สรุปการส่งต่อ ---- */
.sum-ctl{display:flex;align-items:center;gap:var(--space-3);flex-wrap:wrap;}
.sum-ctl .pill{min-height:38px;padding:0 14px;font-size:14px;}
.sum-body{display:flex;flex-direction:column;gap:var(--space-5);}
.sum-tiles{display:grid;grid-template-columns:1.1fr repeat(4,minmax(0,1fr));gap:var(--space-3);}
.sum-tile{--tc:var(--color-neutral-500);border:1px solid var(--color-neutral-200);border-top:4px solid var(--tc);border-radius:14px;padding:12px 16px;background:#fff;display:flex;flex-direction:column;gap:2px;min-width:0;}
.sum-tile.total{background:var(--color-primary-50);--tc:var(--color-primary-900);}
.sum-lbl{font-size:13.5px;font-weight:700;color:var(--color-neutral-700);}
.sum-num{font-size:30px;line-height:38px;font-weight:800;font-variant-numeric:tabular-nums;}
.sum-num small{font-size:14px;font-weight:600;color:var(--color-neutral-700);}
.sum-bar{height:8px;border-radius:999px;background:var(--color-neutral-100);overflow:hidden;margin-top:4px;}
.sum-bar>i{display:block;height:100%;background:var(--tc);border-radius:999px;}
.sum-h{font-weight:700;font-size:15px;margin-bottom:var(--space-2);}
.legend{display:flex;flex-wrap:wrap;gap:4px 16px;font-size:13px;color:var(--color-neutral-700);margin-bottom:var(--space-2);}
.legend span{display:inline-flex;align-items:center;gap:6px;}
.lg-dot{width:12px;height:12px;border-radius:3px;display:inline-block;}
.hbar-row{display:grid;grid-template-columns:minmax(150px,240px) minmax(0,1fr) 44px;gap:12px;align-items:center;padding:5px 0;}
.hbar-name{font-size:14px;font-weight:600;overflow-wrap:anywhere;}
.hbar-track{display:flex;height:22px;border-radius:6px;overflow:hidden;background:var(--color-neutral-100);}
.hbar-seg{height:100%;border-right:2px solid #fff;}
.hbar-seg:last-child{border-right:0;}
.hbar-val{font-weight:800;text-align:right;font-variant-numeric:tabular-nums;}
.sum-det summary{cursor:pointer;font-weight:700;font-size:15px;padding:6px 0;}
.tbl-wrap{overflow-x:auto;margin-top:var(--space-2);border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);}
.xt{width:100%;border-collapse:collapse;font-size:14px;min-width:560px;}
.xt th,.xt td{padding:9px 12px;border-bottom:1px solid var(--color-neutral-100);text-align:left;}
.xt thead th{background:var(--color-primary-50);font-weight:700;color:var(--color-neutral-700);font-size:13px;text-transform:none;letter-spacing:0;}
.xt .num{text-align:right;font-variant-numeric:tabular-nums;}
.xt tfoot td{font-weight:800;background:var(--color-neutral-100);border-bottom:0;}
.xt tbody tr:last-child td{border-bottom:0;}
@media (max-width:1100px){.sum-tiles{grid-template-columns:repeat(3,minmax(0,1fr));}.sum-tile.total{grid-column:1/-1;}}
@media (max-width:700px){.hbar-row{grid-template-columns:minmax(0,1fr) 40px;gap:4px 10px;}.hbar-name{grid-column:1/-1;}.sum-tiles{grid-template-columns:repeat(2,minmax(0,1fr));}}
@media (max-width:520px){.sum-tiles{grid-template-columns:minmax(0,1fr);}}

/* ---- modal ยืนยันส่งต่อเยี่ยมบ้าน ---- */
.er-page .modal{position:fixed;inset:0;z-index:60;display:flex;align-items:center;justify-content:center;padding:var(--space-4);}
.er-page .modal-back{position:absolute;inset:0;background:rgba(18,38,44,.55);}
.er-page .modal-box{position:relative;width:100%;max-width:560px;max-height:92vh;overflow:auto;background:#fff;border:1px solid var(--color-neutral-200);border-radius:var(--radius-lg);padding:var(--space-6);box-shadow:var(--shadow-md);}
.er-page .modal-box .h2{margin-bottom:var(--space-3);}
@media (max-width:700px){.er-page .modal-box{padding:var(--space-4);}}

/* ---- ใบสรุปสำหรับพิมพ์ (A4 แนวตั้ง ขาว-ดำ) ---- */
.pm-wrap{max-width:940px;margin:0 auto;padding:var(--space-4);}
.pm-bar{display:flex;align-items:center;justify-content:space-between;gap:var(--space-3);flex-wrap:wrap;padding:14px var(--space-5);background:#fff;border:1px solid var(--color-neutral-200);border-radius:var(--radius-lg) var(--radius-lg) 0 0;}
.pm-bar .h2{margin:0;font-size:18px;}
.pm-bar .btn-row{margin:0;}
.pm-scroll{background:var(--color-neutral-200);padding:var(--space-4);border-radius:0 0 var(--radius-lg) var(--radius-lg);}
.sheet{font-family:'Sarabun','Noto Sans Thai','Leelawadee UI','Segoe UI',sans-serif;color:#000;background:#fff;font-size:10pt;line-height:1.45;width:100%;max-width:210mm;margin:0 auto;padding:13mm 14mm;box-shadow:0 2px 14px rgba(0,0,0,.25);}
.sheet *{color:#000;}
.sheet h2.sh-title{margin:0;text-align:center;font-size:15pt;line-height:1.3;font-weight:800;}
.sh-sub{text-align:center;font-size:9.5pt;margin-bottom:6px;}
.sh-line{display:flex;flex-wrap:wrap;gap:2px 12px;align-items:baseline;margin:3px 0;}
.sh-line .it{display:flex;align-items:baseline;gap:4px;flex:1 1 auto;min-width:0;}
.sh-line .it.g1{flex:1 1 16%;}.sh-line .it.g2{flex:2 1 36%;}.sh-line .it.g3{flex:3 1 48%;}.sh-line .it.full{flex:1 1 100%;}
.sh-l{font-weight:700;white-space:nowrap;}
.fv{flex:1;min-width:16mm;border-bottom:1px dotted #000;padding:0 3px;min-height:1.45em;overflow-wrap:anywhere;}
.cbi{display:inline-flex;align-items:baseline;gap:4px;white-space:nowrap;margin-right:6px;}
.cb{display:inline-block;width:3.2mm;height:3.2mm;border:1px solid #000;position:relative;top:.4mm;flex:none;}
.cb.on::after{content:"\2713";position:absolute;left:0;top:-1.6mm;font-size:11pt;font-weight:800;line-height:1;}
.sh-sec{font-weight:800;margin:7px 0 3px;padding-bottom:1px;border-bottom:1.5px solid #000;}
.sh-tab{width:100%;border-collapse:collapse;font-size:9.5pt;table-layout:fixed;}
.sh-tab th,.sh-tab td{border:1px solid #000;padding:3px 6px;vertical-align:top;text-align:left;background:#fff;}
.sh-tab thead th{font-weight:800;text-align:center;font-size:9.5pt;text-transform:none;letter-spacing:0;color:#000;}
.sh-tab thead th small{display:block;font-weight:500;font-size:8.5pt;}
.sh-tab th,.sh-tab td{font-size:9.5pt;}
.sh-tab tbody tr:last-child td{border-bottom:1px solid #000;}
.sh-tab tbody th{width:27%;font-weight:700;}
.sh-tab tr{page-break-inside:avoid;break-inside:avoid;}
.sh-tab tbody tr:hover{background:transparent;}
.sh-tab .fill{min-height:5.5mm;border-bottom:1px dotted #000;overflow-wrap:anywhere;}
.wl{height:6mm;border-bottom:1px dotted #000;}
.sh-sign{display:flex;gap:10mm;margin-top:8mm;page-break-inside:avoid;break-inside:avoid;}
.sh-sign>div{flex:1;text-align:center;}
.sh-sign .sl{border-bottom:1px dotted #000;height:9mm;margin:0 6mm 2px;}
.sh-foot{margin-top:8mm;padding-top:3px;border-top:1px solid #000;font-size:8.5pt;display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;}
@media (max-width:700px){.sheet{padding:8mm 6mm;font-size:9.5pt;}.sh-sign{flex-direction:column;gap:6mm;}}
@media print{
  @page{size:A4 portrait;margin:13mm;}
  html,body{background:#fff!important;}
  .no-print,.pm-bar{display:none!important;}
  .pm-wrap{max-width:none;padding:0;}
  .pm-scroll{background:#fff!important;padding:0!important;border-radius:0!important;}
  .sheet{box-shadow:none!important;padding:0!important;max-width:none!important;width:auto!important;font-size:10pt;}
}
@media (prefers-reduced-motion:reduce){.er-page *{transition-duration:.01ms!important;animation-duration:.01ms!important;}}
</style>
