<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateRegionNameRequest;
use App\Http\Resources\Admin\AdminRegionResource;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use App\Support\QueryParam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Daftar (berhalaman, bisa dicari) dan ubah nama wilayah, TANPA kemampuan hapus (tidak ada route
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

    /**
     * Relasi yang dimuat per jenjang, untuk rantai induk di
     * `AdminRegionResource` (tanpa ini: N+1 per baris).
     *
     * @var array<string, list<string>>
     */
    private const LEVEL_WITH = [
        'provinces' => [],
        'regencies' => ['province'],
        'districts' => ['regency.province'],
        'villages' => ['district.regency.province'],
    ];

    /**
     * Filter induk yang berlaku per jenjang: param query → [model induk,
     * jalur relasi dari jenjang itu]. Param yang tidak berlaku untuk
     * jenjangnya diabaikan (`?district=` di daftar provinsi tidak berarti apa-apa).
     *
     * @var array<string, array<string, array{0: class-string, 1: string}>>
     */
    private const LEVEL_PARENTS = [
        'provinces' => [],
        'regencies' => [
            'province' => [Province::class, 'province'],
        ],
        'districts' => [
            'province' => [Province::class, 'regency.province'],
            'regency' => [Regency::class, 'regency'],
        ],
        'villages' => [
            'province' => [Province::class, 'district.regency.province'],
            'regency' => [Regency::class, 'district.regency'],
            'district' => [District::class, 'district'],
        ],
    ];

    private const PER_PAGE = 25;

    /**
     * GET /api/admin/regions/{level}?q=&province=&regency=&district=&page=
     *
     * Daftar satu jenjang, berhalaman, dengan rantai induk tiap baris.
     * `q` berisi angka saja (titik boleh) = awalan kode wilayah; selain
     * itu = potongan nama, tanpa membedakan huruf besar-kecil. Urut kode,
     * jadi wilayah satu induk berkumpul. Gate sama dengan ubah nama
     * (`regions.manage`): halaman ini adalah alat kelola, bukan pemilih
     * lokasi publik (itu `Api\RegionController`).
     *
     * `filters` menyertakan nama induk yang dipakai, supaya web tidak
     * perlu satu request tambahan per jenjang hanya untuk menuliskan
     * "Kabupaten Aceh Selatan" di atas daftar. Kode induk yang tidak ada = 404,
     * bukan daftar kosong: tautan yang salah harus terlihat salah.
     */
    public function index(Request $request, string $level)
    {
        if (! $request->user()?->hasPlatformPermission('regions.manage')) {
            abort(403, 'Tidak berhak mengelola data wilayah.');
        }

        /** @var class-string<Model> $model */
        $model = self::LEVEL_MODELS[$level];
        $query = $model::query()->with(self::LEVEL_WITH[$level]);

        $filters = [];
        foreach (self::LEVEL_PARENTS[$level] as $param => [$parentModel, $relation]) {
            $code = QueryParam::string($request, $param);
            if ($code === null) {
                continue;
            }

            /** @var Model|null $parent */
            $parent = $parentModel::where('code', $code)->first();
            if (! $parent) {
                abort(404, 'Data wilayah tidak ditemukan.');
            }

            $filters[$param] = ['code' => $parent->code, 'name' => $parent->name];
            $query->whereHas($relation, fn ($where) => $where->whereKey($parent->getKey()));
        }

        $q = QueryParam::string($request, 'q');
        if ($q !== null) {
            $q = mb_substr($q, 0, 100);
            if (preg_match('/^[0-9.]+$/', $q) === 1) {
                $query->where('code', 'like', addcslashes($q, '%_\\').'%');
            } else {
                $query->where('name', 'ilike', '%'.addcslashes($q, '%_\\').'%');
            }
        }

        return AdminRegionResource::collection(
            $query->orderBy('code')->paginate(self::PER_PAGE)->withQueryString()
        )->additional(['filters' => (object) $filters]);
    }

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
