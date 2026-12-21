@php
    $user = auth()->user();
    $role = $user?->role;

    $icon = function (string $name) {
        return match ($name) {
            'dashboard' => '<path d="M3 13h8V3H3v10Zm10 8h8V11h-8v10ZM3 21h8v-6H3v6ZM13 3v6h8V3h-8Z"/>',
            'list' => '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="3.5" cy="6" r="1.5"/><circle cx="3.5" cy="12" r="1.5"/><circle cx="3.5" cy="18" r="1.5"/>',
            'history' => '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l3 2M9 3h6"/>',
            'clipboard-check' => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
            'users' => '<circle cx="9" cy="8" r="3.2"/><path d="M2.5 20c0-3.3 2.9-6 6.5-6s6.5 2.7 6.5 6"/><circle cx="17.5" cy="9" r="2.6"/><path d="M15.5 14.2c2.6.5 4.5 2.6 4.5 5.3"/>',
            'chart' => '<path d="M4 20V10M11 20V4M18 20v-7"/><path d="M2 20h20"/>',
            'document' => '<path d="M7 3h7l4 4v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z"/><path d="M14 3v4h4"/>',
            'star' => '<path d="m12 4 2.4 5 5.6.6-4.1 3.9 1.1 5.5L12 16l-5 3 1.1-5.5-4.1-3.9 5.6-.6L12 4Z"/>',
            'ambulance' => '<path d="M3 16V6a1 1 0 0 1 1-1h9v11M13 9h4l3 3.5V16h-7"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/><path d="M8 8v3M6.5 9.5h3"/>',
            'tag' => '<path d="M3 12V5a2 2 0 0 1 2-2h7l9 9-9 9-9-9Z"/><circle cx="8" cy="8" r="1.3"/>',
            default => '<circle cx="12" cy="12" r="9"/>',
        };
    };

    $item = function (string $label, string $iconName, string|array $routeIs, string $href, int $badge = 0, ?string $badgeTitle = null) use ($icon) {
        $patterns = is_array($routeIs) ? $routeIs : [$routeIs];
        $active = false;
        foreach ($patterns as $pattern) {
            if (request()->routeIs($pattern)) {
                $active = true;
                break;
            }
        }
        return ['label' => $label, 'active' => $active, 'href' => $href, 'svg' => $icon($iconName), 'badge' => $badge, 'badgeTitle' => $badgeTitle];
    };

    $mainItems = [];

    // ตัวเลขงานค้างของทีมเยี่ยมบ้าน (ใบส่งต่อรอยืนยันแผน + ผลเยี่ยมรอยืนยันการตัดสินใจ) — เดิมต้องเปิดหน้านั้นจึงจะรู้ว่ามี
    $pendingWork = 0;
    if ($role !== \App\Models\User::ROLE_WARD_STAFF) {
        $pendingWork = \App\Models\Referral::whereNull('confirmed_at')->count() + \App\Models\FollowUpRecord::awaitingDecision()->count();
    }

    // เมนู "ติดตาม Refer out" (ห้องฉุกเฉิน) — เฉพาะแอดมินและ ward_staff ของ ward ห้องฉุกเฉิน; badge = เคสเกินกำหนดติดตามครั้งที่ 1
    // (overdueCount ตรวจว่ามีตารางก่อน query — ถ้ายังไม่ได้รัน SQL บน production เมนูยังแสดงแต่ไม่มี badge และไม่ error)
    $erReferItem = $user?->canUseErRefer()
        ? $item('ติดตาม Refer out', 'ambulance', 'er-refers.*', route('er-refers.index'), \App\Services\ErReferService::overdueCount(), 'เคสที่เกินกำหนดติดตามครั้งที่ 1 (เกิน 48 ชม. หลัง Refer)')
        : null;
    $isEr = $user?->isEmergencyRoom() ?? false;

    if ($role === \App\Models\User::ROLE_WARD_STAFF) {
        $mainItems = [
            $item('แดชบอร์ด', 'dashboard', 'dashboard', route('dashboard')),
            $item('รายการเคส', 'list', ['referrals.index', 'referrals.create'], route('referrals.index')),
            $item('บันทึกการเยี่ยมบ้าน', 'calendar', ['follow-up-plans.index', 'follow-up-plans.record.*', 'follow-up-plans.review'], route('follow-up-plans.index')),
            $item('ติดตามผลการเยี่ยม', 'users', ['ward.visit-results', 'ward.visit-results.show'], route('ward.visit-results')),
            $item('สรุปข้อมูลสำคัญงานเยี่ยมบ้าน', 'chart', 'reports.visit-summary', route('reports.visit-summary')),
            $item('สรุปรายงานประจำเดือน', 'document', 'reports.monthly', route('reports.monthly')),
        ];
        if ($isEr) {
            // ผู้ใช้ห้องฉุกเฉินไม่ใช้ "บันทึกการเยี่ยมบ้าน" (route follow-up-plans.index ยังเข้าได้ตามเดิม แค่ไม่แสดงเมนู)
            $mainItems = array_values(array_filter($mainItems, fn ($i) => $i['label'] !== 'บันทึกการเยี่ยมบ้าน'));
        }
    } else {
        // home_visit_team และ admin เห็นเมนูชุดเดียวกัน (admin เห็นครบทุกอย่าง)
        $mainItems = [
            $item('แดชบอร์ด', 'dashboard', 'dashboard', route('dashboard')),
            $item('รายการเคส', 'list', ['referrals.index', 'referrals.create', 'referrals.show'], route('referrals.index')),
            $item('วิเคราะห์แผนการพยาบาล', 'clipboard-check', ['care-plan.pending', 'referrals.care-plan*', 'follow-up-plans.review'], route('care-plan.pending'), $pendingWork),
            $item('บันทึกการเยี่ยมบ้าน', 'calendar', ['follow-up-plans.index', 'follow-up-plans.record.*'], route('follow-up-plans.index')),
            $item('ติดตามผลการเยี่ยม', 'users', ['ward.visit-results', 'ward.visit-results.show'], route('ward.visit-results')),
            $item('สรุปข้อมูลสำคัญงานเยี่ยมบ้าน', 'chart', 'reports.visit-summary', route('reports.visit-summary')),
            $item('สรุปรายงานประจำเดือน', 'document', 'reports.monthly', route('reports.monthly')),
            $item('ประเมินความพึงพอใจ', 'star', 'satisfaction-surveys.*', route('satisfaction-surveys.index')),
        ];
    }

    if ($erReferItem) {
        $mainItems[] = $erReferItem;
    }

    $adminItems = [
        $item('ประเภทเคส', 'tag', 'admin.case-types.*', route('admin.case-types.index')),
        $item('ผู้ใช้งาน', 'users', 'admin.users.*', route('admin.users.index')),
    ];
