{{-- ที่อยู่จริงที่ทีมพบตอนเยี่ยม/โทรครั้งนี้ (แยกจากที่อยู่ที่ส่งมา) + ข้อเสนอเปลี่ยนเขต (พยาบาลเป็นผู้ยืนยัน) --}}
@php
    $au = $record->address_update ?? null;
    $zoneLabel = fn ($z) => $z === 'in_area' ? 'ในเขต' : 'นอกเขต';
    $canDecide = auth()->check() && in_array(auth()->user()->role, [\App\Models\User::ROLE_HOME_VISIT_TEAM, \App\Models\User::ROLE_ADMIN], true);
@endphp
@if (is_array($au))
    @php
        $sent = \App\Models\Patient::joinAddress([$plan->referral->patient->address, $plan->referral->patient->sub_district, $plan->referral->patient->district, $plan->referral->patient->province]);
        $actual = \App\Models\Patient::joinAddress([$au['address'] ?? '', $au['sub_district'] ?? '', $au['district'] ?? '', $au['province'] ?? '']);
        $pending = $record->hasPendingZoneChange();
        $target = $au['detected_zone'] ?? null;
        $affected = $pending && $target
            ? $plan->referral->followUpPlans->filter(fn ($p) => $p->status === 'scheduled' && ! $p->record && $p->method !== ($target === 'in_area' ? 'home_visit' : 'phone_call'))->count()
            : 0;
    @endphp
    <div class="field full">
        <div class="addr-card {{ $pending ? 'pending' : '' }}">
            <div class="addr-head">
                <strong>ที่อยู่จริงไม่ตรงกับที่ส่งมา</strong>
                <span class="caption">บันทึกโดย {{ $au['by_name'] ?? '—' }} · {{ !empty($au['at']) ? \App\Support\ThaiDate::dateTime(\Illuminate\Support\Carbon::parse($au['at'])) : '' }}</span>
            </div>
            <div class="addr-grid">
                <div><div class="caption">ที่อยู่ที่ส่งมา</div><div>{{ $sent ?: '—' }}</div></div>
                <div><div class="caption">ที่อยู่จริง</div><div><strong>{{ $actual ?: '—' }}</strong></div></div>
            </div>
            @if (! empty($au['note']))
                <div class="caption" style="margin-top:6px;">ทราบจาก: {{ $au['note'] }}</div>
            @endif

            @if (! empty($au['zone_change']))
                @if ($pending)
                    <div class="addr-zone">
                        <p style="margin:0 0 6px;"><strong>ข้อเสนอเปลี่ยนเขต:</strong> จาก{{ $zoneLabel($au['zone_before'] ?? null) }} เป็น<strong>{{ $zoneLabel($target) }}</strong> ตามที่อยู่จริง
                            @if ($affected > 0) — ถ้ายืนยัน นัดที่ยังไม่ได้เยี่ยม {{ $affected }} นัดจะเปลี่ยนเป็น{{ $target === 'in_area' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }}@endif
                            ระบบไม่เปลี่ยนเขตเอง ต้องให้พยาบาลยืนยัน</p>
                        @if ($canDecide)
                            <form method="POST" action="{{ route('follow-up-plans.zone-decision', $plan) }}" style="display:flex;gap:8px;flex-wrap:wrap;">
                                @csrf
                                <button type="submit" name="zone_decision" value="apply" class="btn btn-primary btn-sm">ยืนยันเปลี่ยนเป็น{{ $zoneLabel($target) }}</button>
                                <button type="submit" name="zone_decision" value="keep" class="btn btn-secondary btn-sm">คงเขตเดิม ({{ $zoneLabel($au['zone_before'] ?? null) }})</button>
                            </form>
                        @else
                            <span class="chip chip-warning">รอพยาบาลทีมเยี่ยมบ้านยืนยัน</span>
                        @endif
                    </div>
                @else
                    <div class="caption" style="margin-top:6px;">
                        เขต:
                        @if (($au['zone_decision'] ?? null) === 'apply')
                            เปลี่ยนเป็น{{ $zoneLabel($target) }}แล้ว
                        @else
                            คงเขตเดิม ({{ $zoneLabel($au['zone_before'] ?? null) }})
                        @endif
                        — {{ $au['zone_decided_by_name'] ?? '—' }} {{ !empty($au['zone_decided_at']) ? '· '.\App\Support\ThaiDate::dateTime(\Illuminate\Support\Carbon::parse($au['zone_decided_at'])) : '' }}
                    </div>
                @endif
            @endif
        </div>
    </div>
@endif
