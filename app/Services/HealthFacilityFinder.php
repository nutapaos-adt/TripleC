<?php

namespace App\Services;

use App\Models\HealthFacility;
use App\Models\Patient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * หาสถานพยาบาลปลายทางของการ "ส่งต่อ" จากที่อยู่ผู้ป่วย — จับคู่จากทะเบียนจริง (ตำบล/อำเภอ/จังหวัด) ไม่ใช้ AI เดา
 * (AI อาจแต่งชื่อ/ที่ตั้งสถานพยาบาลขึ้นเอง และการส่งที่อยู่ผู้ป่วยออกไปให้ AI เป็นข้อมูลส่วนบุคคล)
 * พยาบาลเป็นคนเลือกและยืนยันเสมอ
 */
class HealthFacilityFinder
{
    public const CSV_PATH = 'database/data/health_facilities_r3.csv';

    /** ตัดคำนำหน้าชื่อสถานที่ ("ต.", "ตำบล", "อ.", "อำเภอ", "จ.", "จังหวัด", "แขวง", "เขต") และช่องว่างออก เพื่อเทียบชื่อ */
    public function normalize(?string $name): string
    {
        $name = trim((string) $name);
        $name = preg_replace('/^(ตำบล|อำเภอ|จังหวัด|แขวง|เขต|ต\.|อ\.|จ\.)\s*/u', '', $name);

        return preg_replace('/\s+/u', '', (string) $name);
    }

    /**
     * ที่อยู่ที่ใช้หาสถานพยาบาล: ที่อยู่จริงที่ทีมพบ (ถ้ามี) ก่อนที่อยู่ตามทะเบียน
     *
     * @return array{sub_district: string, district: string, province: string, label: string}
     */
    public function addressOf(Patient $patient): array
    {
        $useActual = Patient::actualAddressSupported() && filled($patient->actual_sub_district);

        $sub = $this->normalize($useActual ? $patient->actual_sub_district : $patient->sub_district);
        $district = $this->normalize($useActual ? $patient->actual_district : $patient->district);
        $province = $this->normalize($useActual ? $patient->actual_province : $patient->province);

        return [
            'sub_district' => $sub,
            'district' => $district,
            'province' => $province,
            'label' => trim(collect([
                $sub !== '' ? 'ต.'.$sub : null,
                $district !== '' ? 'อ.'.$district : null,
                $province !== '' ? 'จ.'.$province : null,
            ])->filter()->implode(' ')),
        ];
    }

    /**
     * สถานพยาบาลที่เสนอให้เลือก: (1) ในตำบลเดียวกับผู้ป่วย (2) โรงพยาบาลอื่นในอำเภอเดียวกัน
     *
     * @return array{label: string, local: Collection, district: Collection}
     */
    public function suggestionsFor(Patient $patient): array
    {
        $addr = $this->addressOf($patient);
        $empty = collect();

        if (! HealthFacility::supported() || $addr['sub_district'] === '' || $addr['province'] === '') {
            return ['label' => $addr['label'], 'local' => $empty, 'district' => $empty];
        }

        $this->importIfEmpty();

        $inProvince = HealthFacility::query()->where('province', $addr['province'])->get();

        $sameDistrict = $inProvince->filter(fn (HealthFacility $f) => $this->districtMatches($f, $addr['district'], $addr['province']));
        $local = $sameDistrict
            ->filter(fn (HealthFacility $f) => $this->normalize($f->sub_district) === $addr['sub_district'])
            ->sortBy([['kind', 'desc'], ['name', 'asc']]) // รพ.สต./หน่วยปฐมภูมิก่อน แล้วค่อยโรงพยาบาล
            ->values();
        $district = $sameDistrict
            ->where('kind', HealthFacility::KIND_HOSPITAL)
            ->filter(fn (HealthFacility $f) => in_array($f->type, ['โรงพยาบาลชุมชน', 'โรงพยาบาลทั่วไป', 'โรงพยาบาลศูนย์'], true)) // ไม่เสนอ รพ.เฉพาะทาง/ศูนย์วิชาการ (ยังค้นหาเองได้)
            ->reject(fn (HealthFacility $f) => $local->contains('id', $f->id))
            ->sortBy('name')
            ->values();

        // ตำบลที่กรอกอำเภอไม่ตรงทะเบียน (เช่น พิมพ์ผิด) — ลองเทียบแค่ตำบล+จังหวัดอีกครั้ง
        if ($local->isEmpty() && $addr['district'] !== '') {
            $local = $inProvince
                ->filter(fn (HealthFacility $f) => $this->normalize($f->sub_district) === $addr['sub_district'])
                ->sortBy('name')
                ->values();
        }

        return ['label' => $addr['label'], 'local' => $local, 'district' => $district];
    }

