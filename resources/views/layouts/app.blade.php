<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=sarabun:400,500,600,700,800&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        @php
            $authUser = auth()->user();
            // กระดิ่งแจ้งเตือน: เคสใหม่ที่รอพยาบาลตรวจสอบแผน (เฉพาะทีมเยี่ยมบ้าน/แอดมิน — หอผู้ป่วยไม่ต้องยืนยันแผน)
            $bellCount = 0;
            $bellItems = collect();
            if ($authUser && $authUser->role !== \App\Models\User::ROLE_WARD_STAFF) {
                $bellCount = \App\Models\Referral::whereNull('confirmed_at')->count();
                $bellItems = $bellCount > 0
                    ? \App\Models\Referral::whereNull('confirmed_at')->with('patient')->latest()->limit(5)->get()
                    : collect();
            }
        @endphp
        <div class="app" id="appShell">
            <x-sidebar />

            <div class="main">
                <div class="topbar">
                    <div class="topbar-left">
                        <div class="topbar-crumb">Triple C</div>
                        <div class="topbar-title">
                            @isset($header){{ $header }}@else{{ config('app.name') }}@endisset
                        </div>
                    </div>

                    @auth
                        @php
                            $inVisitResults = request()->routeIs('ward.visit-results');
                            $inFollowUpList = request()->routeIs('follow-up-plans.index');
                            $inErRefers = request()->routeIs('er-refers.*');
                            $searchAction = $inVisitResults ? route('ward.visit-results') : ($inFollowUpList ? route('follow-up-plans.index') : ($inErRefers ? route('er-refers.index') : route('referrals.index')));
                        @endphp
                        <form method="GET" action="{{ $searchAction }}" class="topbar-search" role="search">
                            <svg class="search-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                            <input type="search" name="q" value="{{ (request()->routeIs('referrals.index') || request()->routeIs('er-refers.index') || $inVisitResults || $inFollowUpList) ? request('q') : '' }}" placeholder="ค้นหาชื่อผู้ป่วยหรือ HN" aria-label="ค้นหาผู้ป่วยด้วยชื่อ HN หรือเบอร์โทร" maxlength="60">
                        </form>

                        <div class="topbar-right">
                            @if ($authUser->role !== \App\Models\User::ROLE_WARD_STAFF)
                                <details class="bell" id="bellMenu">
                                    <summary class="bell-btn" aria-label="แจ้งเตือน: เคสใหม่รอตรวจสอบแผน {{ $bellCount }} ราย">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9a6 6 0 1 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9Z"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>
                                        @if ($bellCount > 0)<span class="bell-badge">{{ $bellCount }}</span>@endif
                                    </summary>
                                    <div class="bell-pop">
                                        <div class="bell-head">เคสใหม่รอตรวจสอบแผน</div>
                                        @forelse ($bellItems as $bellReferral)
                                            <a href="{{ route('referrals.care-plan', $bellReferral) }}" class="bell-item">
                                                <span class="bell-name">{{ $bellReferral->patient->name }}</span>
                                                <span class="bell-sub">HN {{ $bellReferral->patient->hn }} · ส่งมาเมื่อ {{ \App\Support\ThaiDate::date($bellReferral->created_at) }}</span>
                                            </a>
                                        @empty
                                            <div class="bell-empty">ไม่มีเคสใหม่ค้าง ✓</div>
                                        @endforelse
                                        @if ($bellCount > 0)
                                            <a href="{{ route('care-plan.pending') }}" class="bell-all">ตรวจสอบแผนทั้งหมด ({{ $bellCount }})</a>
                                        @endif
                                    </div>
                                </details>
                            @endif

                            <a href="{{ route('profile.edit') }}" class="user-chip" style="cursor:pointer;">
                                <div class="user-avatar">{{ Str::of($authUser->name)->substr(0, 1) }}</div>
                                <div class="who">
                                    <span class="name">{{ $authUser->name }}</span>
                                    <span class="role-badge">{{ $authUser->roleLabel() }}</span>
                                </div>
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-secondary btn-sm">ออกจากระบบ</button>
                            </form>
                        </div>
                    @endauth
                </div>

                <div class="content">
                    @php
                        // Breeze ใช้ session('status') เป็นรหัสภายใน (profile-updated ฯลฯ) สำหรับ partial ของมันเอง
                        // ไม่ใช่ข้อความที่จะโชว์ตรงนี้ — banner กลางแสดงเฉพาะข้อความภาษาไทยจริงๆ เท่านั้น
                        $breezeStatusCodes = ['profile-updated', 'password-updated', 'verification-link-sent'];
                    @endphp
                    @if (session('status') && ! in_array(session('status'), $breezeStatusCodes, true))
                        <div class="banner">
                            <div class="banner-text"><p>{{ session('status') }}</p></div>
                            @if (is_array(session('status_action')))
                                <a href="{{ session('status_action.url') }}" class="btn btn-sm btn-secondary" style="white-space:nowrap;">{{ session('status_action.label') }}</a>
                            @endif
                        </div>
                    @endif
                    @if (session('error'))
                        <div class="banner" style="background:var(--color-risk-tint);border-color:var(--color-risk);">
                            <div class="banner-text"><p style="color:var(--color-risk);">{{ session('error') }}</p></div>
                        </div>
                    @endif

                    {{ $slot }}
                </div>
            </div>
        </div>

        <script>
            (function () {
                // กระดิ่ง: คลิกนอกกรอบหรือกด Esc เพื่อปิด
                var bell = document.getElementById('bellMenu');
                if (bell) {
                    document.addEventListener('click', function (e) { if (bell.open && !bell.contains(e.target)) bell.open = false; });
                    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') bell.open = false; });
                }
                // เมนูซ้าย: พับเหลือแต่ไอคอน (จำค่าไว้ในเบราว์เซอร์ของผู้ใช้)
                var shell = document.getElementById('appShell');
                var toggle = document.getElementById('sidebarToggle');
                if (shell && toggle) {
                    try { if (localStorage.getItem('sidebarCollapsed') === '1') shell.classList.add('is-collapsed'); } catch (e) {}
                    toggle.setAttribute('aria-expanded', shell.classList.contains('is-collapsed') ? 'false' : 'true');
                    toggle.addEventListener('click', function () {
                        var c = shell.classList.toggle('is-collapsed');
                        toggle.setAttribute('aria-expanded', c ? 'false' : 'true');
                        try { localStorage.setItem('sidebarCollapsed', c ? '1' : '0'); } catch (e) {}
                    });
                }
            })();
        </script>
    </body>
</html>
