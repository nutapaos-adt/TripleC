{{-- สรุปข้อผิดพลาด validation/กติกาธุรกิจทั้งหมดของหน้า (ทุกฟิลด์) --}}
@if ($errors->any())
    <div class="er-errbox" role="alert">
        <b>บันทึกไม่สำเร็จ — กรุณาตรวจสอบรายการต่อไปนี้</b>
        <ul>
            @foreach (array_unique($errors->all()) as $erMessage)
                <li>{{ $erMessage }}</li>
            @endforeach
        </ul>
    </div>
@endif
