# Prompt เริ่ม session ถัดไป (คัดลอกทั้งกล่องด้านล่างไปวางเป็นข้อความแรก)

อัปเดตล่าสุด: 17 ธ.ค. 2569 · สาขา `claude/project-progress-check-0fdc2b` · commit ล่าสุด `4fb312d`

```text
อ่านให้ครบก่อน ยังไม่ต้องลงมือทำอะไร: CLAUDE.md, MEMORY.md และไฟล์ memory ที่ลิงก์อยู่ (โดยเฉพาะ project_refer_to_facility, feedback_drive_account, project_pitch_deliverables, feedback_sql_in_chat), pitch/ส่งอาจารย์.md, และ git log 10 commit ล่าสุดของสาขา claude/project-progress-check-0fdc2b
จากนั้นตอบสั้นๆ เป็นภาษาไทย 3 ข้อ แล้วรอคำสั่งฉัน:
1) สรุปสถานะโปรเจกต์ตอนนี้ (ฟีเจอร์ล่าสุดคือ "ส่งต่อสถานพยาบาล" + เบอร์โทร, commit 6e812fa และ 4fb312d)
2) รายการที่ยังค้างหรือยืนยันไม่ได้ (เช่น ฉันอัปโฟลเดอร์ deploy/upload-20261214b-refer-facility ขึ้นระบบจริงแล้วหรือยัง, ไฟล์ pptx ยังไม่ได้ทดสอบเล่นวิดีโอใน PowerPoint, ไฟล์ใน Drive ยังไม่ได้แชร์, เส้นตายส่งงาน 16 ธ.ค. ผ่านไปแล้ว)
3) กฎที่คุณจะยึดถือ: คุยภาษาไทย / AI เป็นแค่ร่าง พยาบาลยืนยันเสมอ / ข้อมูลผู้ป่วยห้ามออกนอกเครือข่ายรพ. ทดสอบ AI ด้วยข้อมูลสมมติและเรียกให้น้อย / SQL ให้ในแชต ไม่ใส่ในโฟลเดอร์ / ไม่ commit หรือ push ถ้าฉันยังไม่สั่ง / ก่อนอัปขึ้น Drive ต้องเช็กว่าเป็นบัญชีของฉัน (nutapaos@gmail.com)
ห้ามแก้ไฟล์ ห้ามรันเทสต์ ห้ามเรียก AI ห้าม push จนกว่าฉันจะสั่ง
```

## รายการค้างที่ผู้ใช้ต้องทำเอง (เช็กลิสต์)

- [ ] อัปโฟลเดอร์ `deploy/upload-20261214b-refer-facility/2_ไปที่_triplec` ไปที่ `/triplec/` ด้วย WinSCP (Overwrite) แล้วลบไฟล์ `.php` ใน `/triplec/storage/framework/views/`
- [ ] ทดสอบหน้า "วิเคราะห์ผลการเยี่ยม" บนระบบจริง: เห็นรายชื่อสถานพยาบาล ช่องค้นหา ช่องเบอร์โทร (อย่ากดยืนยัน "ส่งต่อ" กับเคสจริง)
- [ ] เปิด `pitch/Kanlayanee-TripleC-with-video.pptx` ด้วย PowerPoint แล้วลองเล่นวิดีโอหน้า 5
- [ ] ตั้งแชร์ไฟล์ใน Google Drive ของ `nutapaos@gmail.com` เป็น "ทุกคนที่มีลิงก์" ก่อนส่งอาจารย์ (ถ้ายังต้องส่ง)

## ข้อมูลอ้างอิงด่วน

- ระบบจริง: https://triplec.chiraprawat.com (ขึ้นระบบด้วย FTP/WinSCP + phpMyAdmin เท่านั้น ไม่มี SSH/artisan)
- ทดสอบในเครื่อง: `php artisan test` (ควรผ่าน 351 ข้อ), `php artisan serve` (single-thread — หน้าที่เรียก AI จะบล็อกคำขออื่นจนกว่าจะตอบ)
- ล็อกอินทดสอบในเครื่อง: บัญชีและรหัสผ่านอยู่ใน `database/seeders/DemoUserSeeder.php` (ข้อมูลสมมติ)
- ไฟล์ส่งงานพิตช์: `pitch/Kanlayanee-TripleC.pdf`, `pitch/clip/Kanlayanee-TripleC.mp4`, `pitch/Kanlayanee-TripleC-with-video.pptx`
