<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * โมดูล "ติดตามผู้ป่วย Refer out" ใช้ได้เฉพาะแอดมิน และ ward_staff ที่ผูกกับ ward "ห้องฉุกเฉิน"
 * (ward_staff หอผู้ป่วยอื่น/ทีมเยี่ยมบ้าน = 403) — ใช้กับ route เป็นชื่อคลาส:
 * ->middleware(\App\Http\Middleware\EnsureCanUseErRefer::class)
 */
class EnsureCanUseErRefer
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->canUseErRefer()) {
            abort(403, 'เมนูติดตาม Refer out ใช้ได้เฉพาะผู้ใช้หน่วยห้องฉุกเฉินและผู้ดูแลระบบ');
        }

        return $next($request);
    }
}
