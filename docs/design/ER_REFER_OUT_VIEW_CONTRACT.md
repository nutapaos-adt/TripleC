# สัญญาข้อมูลของ view — โมดูล "ติดตามผู้ป่วย Refer out" (ห้องฉุกเฉิน)

Backend พร้อมแล้ว (`ErReferController`, `ErReferService`, models `ErRefer`/`ErReferCall`) ตอนนี้ `resources/views/er-refers/*.blade.php`
เป็น **stub บรรทัดเดียว** — frontend แทนที่ตามสัญญานี้ ดูหน้าตา/ข้อความจาก `prototypes/v8-er-refer-out/er-refer-out.html`
ไม่ใช้ AI ใดๆ ในโมดูลนี้ · ทุกหน้าอยู่ใต้ middleware `EnsureCanUseErRefer` (admin หรือ ward_staff ของ ward "ห้องฉุกเฉิน"; อื่นๆ 403)

## Routes (ทั้งหมด prefix `/er-refers`, ชื่อ `er-refers.*`)

| Route name | Method + path | view / ผลลัพธ์ |
|---|---|---|
| `er-refers.index` | GET `/er-refers` | view `er-refers.index` (query: `status`, `q`, `period`) |
| `er-refers.create` | GET `/er-refers/create` | view `er-refers.create` |
| `er-refers.store` | POST `/er-refers` | redirect → `er-refers.show` (flash `status`, `first_due_exceeds_standard`) |
| `er-refers.show` | GET `/er-refers/{id}` | view `er-refers.show` (ไทม์ไลน์) |
| `er-refers.call.create` | GET `/er-refers/{id}/call` | view `er-refers.call` |
| `er-refers.call.store` | POST `/er-refers/{id}/call` | redirect → `er-refers.call.create` (ถ้าส่งต่อเยี่ยมบ้านได้/รอครั้งที่ 2) ไม่งั้น `er-refers.index` |
| `er-refers.second-due` | POST `/er-refers/{id}/second-due` | บันทึกวันนัดครั้งที่ 2 (กำลังพล) → redirect `er-refers.call.create` |
| `er-refers.print` | GET `/er-refers/{id}/print` | view `er-refers.print` (มีข้อมูลเคส) |
| `er-refers.print-blank` | GET `/er-refers/print-blank` | view `er-refers.print` (`blank = true`, `erRefer = null`) |
| `er-refers.forward` | POST `/er-refers/{id}/forward` | ส่งต่อเยี่ยมบ้าน → redirect `er-refers.show` (flash `status`, `forwarded_referral_id`) |
| `er-refers.zone-lookup` | GET `/er-refers/zone-lookup?sub_district=&district=&province=&address=` | JSON `{zone: in_area|out_area|null, reason, label}` |

ทุก POST ใช้ `@csrf` · ข้อผิดพลาด validation/กติกาธุรกิจกลับมาเป็น `$errors` (ฟิลด์ `forward`, `sequence`, `kind`, `next_due_at`, `second_due_at`, `doctors` ฯลฯ)
ข้อความสำเร็จอยู่ใน `session('status')` · ไม่มี PHI ใน URL (ใช้ id ตัวเลข)

## ไฟล์ blade ที่ต้องสร้าง

`resources/views/er-refers/{index,create,show,call,print}.blade.php` (แทน stub) — ใช้ layout/คอมโพเนนต์เดิมของแอป
(sidebar เพิ่มเมนู "ติดตาม Refer out" ให้แล้วใน `components/sidebar.blade.php`)

## 1) `er-refers.index`

ตัวแปร: `supported` (bool) — **ถ้า `false`** มีแค่ตัวแปรนี้ → แสดงข้อความ "ยังไม่ได้ติดตั้งฐานข้อมูลของโมดูลนี้ (ติดต่อผู้ดูแลระบบให้รัน SQL)" แล้วจบ

ถ้า `supported = true`:

