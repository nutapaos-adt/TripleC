<x-guest-layout>
    <x-slot name="heading">ลงทะเบียนใช้งาน</x-slot>
    <x-slot name="sub">สร้างบัญชีสำหรับบุคลากรของหน่วยงาน</x-slot>

    <form method="POST" action="{{ route('register') }}" class="auth-form">
        @csrf

        <!-- Name -->
        <div class="auth-field">
            <label for="name">ชื่อ-นามสกุล</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="name" @class(['is-invalid' => $errors->has('name')])>
            @error('name') <ul class="auth-field-err"><li>{{ $message }}</li></ul> @enderror
        </div>

        <!-- Ward -->
        <div class="auth-field">
            <label for="ward_id">หน่วยงาน</label>
            <select id="ward_id" name="ward_id" required>
                <option value="" disabled selected>-- เลือกหน่วยงาน --</option>
                @foreach ($wards as $ward)
                    <option value="{{ $ward->id }}" @selected(old('ward_id') == $ward->id)>{{ $ward->name }}</option>
                @endforeach
            </select>
            @error('ward_id') <ul class="auth-field-err"><li>{{ $message }}</li></ul> @enderror
        </div>

        <!-- Email Address -->
        <div class="auth-field">
            <label for="email">อีเมล</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" @class(['is-invalid' => $errors->has('email')])>
            @error('email') <ul class="auth-field-err"><li>{{ $message }}</li></ul> @enderror
        </div>

        <!-- Password -->
        <div class="auth-field">
            <label for="password">รหัสผ่าน</label>
            <input id="password" type="password" name="password" required autocomplete="new-password" @class(['is-invalid' => $errors->has('password')])>
            @error('password') <ul class="auth-field-err"><li>{{ $message }}</li></ul> @enderror
        </div>

        <!-- Confirm Password -->
        <div class="auth-field">
            <label for="password_confirmation">ยืนยันรหัสผ่าน</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" @class(['is-invalid' => $errors->has('password_confirmation')])>
            @error('password_confirmation') <ul class="auth-field-err"><li>{{ $message }}</li></ul> @enderror
        </div>

        <button type="submit" class="auth-btn">ลงทะเบียน</button>

        <p class="auth-alt">
            มีบัญชีอยู่แล้ว?
            <a href="{{ route('login') }}">เข้าสู่ระบบ</a>
        </p>
    </form>
</x-guest-layout>