@endphp

@php
    // แบ่งกลุ่มเมนู: งานประจำวัน / ติดตามและรายงาน (ชื่อเมนูคงเดิมทุกข้อ)
    $dailyLabels = ['แดชบอร์ด', 'รายการเคส', 'วิเคราะห์แผนการพยาบาล', 'บันทึกการเยี่ยมบ้าน', 'ติดตาม Refer out'];
    $dailyItems = array_values(array_filter($mainItems, fn ($i) => in_array($i['label'], $dailyLabels, true)));
    $reportItems = array_values(array_filter($mainItems, fn ($i) => ! in_array($i['label'], $dailyLabels, true)));
    $navGroups = array_filter([
        ['title' => 'งานประจำวัน', 'items' => $dailyItems, 'sub' => false],
        ['title' => 'ติดตามและรายงาน', 'items' => $reportItems, 'sub' => false],
        $user?->isAdmin() ? ['title' => 'จัดการระบบ', 'items' => $adminItems, 'sub' => true] : null,
    ]);
@endphp

<aside class="sidebar" aria-label="เมนูหลัก">
    <div class="brand">
        <div class="brand-mark">
            <img src="{{ asset('branding/logo-mark.png') }}" alt="Triple C" style="width:100%;height:100%;object-fit:contain;">
        </div>
        <div class="brand-text">
            <span class="full">Chira Continuity Care</span>
            <span class="sub">Triple C</span>
        </div>
        <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="พับ/ขยายเมนู" aria-expanded="true" title="พับ/ขยายเมนู">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m14 6-6 6 6 6"/></svg>
        </button>
    </div>

    @foreach ($navGroups as $group)
        <nav class="nav-section" aria-label="{{ $group['title'] }}">
            <div class="nav-heading">{{ $group['title'] }}</div>
            @foreach ($group['items'] as $navItem)
                <a class="nav-item @if($group['sub']) sub @endif @if($navItem['active']) active @endif" href="{{ $navItem['href'] }}" title="{{ $navItem['label'] }}" @if($navItem['active']) aria-current="page" @endif>
                    <span class="nav-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $navItem['svg'] !!}</svg></span>
                    <span class="nav-label">{{ $navItem['label'] }}</span>
                    @if (! empty($navItem['badge']))
                        <span class="nav-badge" title="{{ $navItem['badgeTitle'] ?? 'งานที่รอพยาบาลตรวจสอบ/ยืนยัน' }}">{{ $navItem['badge'] }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
    @endforeach

    <div class="sidebar-footer">{{ $user?->name }} &middot; {{ $user?->roleLabel() }}</div>
</aside>
