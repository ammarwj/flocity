<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * ERD §4 — provinces → regencies → districts → villages.
 *
 * Sumber data: paket laravolt/indonesia v0.46 (dirilis 2026-11-07, commit
 * 50f62eb8a5489b847c53cc0f2760ab6fbfd2b849, lisensi MIT), diambil lewat
 * `composer require` sementara di direktori terpisah (bukan di `api/`),
 * lalu hanya file CSV-nya yang dikopi ke
 * `database/seeders/data/regions/` — package itu sendiri TIDAK dipasang
 * sebagai dependency aplikasi (ia memaksa model & migration sendiri yang
 * bertentangan dengan ERD kita). Kode wilayah `code` yang dipakai adalah
 * kode Kemendagri bawaan dataset tersebut, dasar upsert idempotent.
 *
 * Ukuran data (lihat laporan): provinces.csv, regencies.csv, districts.csv,
 * villages/*.csv — total ~6.4MB, 83.762 baris desa/kelurahan. Di bawah
 * batas 20MB sehingga dicommit utuh sampai level desa, bukan dipotong ke
 * level kecamatan.
 *
 * WAJIB DB::table() + upsert chunked, TIDAK pakai Eloquent Model — data
 * desa besar (Eloquent jauh lebih lambat) dan menghindari dependency ke
 * Model yang sedang ditulis paralel oleh agent lain.
 */
class RegionSeeder extends Seeder
{
    private const DATA_PATH = __DIR__.'/data/regions';

    private const CHUNK_SIZE = 1000;

    public function run(): void
    {
        $this->seedProvinces();
        $this->seedRegencies();
        $this->seedDistricts();
        $this->seedVillages();
    }

    private function seedProvinces(): void
    {
        $now = now();
        $rows = [];

        foreach ($this->readCsv(self::DATA_PATH.'/provinces.csv') as $row) {
            // code,name,latitude,longitude
            [$code, $name] = $row;

            $rows[] = [
                'code' => $code,
                'name' => $this->titleCase($name),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsertChunked('provinces', $rows, ['code']);
    }

    private function seedRegencies(): void
    {
        $now = now();
        $provinceIds = DB::table('provinces')->pluck('id', 'code');
        $rows = [];

        foreach ($this->readCsv(self::DATA_PATH.'/regencies.csv') as $row) {
            // code,province_code,name,latitude,longitude
            [$code, $provinceCode, $name] = $row;

            if (! isset($provinceIds[$provinceCode])) {
                continue;
            }

            $rows[] = [
                'code' => $code,
                'name' => $this->titleCase($name),
                'province_id' => $provinceIds[$provinceCode],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsertChunked('regencies', $rows, ['code']);
    }

    private function seedDistricts(): void
    {
        $now = now();
        $regencyIds = DB::table('regencies')->pluck('id', 'code');
        $rows = [];

        foreach ($this->readCsv(self::DATA_PATH.'/districts.csv') as $row) {
            // code,regency_code,name,latitude,longitude
            [$code, $regencyCode, $name] = $row;

            if (! isset($regencyIds[$regencyCode])) {
                continue;
            }

            $rows[] = [
                'code' => $code,
                'name' => $this->titleCase($name),
                'regency_id' => $regencyIds[$regencyCode],
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($rows) >= self::CHUNK_SIZE) {
                $this->upsertChunked('districts', $rows, ['code']);
                $rows = [];
            }
        }

        $this->upsertChunked('districts', $rows, ['code']);
    }

    private function seedVillages(): void
    {
        $now = now();
        $districtIds = DB::table('districts')->pluck('id', 'code');
        $files = glob(self::DATA_PATH.'/villages/*.csv');
        sort($files);

        foreach ($files as $file) {
            $rows = [];

            foreach ($this->readCsv($file) as $row) {
                // code,district_code,name,latitude,longitude,postal_code
                [$code, $districtCode, $name] = $row;

                if (! isset($districtIds[$districtCode])) {
                    continue;
                }

                $rows[] = [
                    'code' => $code,
                    'name' => $this->titleCase($name),
                    'district_id' => $districtIds[$districtCode],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($rows) >= self::CHUNK_SIZE) {
                    $this->upsertChunked('villages', $rows, ['code']);
                    $rows = [];
                }
            }

            $this->upsertChunked('villages', $rows, ['code']);
        }
    }

    /**
     * @return iterable<int, array<int, string>>
     */
    private function readCsv(string $path): iterable
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new \RuntimeException("Tidak dapat membuka file data wilayah: {$path}");
        }

        while (($row = fgetcsv($handle)) !== false) {
            yield $row;
        }

        fclose($handle);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $uniqueBy
     */
    private function upsertChunked(string $table, array $rows, array $uniqueBy): void
    {
        if ($rows === []) {
            return;
        }

        $columns = array_keys($rows[0]);
        $updateColumns = array_values(array_diff($columns, $uniqueBy, ['created_at']));

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table($table)->upsert($chunk, $uniqueBy, $updateColumns);
        }
    }

    private function titleCase(string $name): string
    {
        return mb_convert_case(mb_strtolower(trim($name)), MB_CASE_TITLE, 'UTF-8');
    }
}