| ตัวแปร | ชนิด | ความหมาย |
|---|---|---|
| `cases` | Collection<ErRefer> | เรียงตามความสำคัญสถานะ แล้วตามกำหนดครั้งถัดไป; โหลด `calls` มาแล้ว (กรองตาม `status` แล้ว) |
| `counts` | array | `['all'=>n, 'overdue'=>n, 'due_today'=>n, 'awaiting_first'=>n, 'retry'=>n, 'awaiting_second'=>n, 'admit_waiting'=>n, 'completed'=>n]` |
| `statusFilter` | string | `all` หรือ key สถานะ (query `?status=`) |
| `search` | string | คำค้น (ชื่อ/HN/รพ.ปลายทาง/Dx) query `?q=` — ค้นแล้วค้นทั้งหมด; ไม่ค้นแสดงที่ยังติดตามอยู่ + ปิดแล้วใน 90 วัน |
| `displayStatuses` | array | `ErRefer::DISPLAY_STATUSES` (`label`, `short`, `chip`, `sev`, `order`) |
| `overdueCases` | Collection<ErRefer> | เคสเกินกำหนดครั้งที่ 1 (เก่าสุดก่อน) สำหรับ banner/กระดิ่ง |
| `worstOverdueHours` | float | ชั่วโมงที่เกินกำหนดนานที่สุด (0 ถ้าไม่มี) |
| `awaitingSecondUnscheduled` | int | กำลังพลรอครั้งที่ 2 ที่ยังไม่ได้นัด |
| `readyToForwardCount` | int | เคสที่กดส่งต่อเยี่ยมบ้านได้ตอนนี้ |
| `summaryPeriod` | string | `month` / `quarter` / `fy` (query `?period=`) |
| `periodOptions` | array | `['month'=>'เดือนนี้','quarter'=>'ไตรมาสนี้','fy'=>'ปีงบประมาณ 2570']` |
| `summary` | array | ดูข้างล่าง |
| `typeLabels` | array | `ErRefer::TYPE_LABELS` (key → ป้ายสั้น) |

`summary`: `period`, `label` (เช่น "ไตรมาส 1 ปีงบประมาณ 2570 — ตุลาคม–ธันวาคม 2569"), `from`/`to` (Carbon), `fiscal_year` (พ.ศ.), `quarter`,
`total`, `hospital_count`, `by_type[type] = {label,count,percent}` (ครบ 4 ประเภทแม้เป็น 0),
`by_hospital[] = {hospital,total,by_type[type]=count}` (มากไปน้อย), `matrix[hospital][type]=count` (ตารางไขว้)

ปุ่ม/ลิงก์: "บันทึก Refer ใหม่" → `er-refers.create` · "พิมพ์ใบเปล่า" → `er-refers.print-blank` · แต่ละแถว: ไทม์ไลน์ `er-refers.show`, บันทึกผล `er-refers.call.create`,
พิมพ์ `er-refers.print`, ส่งต่อเยี่ยมบ้านเมื่อ `$case->canForwardToHomeVisit()` (modal ยืนยัน → POST `er-refers.forward`)

## 2) `er-refers.create` (POST → `er-refers.store`)

ตัวแปร: `options` และ `defaults`

- `options`: `patientStatuses` (value→ป้าย ครบ 5 สถานะ รวมทหารบำนาญ/ครอบครัวทหารบำนาญ), `militaryRelatedStatuses` (สถานะที่ต้องระบุหน่วย = ทุกอย่างที่ไม่ใช่ `civilian`),
  `militaryUnits`, `coverageTypes`, `allergies` (`none|allergic|unknown`), `referTypes` (`stroke_fast_track|stemi|trauma|other` ป้ายเต็ม), `shifts` (`morning|afternoon|night`),
  `priorCare` (`regular|missed_meds|loss_fu`), `relations`, `doctorRoles` (`staff|intern`), `maxDoctors` (8)
- `defaults`: `referred_at` (`Y-m-d\TH:i`), `er_visit_time` (`H:i`), `first_due_hours` (48), `doctors` (แถวเริ่มต้น Staff 1 + Intern 1 แถวว่าง)

