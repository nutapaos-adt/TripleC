<x-app-layout>
    <x-slot name="header">แก้ไขข้อมูล — {{ $referral->patient->name }} (HN {{ $referral->patient->hn }})</x-slot>

    <div class="page-head">
        <h1 class="h1">แก้ไขข้อมูลใบส่งต่อ</h1>
        <p class="sub">
            {{ $referral->patient->name }} (HN {{ $referral->patient->hn }}) —
            @if ($referral->isConfirmed())
                ยืนยันแผนการดูแลแล้ว ทีมเยี่ยมบ้านและแอดมินแก้ไขข้อมูลได้
            @else
                หอผู้ป่วยแก้ไขได้จนกว่าทีมเยี่ยมบ้านจะยืนยันแผนการดูแล
            @endif
        </p>
    </div>

    @if ($referral->isConfirmed())
        <div class="banner" style="background:var(--color-warning-tint);border-color:var(--color-warning);">
            <div class="banner-text">
                <p class="h3" style="color:var(--color-warning);">เคสนี้ยืนยันแผนแล้ว — การแก้ไขจะถูกบันทึกประวัติ</p>
                <p>ระบบจะเก็บว่าใครแก้อะไรจากอะไรเป็นอะไร · เปลี่ยน <strong>เขต</strong> = ระบบเปลี่ยนวิธีติดตามของนัดที่ยังไม่ได้เยี่ยมให้ตรงเขตใหม่ (ในเขต=เยี่ยมบ้าน, นอกเขต=โทร) · เปลี่ยน <strong>ประเภทเคส/กลุ่มความรุนแรง</strong> = ไม่ปรับกำหนดนัดที่สร้างไว้แล้ว (เลื่อนวันนัดเองได้ที่หน้าใบส่งต่อ) · HN แก้ไม่ได้</p>
            </div>
        </div>
    @endif

    @if ($errors->any())
        <div class="banner" style="background:var(--color-risk-tint);border-color:var(--color-risk);">
            <div class="banner-text">
                <p class="h3" style="color:var(--color-risk);">กรุณาตรวจสอบข้อมูลต่อไปนี้</p>
                <ul style="margin:4px 0 0;padding-left:18px;color:var(--color-risk);">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-body" style="padding-top:var(--space-5);">
            <form method="POST" action="{{ route('referrals.update', $referral) }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                @include('referrals._form-fields')

                <div class="btn-row">
                    <button type="submit" class="btn btn-primary">บันทึกการแก้ไข</button>
                    <a href="{{ route('referrals.show', $referral) }}" class="btn btn-secondary">ยกเลิก</a>
                </div>
            </form>
        </div>
    </div>

    @include('referrals._form-scripts')
</x-app-layout>
