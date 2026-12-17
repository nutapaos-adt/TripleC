<?php

namespace App\Http\Controllers;

use App\Services\HealthFacilityFinder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HealthFacilityController extends Controller
{
    /** ค้นหาสถานพยาบาลปลายทางของการส่งต่อ (ชื่อ/ตำบล/อำเภอ) — คืน JSON ให้ช่องค้นหาในหน้าตัดสินใจ */
    public function search(Request $request, HealthFacilityFinder $finder): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'province' => ['nullable', 'string', 'max:60'],
        ]);

        return response()->json([
            'results' => $finder->search($data['q'], $data['province'] ?? null)->map(fn ($f) => [
                'code' => $f->code,
                'name' => $f->name,
                'kind' => $f->kindLabel(),
                'place' => $f->placeLabel(),
                'phone' => $f->phone,
            ])->values(),
        ]);
    }
}
