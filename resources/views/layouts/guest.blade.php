<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Chira Continuity Care') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=sarabun:400,500,600,700,800&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        {{-- หน้าก่อนเข้าสู่ระบบ (login/register/รีเซ็ตรหัสผ่าน): สไตล์แนว B (เขียวอมฟ้าเข้ม) เขียนไว้ในไฟล์นี้เพื่อไม่ต้อง build CSS ใหม่ --}}
        <style>
            .auth-page{
                --a-bg:#F1F6F7; --a-surface:#FFFFFF; --a-surface-2:#EBF2F4;
                --a-text:#12262C; --a-text-2:#3F5760; --a-text-3:#58707A;
                --a-border:#D9E4E8; --a-border-2:#B9CBD2;
                --a-primary:#17707F; --a-primary-hover:#115C69; --a-primary-press:#0D4A55; --a-ink:#115C69; --a-ring:rgba(23,112,127,.28);
                --a-risk:#B42318; --a-risk-tint:#FDECEA; --a-risk-bar:#D92D20;
                --a-ok:#1B7237; --a-ok-tint:#E2F5E8;
                --a-panel:linear-gradient(160deg,#2A8796 0%,#1B6575 55%,#154E5C 100%);
                --a-panel-text-2:#D2EBEF; --a-chip:rgba(255,255,255,.18);
                margin:0;background:var(--a-bg);color:var(--a-text);font-size:15px;line-height:24px;-webkit-font-smoothing:antialiased;
            }
            .auth-page *{box-sizing:border-box;}
            .auth-page :focus-visible{outline:3px solid var(--a-primary);outline-offset:2px;border-radius:6px;}

            .auth-shell{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,6fr);min-height:100vh;}
            .auth-brand{position:relative;overflow:hidden;background:var(--a-panel);color:#fff;padding:56px 56px 40px;display:flex;flex-direction:column;justify-content:space-between;gap:32px;}
            .auth-rings{position:absolute;right:-90px;bottom:-70px;width:420px;height:300px;pointer-events:none;}
            .auth-rings i{position:absolute;display:block;width:230px;height:230px;border-radius:50%;border:26px solid;opacity:.42;}
            .auth-rings i:nth-child(1){left:0;top:20px;border-color:#6DB0D6;}
            .auth-rings i:nth-child(2){left:95px;top:0;border-color:#5CCB97;}
            .auth-rings i:nth-child(3){left:190px;top:20px;border-color:#F0BC55;}
            .auth-brand-top{position:relative;display:flex;align-items:center;gap:8px;font-weight:800;font-size:15px;}
            .auth-brand-top span{font-weight:600;opacity:.85;}
            .auth-brand-main{position:relative;max-width:440px;display:flex;flex-direction:column;gap:28px;}
            .auth-brand-main h2{margin:0;font-size:34px;line-height:46px;font-weight:800;letter-spacing:-.01em;color:#fff;}
            .auth-brand-main .lead{margin:0;color:var(--a-panel-text-2);font-size:16.5px;line-height:28px;}
            .auth-points{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:14px;}
            .auth-points li{display:flex;align-items:center;gap:14px;font-weight:600;}
            .auth-points .ic{width:40px;height:40px;flex:none;border-radius:10px;background:var(--a-chip);display:flex;align-items:center;justify-content:center;}
            .auth-points .ic svg{width:21px;height:21px;}
            .auth-brand-foot{position:relative;font-size:13.5px;color:var(--a-panel-text-2);}

            .auth-side{display:flex;align-items:center;justify-content:center;padding:40px 32px;}
            .auth-wrap{width:100%;max-width:420px;display:flex;flex-direction:column;gap:28px;}
            .auth-logo{display:flex;justify-content:center;}
            .auth-logo img{width:148px;height:auto;display:block;}
            .auth-card{background:var(--a-surface);border:1px solid var(--a-border);border-radius:16px;box-shadow:0 2px 4px rgba(18,38,44,.06),0 14px 32px rgba(18,38,44,.11);padding:32px;display:flex;flex-direction:column;gap:20px;}
            .auth-card h1{margin:0;font-size:26px;line-height:34px;font-weight:800;letter-spacing:-.01em;color:var(--a-text);}
            .auth-card .auth-sub{margin:4px 0 0;color:var(--a-text-2);}
            .auth-note{text-align:center;font-size:13px;color:var(--a-text-3);margin:0;}

            /* องค์ประกอบมาตรฐานของ Breeze (ใช้ในหน้ารีเซ็ตรหัสผ่าน ฯลฯ) ให้หน้าตาตรงกับแนวใหม่ */
            .auth-card label.block{font-weight:700;font-size:14px;color:var(--a-text);}
            .auth-card input[type="text"],.auth-card input[type="email"],.auth-card input[type="password"],.auth-card select{
                width:100%;min-height:52px;padding:12px 14px;background:#fff;color:var(--a-text);border:1.5px solid var(--a-border-2);
                border-radius:10px;box-shadow:none;font-family:inherit;font-size:16px;line-height:24px;transition:border-color .15s,box-shadow .15s;
            }
            .auth-card input[type="text"]:hover,.auth-card input[type="email"]:hover,.auth-card input[type="password"]:hover,.auth-card select:hover{border-color:var(--a-text-3);}
            .auth-card input[type="text"]:focus,.auth-card input[type="email"]:focus,.auth-card input[type="password"]:focus,.auth-card select:focus{
                outline:none;border-color:var(--a-primary);box-shadow:0 0 0 4px var(--a-ring);
            }
            .auth-card input.is-invalid{border-color:var(--a-risk-bar);}
            .auth-card button[type="submit"]{
                display:inline-flex;align-items:center;justify-content:center;gap:10px;min-height:52px;padding:12px 24px;border:0;border-radius:10px;
                background:var(--a-primary);color:#fff;font-weight:800;font-size:16.5px;letter-spacing:0;text-transform:none;cursor:pointer;
                box-shadow:0 1px 2px rgba(0,0,0,.14),0 6px 16px rgba(23,112,127,.30);transition:background .15s,box-shadow .15s,transform .1s;
            }
            .auth-card button[type="submit"]:hover{background:var(--a-primary-hover);}
            .auth-card button[type="submit"]:active{background:var(--a-primary-press);transform:translateY(1px);}
            .auth-card a.underline{color:var(--a-ink);font-weight:700;text-decoration:none;}
            .auth-card a.underline:hover{text-decoration:underline;text-underline-offset:3px;}
            .auth-card .text-red-600{color:var(--a-risk);font-weight:600;}
            .auth-card .text-green-600{color:var(--a-ok);background:var(--a-ok-tint);border-radius:10px;padding:10px 14px;}

            /* ฟอร์มเข้าสู่ระบบ/ลงทะเบียน (โครงสร้างของเราเอง) */
            .auth-form{display:flex;flex-direction:column;gap:20px;}
            .auth-field{display:flex;flex-direction:column;gap:6px;}
            .auth-field > label{font-weight:700;font-size:14px;}
            .auth-control{position:relative;}
            .auth-control .lead-ic{position:absolute;left:14px;top:50%;transform:translateY(-50%);width:20px;height:20px;color:var(--a-text-3);pointer-events:none;}
            .auth-card .auth-control input{padding-left:46px;}
            .auth-card .auth-control input.has-toggle{padding-right:56px;}
            .auth-control:focus-within .lead-ic{color:var(--a-primary);}
            .auth-eye{position:absolute;right:6px;top:50%;transform:translateY(-50%);width:44px;height:44px;border:0;border-radius:10px;background:transparent;color:var(--a-text-3);cursor:pointer;display:flex;align-items:center;justify-content:center;}
            .auth-eye:hover{background:var(--a-surface-2);color:var(--a-text);}
            .auth-eye svg{width:20px;height:20px;}
            .auth-field-err{margin:0;padding:0;list-style:none;color:var(--a-risk);font-weight:600;font-size:14px;}
            .auth-alert{display:flex;gap:10px;align-items:flex-start;padding:12px 14px;border-radius:10px;background:var(--a-risk-tint);border:1px solid var(--a-risk-bar);border-left-width:5px;color:var(--a-risk);font-weight:600;font-size:14.5px;line-height:22px;}
            .auth-alert svg{width:20px;height:20px;flex:none;margin-top:1px;}
            .auth-ok{padding:10px 14px;border-radius:10px;background:var(--a-ok-tint);color:var(--a-ok);font-weight:600;}
            .auth-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;}
            .auth-check{display:inline-flex;align-items:center;gap:10px;min-height:44px;cursor:pointer;font-weight:500;}
            .auth-check input{appearance:none;-webkit-appearance:none;margin:0;width:22px;height:22px;flex:none;border:2px solid var(--a-border-2);border-radius:7px;background:#fff;cursor:pointer;transition:background-color .15s,border-color .15s;}
            .auth-check input:hover{border-color:var(--a-primary);}
            .auth-check input:checked{background:var(--a-primary) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Cpath d='M3.2 8.6l3.2 3.2 6.4-7' fill='none' stroke='white' stroke-width='2.3' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") center/15px no-repeat;border-color:var(--a-primary);}
            .auth-link{color:var(--a-ink);font-weight:700;text-decoration:none;min-height:44px;display:inline-flex;align-items:center;}
            .auth-link:hover{text-decoration:underline;text-underline-offset:3px;}
            .auth-card .auth-btn{width:100%;min-height:54px;}
            .auth-alt{text-align:center;color:var(--a-text-2);margin:0;}
            .auth-alt a{color:var(--a-ink);font-weight:800;text-decoration:none;}
            .auth-alt a:hover{text-decoration:underline;text-underline-offset:3px;}

            @media (max-width:900px){
                .auth-shell{grid-template-columns:minmax(0,1fr);min-height:0;}
                .auth-brand{padding:22px 20px 24px;gap:10px;}
                .auth-brand-main{gap:10px;}
                .auth-brand-main h2{font-size:22px;line-height:32px;}
                .auth-brand-main .lead{font-size:15px;line-height:24px;}
                .auth-points,.auth-brand-foot{display:none;}
                .auth-rings{width:300px;height:200px;right:-90px;bottom:-60px;}
                .auth-rings i{width:150px;height:150px;border-width:18px;}
                .auth-rings i:nth-child(2){left:60px;} .auth-rings i:nth-child(3){left:120px;}
                .auth-side{padding:24px 16px 36px;align-items:flex-start;}
            }
            @media (max-width:420px){ .auth-card{padding:24px 20px;} }
            @media (prefers-reduced-motion:reduce){ .auth-page *,.auth-page *::before,.auth-page *::after{transition-duration:.01ms !important;} }
        </style>
    </head>
    <body class="auth-page" style="font-family:'Sarabun','Noto Sans Thai','Leelawadee UI','Segoe UI',system-ui,sans-serif;">
        <div class="auth-shell">
            <section class="auth-brand" aria-label="เกี่ยวกับระบบ">
                <div class="auth-rings" aria-hidden="true"><i></i><i></i><i></i></div>
                <div class="auth-brand-top">Triple C <span>· Chira Continuity Care</span></div>
                <div class="auth-brand-main">
                    <h2>ดูแลผู้ป่วยต่อเนื่อง<br>จากหอผู้ป่วยถึงที่บ้าน</h2>
                    <p class="lead">รับเคสส่งต่อ วางแผนเยี่ยม และติดตามผลในที่เดียว ไม่ให้ผู้ป่วยหลุดจากการติดตาม</p>
                    <ul class="auth-points">
                        <li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/></svg></span>รับเคสส่งต่อและนัดเยี่ยมบ้านอัตโนมัติ</li>
                        <li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/></svg></span>เห็นงานที่ต้องทำวันนี้ชัดเจนในหน้าเดียว</li>
                        <li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg></span>AI ช่วยร่าง พยาบาลเป็นผู้ยืนยันทุกครั้ง</li>
                    </ul>
                </div>
                <div class="auth-brand-foot">สำหรับบุคลากรโรงพยาบาลเท่านั้น</div>
            </section>

            <main class="auth-side">
                <div class="auth-wrap">
                    <a href="/" class="auth-logo">
                        {{-- ถ้าไฟล์ย่อ (logo-small.png) ยังไม่ถูกอัปขึ้นเซิร์ฟเวอร์ ให้ใช้โลโก้เดิมแทนอัตโนมัติ (โลโก้เดิมมีขอบโปร่งใสกว้าง จึงขยายขนาดให้พอดี) --}}
                        <img src="{{ asset('branding/logo-small.png') }}" alt="Chira Continuity Care — Triple C"
                             onerror="this.onerror=null;this.src='{{ asset('branding/logo.png') }}';this.style.width='300px';this.style.margin='-34px 0';">
                    </a>

                    <div class="auth-card">
                        @isset($heading)
                            <div>
                                <h1>{{ $heading }}</h1>
                                @isset($sub)
                                    <p class="auth-sub">{{ $sub }}</p>
                                @endisset
                            </div>
                        @endisset
                        {{ $slot }}
                    </div>

                    <p class="auth-note">ข้อมูลผู้ป่วยเป็นความลับ สำหรับบุคลากรที่ได้รับอนุญาตเท่านั้น</p>
                </div>
            </main>
        </div>
    </body>
</html>
