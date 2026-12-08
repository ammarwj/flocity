<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateRegionNameRequest;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Illuminate\Database\Eloquent\Model;

/**
 * Ubah nama wilayah by code, TANPA kemampuan hapus (tidak ada route
 * DELETE sama sekali — CLAUDE.md tugas #10). Satu controller
 * digeneralisasi untuk keempat level lewat `{level}/{code}`, level
 * di-whitelist eksplisit supaya tidak bisa menunjuk tabel sembarangan.
 */
class RegionController extends Controller
{
    /**
     * @var array<string, class-string>
     */
    private const LEVEL_MODELS = [
        'provinces' => Province::class,
        'regencies' => Regency::class,
        'districts' => District::class,
        'villages' => Village::class,
    ];

    public function updateName(UpdateRegionNameRequest $request, string $level, string $code)
    {
        if (! $request->user()?->hasPlatformPermission('regions.manage')) {
            abort(403, 'Tidak berhak mengelola data wilayah.');
        }

        if (! array_key_exists($level, self::LEVEL_MODELS)) {
            abort(404, 'Jenjang wilayah tidak dikenal.');
        }

        $model = self::LEVEL_MODELS[$level];
        /** @var Model|null $region */
        $region = $model::where('code', $code)->first();

        if (! $region) {
            abort(404, 'Data wilayah tidak ditemukan.');
        }

        $region->update(['name' => $request->string('name')->toString()]);

        return response()->json(['data' => [
            'code' => $region->code,
            'name' => $region->name,
        ]]);
    }
}
