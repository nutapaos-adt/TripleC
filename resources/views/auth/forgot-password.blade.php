<x-guest-layout>
    <x-slot name="heading">ลืมรหัสผ่าน</x-slot>
    <x-slot name="sub">กรอกอีเมลที่ลงทะเบียนไว้ ระบบจะส่งลิงก์สำหรับตั้งรหัสผ่านใหม่ไปให้</x-slot>

    @if (session('status'))
        <div class="auth-ok" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="auth-form">
        @csrf

        <div class="auth-field">
            <label for="email">อีเมล</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus @class(['is-invalid' => $errors->has('email')])>
            @error('email') <ul class="auth-field-err"><li>{{ $message }}</li></ul> @enderror
        </div>

        <button type="submit" class="auth-btn">ส่งลิงก์ตั้งรหัสผ่านใหม่</button>

        <p class="auth-alt"><a href="{{ route('login') }}">กลับไปหน้าเข้าสู่ระบบ</a></p>
    </form>
</x-guest-layout>
