<x-guest-layout>
    <x-slot name="heading">เข้าสู่ระบบ</x-slot>
    <x-slot name="sub">ใช้อีเมลที่ลงทะเบียนไว้กับทีมเยี่ยมบ้าน</x-slot>

    @if (session('status'))
        <div class="auth-ok" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="auth-form" id="loginForm">
        @csrf

        @if ($errors->any())
            <div class="auth-alert" role="alert">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5M12 16h.01"/></svg>
                <span>{{ $errors->first('email') ?: $errors->first() }}</span>
            </div>
        @endif

        <!-- Email Address -->
        <div class="auth-field">
            <label for="email">อีเมล</label>
            <div class="auth-control">
                <svg class="lead-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="name@hospital.example" @class(['is-invalid' => $errors->has('email')])>
            </div>
        </div>

        <!-- Password -->
        <div class="auth-field">
            <label for="password">รหัสผ่าน</label>
            <div class="auth-control">
                <svg class="lead-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                <input id="password" type="password" name="password" required autocomplete="current-password" class="has-toggle">
                <button type="button" class="auth-eye" id="togglePassword" aria-label="แสดงรหัสผ่าน" aria-pressed="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
            </div>
        </div>

        <!-- Remember Me -->
        <div class="auth-row">
            <label for="remember_me" class="auth-check">
                <input id="remember_me" type="checkbox" name="remember">
                จดจำการเข้าสู่ระบบ
            </label>
            @if (Route::has('password.request'))
                <a class="auth-link" href="{{ route('password.request') }}">ลืมรหัสผ่าน?</a>
            @endif
        </div>

        <button type="submit" class="auth-btn" id="loginSubmit">เข้าสู่ระบบ</button>

        @if (Route::has('register'))
            <p class="auth-alt">
                ยังไม่มีบัญชีใช่ไหม?
                <a href="{{ route('register') }}">ลงทะเบียนที่นี่</a>
            </p>
        @endif
    </form>

    <script>
        (function () {
            var pw = document.getElementById('password');
            var eye = document.getElementById('togglePassword');
            var form = document.getElementById('loginForm');
            var submit = document.getElementById('loginSubmit');
            eye.addEventListener('click', function () {
                var show = pw.type === 'password';
                pw.type = show ? 'text' : 'password';
                eye.setAttribute('aria-pressed', show ? 'true' : 'false');
                eye.setAttribute('aria-label', show ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน');
            });
            // กันกดซ้ำ: ปุ่มเปลี่ยนเป็นกำลังเข้าสู่ระบบหลังส่งฟอร์ม
            form.addEventListener('submit', function () {
                submit.disabled = true;
                submit.textContent = 'กำลังเข้าสู่ระบบ…';
            });
        })();
    </script>
</x-guest-layout>