**ชื่อฟิลด์ฟอร์ม** (ลำดับตามกระดาษ ER / prototype):

| กลุ่ม | field name | หมายเหตุ |
|---|---|---|
| Visit ER | `er_shift` (ไม่ส่งก็ได้ — ระบบคำนวณจาก `er_visit_time`), `er_visit_time` (`HH:MM`), `destination_hospital`, `referred_at` (datetime-local), `refer_type` | ช่องเวลา Visit ER ใช้ input แบบเดียวกับช่องอื่น |
| ผู้ป่วย | `hn`, `patient_name`, `age`, `id_card` (13 หลัก ใส่ขีดได้), `patient_status`, `military_unit` (+`military_unit_other` เมื่อเลือก `other`; แสดงเมื่อ status ≠ `civilian`), `coverage_type` | สถานะ + สิทธิการรักษา อยู่กลุ่มข้อมูลผู้ป่วย |
| แพ้ยา | `drug_allergy` (`none|allergic|unknown`), `drug_allergy_detail` (บังคับเมื่อ `allergic`) | |
| ที่อยู่/เขต | `address_line`, `sub_district` (บังคับ), `district`, `province`, `zone` (`in_area|out_area` บังคับ), `zone_override` (checkbox 1) | เรียก `er-refers.zone-lookup` ตอนพิมพ์ตำบล แล้วใส่ `zone` ให้ (hidden/radio); ตรวจไม่ได้ → ให้เลือกเอง (ไม่มีค่าเริ่มต้น). ฝั่ง server ใช้ค่าที่ตรวจเจอก่อนเสมอ เว้นแต่ `zone_override` |
| ญาติ/ผู้ติดต่อ | `relative_name`, `relative_relation`, `contact_phone` (บังคับ) | |
| แพทย์เวร Consult | `doctors[i][role]` (`staff|intern`), `doctors[i][name]` | Intern ≤ 1, Staff ≥ 1 ที่มีชื่อ (แถวไม่มีชื่อถูกตัดทิ้ง; error อยู่ที่คีย์ `doctors`) |
| อาการ/การรักษา | `chief_complaint` (CC), `diagnosis` (Dx), `underlying_disease` (U/D), `prior_care_status` (`regular|missed_meds|loss_fu` ไม่บังคับ), `prior_care_hospital`, `refer_reason` | |
| กำหนดติดตามครั้งที่ 1 | `first_due_at` (datetime-local; ว่าง = `referred_at` + 48 ชม.) | JS เตือนเมื่อเกิน 48 ชม. (ฝั่ง server ไม่ห้าม; หลังบันทึก flash `first_due_exceeds_standard`) |

ไม่มีส่วน "แหล่งที่มา" ในฟอร์ม ER

## 3) `er-refers.show` (ไทม์ไลน์)

ตัวแปร: `erRefer` (ErRefer, โหลด `calls`, `creator`, `homeVisitReferral`, `homeVisitReferrer`), `timeline` (array เหตุการณ์ตามเวลา),
`displayStatus` (key), `nextDueAt` (Carbon|null), `nextSequence` (1|2|null), `homeVisitState` (`dead|none|out|fwd|ready|wait`)

`timeline[]` = `['type' => refer|call_ok|call_fail|closed|forwarded, 'at' => Carbon, 'title' => string, 'call' => ErReferCall|null]`
(รายการ "ยังไม่ดำเนินการ" ข้างหน้า view สร้างเองจาก `displayStatus`/`nextDueAt`/`nextSequence`; กำลังพลแสดง "ติดตามครั้งที่ 2" ด้วย)

## 4) `er-refers.call` (บันทึกผลติดตาม; POST → `er-refers.call.store`)

เคสที่ปิดแล้วก็เปิดหน้านี้ได้ — view ซ่อนฟอร์ม แสดงสถานะ + ปุ่มส่งต่อเยี่ยมบ้าน (`homeVisitState`)

