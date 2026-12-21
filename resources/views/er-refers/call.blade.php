@php
    use App\Models\ErRefer;
    use App\Support\ThaiDate;
@endphp
<x-app-layout>
    <x-slot name="header">บันทึกผลการติดตาม</x-slot>

    <x-er-refer-styles />

    @php
        $isDone = $displayStatus === ErRefer::DS_COMPLETED;
        $isMil = $erRefer->isMilitary();
        $seq = $nextSequence ?? 1;
        $dt = fn ($d) => ThaiDate::dateTime($d).' น.';
        $nextHours = $nextDueAt ? ($nextDueAt->timestamp - now()->timestamp) / 3600 : null;
        $calledDefault = \Illuminate\Support\Carbon::parse($defaults['called_at']);
        $retryDefault = $calledDefault->copy()->addHours($defaults['retry_in_hours'])->format('Y-m-d\TH:i');
        $recallDefault = $calledDefault->copy()->addHours($defaults['admit_recall_in_hours'])->format('Y-m-d\TH:i');
        $kind = old('kind', 'followup') === 'retry' ? 'retry' : 'followup';
        $oldOutcome = old('patient_outcome');
        $oldSafety = old('transfer_safety', 'safe');
        $oldProblem = old('problem_status', 'none');
        $hvState = $homeVisitState;
        $outcomeDesc = [
            'admit' => 'รับไว้รักษาในโรงพยาบาล',
            'discharged' => 'กลับบ้าน / ส่งกลับ รพ.ต้นทาง',
            'died' => 'เสียชีวิตหลังส่งต่อ',
            'unknown' => 'รพ.ปลายทางยังให้ข้อมูลไม่ได้',
        ];
        $has = fn (string $k) => $errors->has($k);
    @endphp

    <div class="er-page">
        <div class="page-head">
            <div class="crumb"><a href="{{ route('er-refers.index') }}">ติดตาม Refer out</a> / บันทึกผลการติดตาม</div>
            <h1 class="h1">บันทึกผลการติดตาม</h1>
        </div>

        @include('er-refers._errors')

        @include('er-refers._strip', ['case' => $erRefer])

        <div class="card">
            <div class="card-head"><div class="h2">ประวัติการติดตาม</div></div>
            <div class="calls">
                @foreach ($erRefer->calls as $c)
                    <div class="callbox">
                        <div class="row">
                            <b>{{ $c->isFollowup() ? 'ติดตามครั้งที่ '.$c->sequence : 'ติดต่อ รพ.ปลายทางไม่ได้' }}</b>
                            @if ($c->isFollowup())<span class="chip chip-done">ได้ข้อมูล</span>@else<span class="chip chip-overdue">ติดต่อไม่ได้</span>@endif
                        </div>
                        <div class="caption">{{ $dt($c->called_at) }}</div>
                        <div class="by">ผู้ติดตาม: {{ $c->caller_name ?: '-' }}</div>
                        <div style="margin-top:4px;font-size:14px;">
                            @if ($c->isFollowup())
                                {{ $c->outcomeLabel() }}@if ($c->ward_name) {{ $c->ward_name }}@endif @if ($c->treatment_received) — {{ $c->treatment_received }}@endif
                            @else
                                {{ $c->note ?: 'นัดติดต่อซ้ำ' }}
                            @endif
                        </div>
                    </div>
                @endforeach

                @if (! $isDone)
                    @if ($displayStatus === ErRefer::DS_AWAITING_SECOND)
                        <div class="callbox fut">
                            <div class="row"><b>ติดตามครั้งที่ 2 <span class="mil-tag">กำลังพล</span></b><span class="chip chip-mil">รอติดตาม</span></div>
                            <div class="caption">{{ $nextDueAt ? 'นัดไว้ '.$dt($nextDueAt).' — เลือกโดยพยาบาล' : 'ยังไม่มีเกณฑ์กำหนด — พยาบาลเลือกวันเอง (ยังไม่ได้นัด)' }}</div>
                        </div>
                    @else
                        <div class="callbox fut">
                            <div class="row"><b>{{ $displayStatus === ErRefer::DS_RETRY ? 'นัดติดต่อซ้ำ · ' : '' }}ติดตามครั้งที่ {{ $seq }}</b>
                                @if ($nextHours !== null && $nextHours < 0)<span class="chip chip-overdue">เกินกำหนด — ควรติดตามทันที</span>@else<span class="chip chip-neutral">รอติดตาม</span>@endif
                            </div>
                            <div class="caption">{{ $nextDueAt ? 'กำหนด '.$dt($nextDueAt) : 'ยังไม่ได้กำหนด' }}@if (in_array($displayStatus, [ErRefer::DS_AWAITING_FIRST, ErRefer::DS_DUE_TODAY, ErRefer::DS_OVERDUE], true)) (Refer + 48 ชม. = {{ $dt($erRefer->standardFirstDueAt()) }})@endif</div>
                            <div class="caption" style="margin-top:4px;">เบอร์ รพ.ปลายทาง: ใช้เบอร์ที่ได้จากฟอร์ม Refer</div>
                        </div>
                        @if ($isMil && $seq === 1)
                            <div class="callbox fut"><b>ติดตามครั้งที่ 2 <span class="mil-tag">กำลังพล</span></b><div class="caption">เฉพาะผู้ป่วยกำลังพล — หลังบันทึกครั้งที่ 1 พยาบาลเลือกวัน-เวลานัดเอง · ยังไม่มีเกณฑ์กำหนด</div></div>
                        @endif
                    @endif
                @endif
            </div>
        </div>

        {{-- เคสปิดแล้ว: ซ่อนฟอร์ม แสดงสถานะ + ปุ่มส่งต่อเยี่ยมบ้าน --}}
        @if ($isDone)
            <div class="card" style="padding:var(--space-4) var(--space-5);">
                @if ($hvState === 'ready')
                    <div class="banner"><div class="banner-text"><div class="h3">ผู้ป่วยอยู่ในเขต — ส่งต่อให้ทีมเยี่ยมบ้านดูแลต่อได้</div><p>ติดตามครบถ้วน (จำหน่าย) · {{ $erRefer->areaText() }} — เคสจะเข้าสู่สถานะรอตรวจสอบของทีมเยี่ยมบ้าน ซึ่งเป็นผู้ยืนยันแผนดูแล</p></div></div>
                    <div class="btn-row">@include('er-refers._hv', ['case' => $erRefer, 'size' => 'lg'])<a class="btn btn-secondary btn-lg" href="{{ route('er-refers.index') }}">กลับรายการ</a></div>
                @elseif ($hvState === 'fwd')
                    <div class="hv-line">@include('er-refers._hv', ['case' => $erRefer])<a class="btn btn-secondary btn-lg" href="{{ route('er-refers.index') }}">กลับรายการ</a></div>
                @elseif ($hvState === 'out' || $hvState === 'none')
                    <div class="hv-line"><span class="zone-note">นอกเขต — ไม่ส่งต่อเยี่ยมบ้าน (ติดตามครบถ้วน)</span><a class="btn btn-secondary btn-lg" href="{{ route('er-refers.index') }}">กลับรายการ</a></div>
                @else
                    <div class="hv-line"><span class="zone-note">ปิดการติดตามแล้ว ({{ ErRefer::CLOSE_REASON_LABELS[$erRefer->close_reason] ?? '—' }}){{ $hvState === 'dead' ? ' — ไม่ส่งต่อเยี่ยมบ้าน' : '' }}</span><a class="btn btn-secondary btn-lg" href="{{ route('er-refers.index') }}">กลับรายการ</a></div>
                @endif
            </div>
            @include('er-refers._forward-modal', ['case' => $erRefer])
        @else
            {{-- กำลังพลที่ครั้งที่ 1 จำหน่ายแล้ว: นัดครั้งที่ 2 (ฟอร์มแยก) --}}
            @if ($displayStatus === ErRefer::DS_AWAITING_SECOND)
                <form method="POST" action="{{ route('er-refers.second-due', $erRefer->id) }}" class="card" style="padding:var(--space-4) var(--space-5);">
                    @csrf
                    <div class="h3" style="margin-bottom:var(--space-2);">นัดติดตามครั้งที่ 2 <span class="mil-tag">กำลังพล</span></div>
                    <div class="note warn" style="margin:0 0 var(--space-3);"><b>ยังไม่มีเกณฑ์กำหนด — พยาบาลเลือกวันเอง</b> ระบบไม่คำนวณกำหนดและไม่แจ้งเกินกำหนดอัตโนมัติสำหรับติดตามครั้งที่ 2 · เคสจะ "ติดตามครบถ้วน" เมื่อบันทึกครั้งที่ 2 แล้ว</div>
                    <div class="grid-3">
                        <div class="field @if($has('second_due_at') && old('kind') === null) has-error @endif"><label for="m2s-dt">วัน-เวลานัดติดตามครั้งที่ 2 <span class="req">*</span></label>
                            <input type="datetime-local" id="m2s-dt" name="second_due_at" value="{{ $nextDueAt?->format('Y-m-d\TH:i') }}" required></div>
                        <div class="field btn-row" style="align-self:end;margin:0;"><button type="submit" class="btn btn-primary">บันทึกวันนัด</button></div>
                    </div>
                </form>
            @endif

            <form class="call-steps" id="callForm" method="POST" action="{{ route('er-refers.call.store', $erRefer->id) }}" autocomplete="off"
                  data-military="{{ $isMil ? '1' : '0' }}" data-seq="{{ $seq }}" data-kind="{{ $kind }}">
                @csrf
                <input type="hidden" name="kind" id="kindInput" value="{{ $kind }}">

                <div class="note info" style="margin:0;" id="roundNote">
                    @if ($isMil)
                        <b>กำลังบันทึกผลติดตามครั้งที่ {{ $seq }}{{ $seq >= 2 ? ' (ครั้งสุดท้าย)' : '' }}</b> — ผู้ป่วยกำลังพลต้องติดตาม 2 ครั้ง {{ $seq === 1 ? 'หลังบันทึกครั้งที่ 1 ให้เลือกวัน-เวลานัดครั้งที่ 2 เอง (ยังไม่มีเกณฑ์กำหนด)' : 'บันทึกแล้วเคสจะเป็น "ติดตามครบถ้วน"' }}
                    @else
                        <b>กำลังบันทึกผลติดตามครั้งที่ 1</b> — ผู้ป่วยสถานะ{{ $erRefer->patientStatusLabel() }}ติดตามครั้งเดียว ถ้าจำหน่ายหรือเสียชีวิตระบบปิดการติดตามอัตโนมัติ
                    @endif
                </div>

                {{-- A) ผู้ติดตามและผู้ให้ข้อมูล --}}
                <section class="card q-card" aria-labelledby="qa-t">
                    <div class="card-head"><div><div class="h2" id="qa-t"><span class="qn sq">A</span>ผู้ติดตามและผู้ให้ข้อมูล</div><div class="sub">ระบุผู้ที่ติดตามและผู้ให้ข้อมูลจาก รพ.ปลายทาง</div></div></div>
                    <div class="q-grid">
                        <div class="field @if($has('caller_name')) has-error @endif"><label for="c-by">ผู้ติดตาม (ผู้โทร) <span class="req">*</span></label>
                            <select id="c-by" name="caller_name" required>
                                @foreach ($callerOptions as $name)
                                    <option value="{{ $name }}" @selected(old('caller_name', $defaultCaller) === $name)>{{ $name }}{{ $name === $defaultCaller ? ' (ผู้ใช้ที่เข้าสู่ระบบ)' : '' }}</option>
                                @endforeach
                            </select>
                            <span class="hint">ค่าเริ่มต้นคือผู้ใช้ที่เข้าสู่ระบบ — เลือกบุคลากรอื่นในทีม ER ได้</span><x-er-field-error name="caller_name" /></div>
                        <div class="field @if($has('called_at')) has-error @endif"><label for="c-at">วัน-เวลาที่ติดตาม <span class="req">*</span></label><input type="datetime-local" id="c-at" name="called_at" value="{{ old('called_at', $defaults['called_at']) }}" required><x-er-field-error name="called_at" /></div>
                        <div class="field @if($has('destination_phone')) has-error @endif"><label for="c-tel">ช่องทางติดต่อ รพ.ปลายทาง (เบอร์โทร)</label><input type="tel" id="c-tel" name="destination_phone" value="{{ old('destination_phone') }}" maxlength="30" placeholder="0xx-xxx-xxxx"><x-er-field-error name="destination_phone" /></div>
                        <div class="field @if($has('informant_name')) has-error @endif"><label for="c-who">ชื่อผู้ให้ข้อมูล</label><input type="text" id="c-who" name="informant_name" value="{{ old('informant_name') }}" maxlength="255" placeholder="เช่น พว.ตัวอย่าง"><x-er-field-error name="informant_name" /></div>
                        <div class="field @if($has('informant_position')) has-error @endif"><label for="c-pos">ตำแหน่ง/หน่วยงานของผู้ให้ข้อมูล</label><input type="text" id="c-pos" name="informant_position" value="{{ old('informant_position') }}" maxlength="255" placeholder="เช่น ห้องฉุกเฉิน, หอผู้ป่วย CCU"><x-er-field-error name="informant_position" /></div>
                    </div>
                </section>

                {{-- B) ผลการติดตาม (kind=followup) — ถูก disabled ทั้งกลุ่มเมื่อเลือก "ติดต่อไม่ได้" เพื่อไม่ส่งค่าไป --}}
                <fieldset class="er-fs {{ $kind === 'retry' ? 'hide' : '' }}" id="fsFollow" @if ($kind === 'retry') disabled @endif>
                    <section class="card q-card" aria-labelledby="qb-t">
                        <div class="card-head"><div><div class="h2" id="qb-t"><span class="qn sq">B</span>ผลการติดตาม</div><div class="sub">กรอกตามข้อมูลที่ได้จาก รพ.ปลายทาง — ช่องที่ยังไม่ทราบเว้นว่างไว้ได้</div></div></div>
                        <div class="q-grid">
                            <div class="q-item">
                                <div class="q-title"><span class="qn">1</span>การวินิจฉัยหลังส่งต่อ</div>
                                <div class="field"><label for="c-dx">Dx ที่ รพ.ปลายทางวินิจฉัย</label><input type="text" id="c-dx" name="post_diagnosis" value="{{ old('post_diagnosis') }}" placeholder="ถ้ายังไม่ทราบ เว้นว่างไว้ได้"></div>
                            </div>
                            <div class="q-item">
                                <div class="q-title"><span class="qn">2</span>ความปลอดภัยระหว่างส่งต่อ</div>
                                <div class="choice-row" role="radiogroup" aria-label="ความปลอดภัยระหว่างส่งต่อ">
                                    @foreach ($safetyLabels as $v => $l)
                                        <label class="choice-opt box"><input type="radio" name="transfer_safety" value="{{ $v }}" @checked($oldSafety === $v)> {{ $l }}</label>
                                    @endforeach
                                </div>
                                <div id="safeBox" class="field {{ $oldSafety === 'incident' ? '' : 'hide' }} @if($has('transfer_safety_note')) has-error @endif" style="margin-top:14px;"><label for="c-safe">รายละเอียดเหตุการณ์ผิดปกติ <span class="req">*</span></label><textarea id="c-safe" name="transfer_safety_note" placeholder="เช่น ความดันตก/หยุดหายใจระหว่างนำส่ง และการแก้ไข">{{ old('transfer_safety_note') }}</textarea><x-er-field-error name="transfer_safety_note" /></div>
                            </div>
                            <div class="q-item full sep">
                                <div class="q-title"><span class="qn">3</span>การรักษาที่ได้รับ</div>
                                <div class="field"><label for="c-tx">การรักษา/หัตถการที่ รพ.ปลายทางให้</label><textarea id="c-tx" name="treatment_received" placeholder="เช่น ทำ Primary PCI, ให้ยาละลายลิ่มเลือด, ผ่าตัด">{{ old('treatment_received') }}</textarea></div>
                            </div>
                            <div class="q-item full sep @if($has('patient_outcome')) has-error @endif" id="q4">
                                <div class="q-title"><span class="qn">4</span>สถานะผู้ป่วยปัจจุบัน <span class="req">*</span></div>
                                <div class="status-cards" role="radiogroup" aria-label="สถานะผู้ป่วยปัจจุบัน">
                                    @foreach ($outcomeLabels as $v => $l)
                                        <label class="radio-card {{ $v === 'died' ? 'danger' : '' }}"><input type="radio" name="patient_outcome" value="{{ $v }}" @checked($oldOutcome === $v) required><div class="rc-title">{{ $l }}</div><div class="rc-desc">{{ $outcomeDesc[$v] ?? '' }}</div></label>
                                    @endforeach
                                </div>
                                <x-er-field-error name="patient_outcome" />

                                <div id="pstAdmit" class="sub-panel hide">
                                    <div class="grid-2">
                                        <div class="field"><label for="c-ward">หอผู้ป่วย</label><input type="text" id="c-ward" name="ward_name" value="{{ old('ward_name') }}" maxlength="255" placeholder="เช่น CCU, ICU อายุรกรรม, ศัลยกรรมชาย"></div>
                                    </div>
                                    <span class="hint" style="margin-top:8px;">ผู้ป่วยยัง Admit อยู่ — ยังปิดการติดตามไม่ได้ ระบบต้องนัดติดตามซ้ำจนกว่าจะจำหน่าย</span>
                                </div>
                                <div id="recallBox" class="sub-panel hide">
                                    <div class="grid-2">
                                        <div class="field @if($has('next_due_at')) has-error @endif"><label for="c-recalldt" id="recallLbl">กำหนดติดตามซ้ำ <span class="req">*</span></label><input type="datetime-local" id="c-recalldt" name="next_due_at" value="{{ old('next_due_at', $recallDefault) }}" disabled><x-er-field-error name="next_due_at" /></div>
                                    </div>
                                </div>
                                <div id="pstDc" class="note ok hide"></div>
                                <div id="pstDead" class="note risk hide"><b>เสียชีวิต — ปิดการติดตามอัตโนมัติ</b> เมื่อบันทึก เคสนี้จะเปลี่ยนเป็น "ติดตามครบถ้วน" (เสียชีวิต){{ $isMil && $seq === 1 ? ' — กำลังพลที่เสียชีวิตไม่ต้องติดตามครั้งที่ 2' : '' }} และไม่มีการแจ้งเตือนติดตามอีก</div>
                                <div id="pstUnk" class="note warn hide"><b>ยังไม่ทราบ</b> — ยังปิดการติดตามไม่ได้ กรุณาเลือกวัน-เวลานัดติดตามซ้ำด้านบน หรือกด "ติดต่อ รพ.ปลายทางไม่ได้ — นัดติดต่อซ้ำ" ถ้าติดต่อไม่ได้ (ไม่นับเป็นติดตามครั้งที่ 2)</div>
                                @if ($isMil && $seq === 1)
                                    <div id="mil2Box" class="sub-panel hide">
                                        <div class="q-title" style="font-size:15px;margin-bottom:var(--space-2);"><span class="mil-tag">กำลังพล</span> นัดติดตามครั้งที่ 2</div>
                                        <div class="grid-2"><div class="field @if($has('second_due_at')) has-error @endif"><label for="m2-dt">วัน-เวลานัดติดตามครั้งที่ 2</label><input type="datetime-local" id="m2-dt" name="second_due_at" value="{{ old('second_due_at') }}" disabled><span class="hint">ยังไม่มีเกณฑ์กำหนด — พยาบาลเลือกวันเอง · เว้นว่างไว้เพื่อนัดภายหลังได้</span><x-er-field-error name="second_due_at" /></div></div>
                                    </div>
                                @endif
                            </div>
                            <div class="q-item full sep">
                                <div class="q-title"><span class="qn">5</span>ปัญหาในการ Refer / Feedback</div>
                                <div class="choice-row" role="radiogroup" aria-label="ปัญหาในการ Refer">
                                    @foreach ($problemLabels as $v => $l)
                                        <label class="choice-opt box"><input type="radio" name="problem_status" value="{{ $v }}" @checked($oldProblem === $v)> {{ $l }}</label>
                                    @endforeach
                                </div>
                                <div id="probBox" class="field {{ $oldProblem === 'has_problem' ? '' : 'hide' }} @if($has('problem_note')) has-error @endif" style="margin-top:14px;"><label for="c-prob">รายละเอียดปัญหา/ข้อเสนอแนะ <span class="req">*</span></label><textarea id="c-prob" name="problem_note" placeholder="เช่น ประสานเตียงล่าช้า, ข้อมูลส่งต่อไม่ครบ, รถ Refer มาช้า">{{ old('problem_note') }}</textarea><x-er-field-error name="problem_note" /></div>
                            </div>
                            <div class="q-item full sep">
                                <div class="field"><label for="c-note">หมายเหตุเพิ่มเติม (ถ้ามี)</label><textarea id="c-note" name="note">{{ $kind === 'followup' ? old('note') : '' }}</textarea></div>
                            </div>
                        </div>
                    </section>
                </fieldset>

                {{-- นัดติดต่อซ้ำ (kind=retry) --}}
                <fieldset class="er-fs {{ $kind === 'retry' ? '' : 'hide' }}" id="fsRetry" @if ($kind !== 'retry') disabled @endif>
                    <div class="sched">
                        <div class="h3">นัดติดต่อซ้ำ</div>
                        <div class="note info" style="margin:0 0 var(--space-3);">ใช้ได้กับผู้ป่วยทุกสถานะ — การติดต่อไม่ได้ไม่นับเป็นติดตามครั้งที่ 2</div>
                        <div class="grid-3">
                            <div class="field @if($has('next_due_at') && $kind === 'retry') has-error @endif"><label for="r-dt">เลือกวัน-เวลาติดต่อซ้ำ <span class="req">*</span></label><input type="datetime-local" id="r-dt" name="next_due_at" value="{{ $kind === 'retry' ? old('next_due_at', $retryDefault) : $retryDefault }}" required>@if ($kind === 'retry')<x-er-field-error name="next_due_at" />@endif</div>
                            <div class="field"><label for="r-why">เหตุผล</label>
                                <select id="r-why" name="retry_reason">
                                    @foreach ($retryReasons as $r)<option value="{{ $r }}" @selected(old('retry_reason') === $r)>{{ $r }}</option>@endforeach
                                </select></div>
                            <div class="field"><label for="r-note">หมายเหตุเพิ่มเติม</label><input type="text" id="r-note" name="note" value="{{ $kind === 'retry' ? old('note') : '' }}"></div>
                        </div>
                        <div class="btn-row"><button type="submit" class="btn btn-primary">ยืนยันนัดติดต่อซ้ำ</button><button type="button" class="btn btn-secondary" id="reschedNo">ยกเลิก</button></div>
                    </div>
                </fieldset>

                <div class="card"><div class="action-bar" id="actionBar">
                    <button type="submit" class="btn btn-primary btn-lg" id="btnSave" @if ($kind === 'retry') hidden @endif>บันทึกผลการติดตาม</button>
                    <button type="button" class="btn btn-secondary btn-lg" id="btnNoAnswer" @if ($kind === 'retry') hidden @endif>ติดต่อ รพ.ปลายทางไม่ได้ — นัดติดต่อซ้ำ</button>
                    <a class="btn btn-secondary" href="{{ route('er-refers.index') }}">กลับรายการ</a>
                </div></div>
            </form>
        @endif
    </div>

    @unless ($isDone)
        <script>
            (function () {
                var form = document.getElementById('callForm');
                if (!form) return;
                var $ = function (id) { return document.getElementById(id); };
                var isMil = form.dataset.military === '1', seq = parseInt(form.dataset.seq, 10) || 1;
                var kindInput = $('kindInput'), fsFollow = $('fsFollow'), fsRetry = $('fsRetry');
                var btnSave = $('btnSave'), btnNo = $('btnNoAnswer');

                function setMode(mode) {
                    kindInput.value = mode;
                    var retry = mode === 'retry';
                    fsFollow.disabled = retry; fsFollow.classList.toggle('hide', retry);
                    fsRetry.disabled = !retry; fsRetry.classList.toggle('hide', !retry);
                    btnSave.hidden = retry; btnNo.hidden = retry;
                    if (retry) { $('r-dt').focus(); } else { update(); }
                }
                btnNo.addEventListener('click', function () { setMode('retry'); });
                $('reschedNo').addEventListener('click', function () { setMode('followup'); });

                function checked(name) { var c = form.querySelector('input[name="' + name + '"]:checked'); return c ? c.value : ''; }
                function show(id, on) { var el = $(id); if (el) el.classList.toggle('hide', !on); }
                function update() {
                    var out = checked('patient_outcome');
                    show('pstAdmit', out === 'admit');
                    show('pstDead', out === 'died');
                    show('pstUnk', out === 'unknown');
                    var recall = out === 'admit' || out === 'unknown';
                    show('recallBox', recall);
                    $('c-recalldt').disabled = !recall || fsFollow.disabled;
                    $('c-recalldt').required = recall;
                    $('recallLbl').innerHTML = (out === 'unknown' ? 'กำหนดติดตามซ้ำ (ยังไม่ทราบสถานะ)' : 'กำหนดติดตามซ้ำ (Admit)') + ' <span class="req">*</span>';
                    var need2 = isMil && seq === 1 && out === 'discharged';
                    show('mil2Box', need2);
                    var m2 = $('m2-dt'); if (m2) m2.disabled = !need2 || fsFollow.disabled;
                    var dc = $('pstDc');
                    show('pstDc', out === 'discharged');
                    dc.innerHTML = need2
                        ? '<b>จำหน่าย — บันทึกติดตามครั้งที่ 1 เสร็จสิ้น</b> ผู้ป่วยกำลังพลต้องติดตามครั้งที่ 2 ด้วย: เลือกวัน-เวลานัดด้านล่าง (เว้นว่างไว้นัดภายหลังได้) เคสจะอยู่ในสถานะ "รอติดตามครั้งที่ 2 (กำลังพล)" และยังไม่ส่งต่อเยี่ยมบ้านได้จนกว่าจะบันทึกครั้งที่ 2'
                        : '<b>จำหน่าย — ปิดการติดตามอัตโนมัติ</b> เมื่อบันทึก เคสนี้จะเปลี่ยนเป็น "ติดตามครบถ้วน"' + (isMil ? ' (กำลังพลครบ 2 ครั้ง)' : '') + ' และไม่มีการแจ้งเตือนติดตามอีก';
                    var safeOn = checked('transfer_safety') === 'incident';
                    show('safeBox', safeOn); $('c-safe').required = safeOn && !fsFollow.disabled;
                    var probOn = checked('problem_status') === 'has_problem';
                    show('probBox', probOn); $('c-prob').required = probOn && !fsFollow.disabled;
                }
                form.addEventListener('change', function (e) { if (!fsFollow.disabled) update(); });
                setMode(kindInput.value === 'retry' ? 'retry' : 'followup');
            })();
        </script>
    @endunless
</x-app-layout>
