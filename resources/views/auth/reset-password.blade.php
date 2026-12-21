<x-guest-layout>
    <x-slot name="heading">ตั้งรหัสผ่านใหม่</x-slot>
    <x-slot name="sub">กรอกรหัสผ่านใหม่ที่ต้องการใช้</x-slot>

    <form method="POST" action="{{ route('password.store') }}" class="auth-form">
        @csrf

        <!-- Password Reset Token -->
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div class="auth-field">
            <label for="email">อีเมล</label>
            <input id="email" type="email" name="email" value="{{ old('email', $request->email) }}" required autofocus autocomplete="username" @class(['is-invalid' => $errors->has('email')])>
            @error('email') <ul class="auth-field-err"><li>{{ $message }}</li></ul> @enderror
        </div>

        <div class="auth-field">
            <label for="password">รหัสผ่านใหม่</label>
            <input id="password" type="password" name="password" required autocomplete="new-password" @class(['is-invalid' => $errors->has('password')])>
            @error('password') <ul class="auth-field-err"><li>{{ $message }}</li></ul> @enderror
        </div>

        <div class="auth-field">
            <label for="password_confirmation">ยืนยันรหัสผ่านใหม่</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" @class(['is-invalid' => $errors->has('password_confirmation')])>
            @error('password_confirmation') <ul class="auth-field-err"><li>{{ $message }}</li></ul> @enderror
        </div>

        <button type="submit" class="auth-btn">ตั้งรหัสผ่านใหม่</button>
    </form>
</x-guest-layout>
