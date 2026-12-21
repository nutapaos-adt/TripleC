<?php

return [
    /*
    | ผู้ตรวจรายงาน (ท้ายรายงานประจำเดือน "ตรวจถูกต้อง") — เปลี่ยนได้ที่ไฟล์ .env โดยไม่ต้องแก้โปรแกรม
    | REPORT_APPROVER_RANK / REPORT_APPROVER_NAME / REPORT_APPROVER_POSITION (ตำแหน่ง เว้นว่าง = ไม่แสดงบรรทัดนี้)
    | REPORT_APPROVER_SHOW_DATE=false เพื่อซ่อนบรรทัด "วันที่ : ......"
    */
    'approver' => [
        'rank' => env('REPORT_APPROVER_RANK', 'ร.อ.หญิง'),
        'name' => env('REPORT_APPROVER_NAME', 'กัลยาณี  หนูตะเภา'),
        'position' => env('REPORT_APPROVER_POSITION', 'พยาบาล ผสวป.'),
        'show_date' => env('REPORT_APPROVER_SHOW_DATE', true),
    ],
];
