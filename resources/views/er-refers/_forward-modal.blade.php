{{-- modal ยืนยัน "ส่งต่อเยี่ยมบ้าน" (POST er-refers.forward) — แสดงเฉพาะเมื่อ canForwardToHomeVisit(); ต้องส่ง $case --}}
@if ($case->canForwardToHomeVisit())
    @php
        $hvLast = $case->latestFollowup();
        $hvResult = null;
        if ($hvLast) {
            $hvResult = $hvLast->outcomeLabel().' — ติดตามครั้งที่ '.$hvLast->sequence.' เมื่อ '.\App\Support\ThaiDate::dateTime($hvLast->called_at).' น.'
                .($hvLast->caller_name ? ' โดย '.$hvLast->caller_name : '')
                .($hvLast->treatment_received ? ' · '.$hvLast->treatment_received : '');
        }
        $hvRows = [
            ['ชื่อ-สกุล', $case->patient_name],
            ['HN', $case->hn],
            ['Dx', $hvLast?->post_diagnosis ?: $case->diagnosis],
            ['ที่อยู่ (ตำบล)', $case->areaText().' — ในเขต'],
            ['แหล่งที่มาของเคส', 'ห้องฉุกเฉิน (ER) — กำหนดให้อัตโนมัติ'],
            ['ผลการติดตามของ ER', $hvResult],
        ];
    @endphp
    <div class="modal hide er-modal" id="hv-modal-{{ $case->id }}" role="dialog" aria-modal="true" aria-labelledby="hv-title-{{ $case->id }}">
        <div class="modal-back" data-er-close></div>
        <div class="modal-box">
            <h2 class="h2" id="hv-title-{{ $case->id }}">ยืนยันการส่งต่อเยี่ยมบ้าน</h2>
            @include('er-refers._kv', ['rows' => $hvRows])
            <div class="note info"><b>เคสจะเข้าสู่สถานะรอตรวจสอบของทีมเยี่ยมบ้าน</b> — พยาบาลทีมเยี่ยมบ้านเป็นผู้ยืนยันแผนดูแล ยังไม่มีการนัดเยี่ยมจนกว่าทีมเยี่ยมบ้านจะยืนยัน</div>
            <form method="POST" action="{{ route('er-refers.forward', $case->id) }}" class="btn-row" style="margin-top:var(--space-4);">
                @csrf
                <button type="submit" class="btn btn-hv btn-lg" data-er-focus>ยืนยันส่งต่อ</button>
                <button type="button" class="btn btn-secondary btn-lg" data-er-close>ยกเลิก</button>
            </form>
        </div>
    </div>
    @once
        <script>
            (function () {
                var opener = null;
                function openModal(id) {
                    var m = document.getElementById(id);
                    if (!m) return;
                    opener = document.activeElement;
                    m.classList.remove('hide');
                    var f = m.querySelector('[data-er-focus]');
                    if (f) f.focus();
                }
                function closeModals() {
                    var open = document.querySelectorAll('.er-modal:not(.hide)');
                    if (!open.length) return;
                    open.forEach(function (m) { m.classList.add('hide'); });
                    if (opener && document.contains(opener) && opener.focus) opener.focus();
                }
                document.addEventListener('click', function (e) {
                    var o = e.target.closest('[data-er-open]');
                    if (o) { e.preventDefault(); openModal(o.getAttribute('data-er-open')); return; }
                    if (e.target.closest('[data-er-close]')) { e.preventDefault(); closeModals(); }
                });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModals(); });
            })();
        </script>
    @endonce
@endif