ตัวแปร: `erRefer`, `displayStatus`, `nextSequence` (1|2|null), `nextDueAt`, `homeVisitState`, `callerOptions` (รายชื่อผู้ติดตามที่เลือกได้), `defaultCaller`,
`defaults` (`called_at`, `retry_in_hours`=4, `admit_recall_in_hours`=24), `retryReasons`, `outcomeLabels`, `safetyLabels`, `problemLabels`

field name ฟอร์ม:
- ทุกกรณี: `kind` (`followup` | `retry`), `called_at`, `caller_name` (ผู้ติดตาม/ผู้โทร — ระบบเก็บ user ที่ล็อกอินเป็นผู้บันทึกด้วย), `informant_name`, `informant_position`, `destination_phone`
- `kind=followup` (ปุ่ม "บันทึกผลการติดตาม"): `post_diagnosis`, `transfer_safety` (`safe|incident`) + `transfer_safety_note` (บังคับเมื่อ `incident`), `treatment_received`,
  `patient_outcome` (**บังคับ**; `admit|discharged|died|unknown`), `ward_name` (เมื่อ admit), `problem_status` (`none|has_problem`) + `problem_note` (บังคับเมื่อ `has_problem`), `note`,
  `next_due_at` (**บังคับเมื่อ `admit` หรือ `unknown`** = กำหนดติดตามซ้ำ), `second_due_at` (ไม่บังคับ; กำลังพลครั้งที่ 1 จำหน่าย → นัดครั้งที่ 2 ที่พยาบาลเลือกเอง), `sequence` (ไม่ต้องส่ง — ส่งมาต้องตรง `nextSequence`)
- `kind=retry` (ปุ่ม "ติดต่อ รพ.ปลายทางไม่ได้ — นัดติดต่อซ้ำ"): `next_due_at` (**บังคับ**), `retry_reason` (เลือกจาก `retryReasons`), `note`
- ฟอร์มนัดครั้งที่ 2 แยก (เมื่อ `displayStatus = awaiting_second`): POST `er-refers.second-due` ฟิลด์ `second_due_at`

ผลของการบันทึก (service ตัดสินให้): ปิดเคสอัตโนมัติเมื่อ จำหน่าย/เสียชีวิต (กำลังพล: จำหน่ายต้องครบครั้งที่ 2) — view แค่แสดงคำอธิบายแต่ละตัวเลือกตาม prototype

## 5) `er-refers.print` (A4 ขาว-ดำ ใช้ทั้งใบมีข้อมูลและใบเปล่า)

ตัวแปร: `erRefer` (ErRefer|null — `null` เมื่อเป็นใบเปล่า), `blank` (bool), `printedAt` (Carbon), `printedBy` (ชื่อผู้พิมพ์),
`followup1` / `followup2` (ErReferCall|null — ผลติดตามล่าสุดของลำดับ 1/2 เติมคอลัมน์ในตาราง), `showSecondColumn` (bool — คอลัมน์ครั้งที่ 2 เฉพาะกำลังพล; ใบเปล่า = true)

ลำดับฟิลด์ตามกระดาษ ER (prototype `sheetHtml`): Visit ER (เวร/เวลา) + Refer รพ. · วัน-เวลา Refer + ประเภท · ชื่อ/อายุ/HN · สิทธิ/เลขบัตร · สถานะผู้ป่วย (checkbox 5 ค่า)
· หน่วยต้นสังกัด · ที่อยู่ + ในเขต/นอกเขต · เบอร์/ชื่อญาติ/ความสัมพันธ์ · แพ้ยา · CC · Dx/U/D · สถานะการรักษาเดิม · แพทย์เวร Staff/Intern · เหตุผล · ตารางผลติดตาม · ลายเซ็น

## Model methods ที่ view เรียกใช้ได้