    /** ค้นหาตามชื่อ/ตำบล/อำเภอ — รองรับพิมพ์ย่อ "รพ.สต." และ "รพ." */
    public function search(string $q, ?string $province = null, int $limit = 20): Collection
    {
        $q = trim($q);
        if ($q === '' || ! HealthFacility::supported()) {
            return collect();
        }

        $this->importIfEmpty();

        $term = str_replace(['รพ.สต.', 'รพสต.', 'รพ.สต', 'รพ.'], ['โรงพยาบาลส่งเสริมสุขภาพตำบล', 'โรงพยาบาลส่งเสริมสุขภาพตำบล', 'โรงพยาบาลส่งเสริมสุขภาพตำบล', 'โรงพยาบาล'], $q);
        $term = preg_replace('/\s+/u', ' ', $term);
        $like = '%'.addcslashes($term, '%_\\').'%';
        $likeCompact = '%'.addcslashes(str_replace(' ', '', $term), '%_\\').'%';

        return HealthFacility::query()
            ->when($province, fn ($query) => $query->where('province', $this->normalize($province)))
            ->where(function ($query) use ($like, $likeCompact) {
                $query->where('name', 'like', $like)
                    ->orWhere('name', 'like', $likeCompact)
                    ->orWhere('sub_district', 'like', $likeCompact)
                    ->orWhere('district', 'like', $likeCompact);
            })
            ->orderByRaw("CASE kind WHEN 'hospital' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /** "เมือง" ในที่อยู่ผู้ป่วยมักไม่มีชื่อจังหวัดต่อท้าย ("เมือง" = "เมืองนครสวรรค์") */
    protected function districtMatches(HealthFacility $f, string $district, string $province): bool
    {
        if ($district === '') {
            return true;
        }

        $fd = $this->normalize($f->district);

        return $fd === $district
            || ($district === 'เมือง' && $fd === 'เมือง'.$province)
            || ($fd === 'เมือง' && $district === 'เมือง'.$province);
    }

    /** ตารางว่าง = นำเข้ารายชื่อจากไฟล์ที่มากับแอปครั้งเดียว (production ไม่มี artisan จึงทำอัตโนมัติ) */
    public function importIfEmpty(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        if (HealthFacility::query()->exists()) {
            return;
        }

        $n = $this->importFromCsv();
        Log::info('นำเข้าทะเบียนสถานพยาบาล '.$n.' แห่งจากไฟล์ '.self::CSV_PATH);
    }

    /** นำเข้า/อัปเดต (upsert ตามรหัสหน่วยบริการ) — คืนจำนวนแถวที่อ่านได้ */
    public function importFromCsv(?string $path = null): int
    {
        $path ??= base_path(self::CSV_PATH);
        if (! is_readable($path)) {
            return 0;
        }

        $fh = fopen($path, 'r');
        $header = fgetcsv($fh);
        if ($header && isset($header[0])) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        }

        $rows = [];
        $phones = [];   // เบอร์จากไฟล์ (ถ้ามีคอลัมน์ phone) — เติมเฉพาะแห่งที่ยังไม่มีเบอร์ ไม่ทับเบอร์ที่ทีมกรอกไว้
        $count = 0;
        $now = now();
        while (($line = fgetcsv($fh)) !== false) {
            if (count($line) !== count($header)) {
                continue;
            }
            $r = array_combine($header, $line);
            $rows[] = [
                'code' => $r['code'],
                'name' => $r['name'],
                'kind' => $r['kind'],
                'type' => $r['type'] ?: null,
                'level' => $r['level'] ?: null,
                'affiliation' => $r['affiliation'] ?: null,
                'province' => $r['province'],
                'district' => $r['district'] ?: null,
                'sub_district' => $r['sub_district'] ?: null,
                'address' => $r['address'] ?: null,
                'postcode' => $r['postcode'] ?: null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $count++;
            if (filled($r['phone'] ?? null)) {
                $phones[$r['code']] = trim($r['phone']);
            }

            if (count($rows) === 200) {
                HealthFacility::upsert($rows, ['code'], ['name', 'kind', 'type', 'level', 'affiliation', 'province', 'district', 'sub_district', 'address', 'postcode', 'updated_at']);
                $rows = [];
            }
        }
        fclose($fh);

        if ($rows) {
            HealthFacility::upsert($rows, ['code'], ['name', 'kind', 'type', 'level', 'affiliation', 'province', 'district', 'sub_district', 'address', 'postcode', 'updated_at']);
        }

        foreach ($phones as $code => $phone) {
            HealthFacility::query()->where('code', $code)->whereNull('phone')->update(['phone' => $phone]);
        }

        return $count;
    }
}