`ErRefer`: `displayStatus()` (key), `displayStatusInfo()` (`label|short|chip|sev|order`), `displayStatusLabel()`, `displayStatusChipClass()`, `nextDueAt()`, `isNextDueOverdue()`, `overdueHours()`,
`standardFirstDueAt()`, `firstDueExceedsStandard()`, `nextSequence()`, `isMilitary()`, `isInArea()`, `isClosed()`, `canForwardToHomeVisit()`, `homeVisitState()`, `homeVisitNote()`
(ข้อความ เช่น "นอกเขต — ไม่ส่งต่อเยี่ยมบ้าน"), `followupCalls()`, `retryCalls()`, `latestFollowup()`, `latestOutcome()`, `patientStatusLabel()`, `referTypeLabel()`, `shiftLabel()`,
`priorCareLabel()`, `drugAllergyText()`, `hasDrugAllergy()`, `doctorsLine()` / `doctorNames('staff'|'intern')`, `areaText()`, `fullAddressText()`, `timelineEvents()`; ความสัมพันธ์ `calls`, `creator`, `homeVisitReferral`, `homeVisitReferrer`
· ค่าคงที่ป้าย: `TYPE_LABELS`, `TYPE_LABELS_LONG`, `SHIFT_LABELS`, `ALLERGY_LABELS`, `PRIOR_CARE_LABELS`, `OUTCOME_LABELS`, `CLOSE_REASON_LABELS`, `DISPLAY_STATUSES`

`ErReferCall`: `outcomeLabel()`, `safetyText()`, `problemText()`, `isFollowup()`, ฟิลด์ `kind`, `sequence`, `called_at`, `caller_name`, `informant_*`, `destination_phone`, `ward_name`, `next_due_at`, `note`; ค่าคงที่ `RETRY_REASONS`

สถานะ (`displayStatus`) เรียงตามความสำคัญ: `overdue` เกินกำหนดครั้งที่ 1 · `due_today` ครบกำหนดวันนี้ · `awaiting_first` · `retry` รอติดต่อซ้ำ ·
`awaiting_second` รอครั้งที่ 2 (กำลังพล — ไม่คำนวณเกินกำหนด) · `admit_waiting` · `completed`

## เรื่องอื่นที่ frontend ต้องทำ/รู้

1. **ฟอร์มใบส่งต่อเดิม** (`referrals/_form-fields.blade.php`): วนตัวเลือก `patient_status` จาก `\App\Models\Referral::patientStatusChoices()` แทน `PATIENT_STATUS_LABELS`
   (ค่าใหม่ `military_pensioner`/`military_pensioner_family` จะถูกซ่อนเองถ้า production ยังไม่รัน SQL ขยายคอลัมน์) · `_form-scripts.blade.php` ซ่อนหน่วยต้นสังกัดเมื่อ `civilian` อยู่แล้ว — ใช้ได้กับค่าใหม่โดยไม่ต้องแก้
2. เคสที่ส่งต่อเยี่ยมบ้านมี `case_type_id`, `severity_group`, `visit_consent` เป็น null (ER ไม่เก็บ) — หน้า `referrals.show`/`care-plan.pending`/`care-plan` ใช้ `@if ($referral->caseType)` อยู่แล้ว ตรวจให้แน่ใจว่าหน้า care-plan รองรับ null
   (พยาบาลทีมเยี่ยมบ้านเลือกประเภท/กลุ่มความรุนแรงตอนยืนยันแผน)
3. title ของ badge ใน sidebar (`nav-badge`) เป็นข้อความ "งานที่รอพยาบาลตรวจสอบ/ยืนยัน" ใช้ร่วมทุกเมนู — ถ้าต้องการข้อความเฉพาะของเมนู Refer out ให้เพิ่มคีย์ `badgeTitle`
4. ในหน้า `referrals.show` ของเคสที่มาจาก ER (`source_detail = 'ห้องฉุกเฉิน'`) ควรแสดงสถานะผู้ป่วย "ทหารบำนาญ/ครอบครัวทหารบำนาญ" ผ่าน `patientStatusLabel()` (มีอยู่แล้ว)
