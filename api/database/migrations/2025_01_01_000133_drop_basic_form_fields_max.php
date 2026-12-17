<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Phase 4 Tahap 5, keputusan user 2026-12-17 (§0.0g): formulir adalah
     * fitur berbayar dan paket Basic TIDAK mendapatkannya. Basic tidak
     * punya `custom_forms`, jadi batas `form_fields_max = 5` yang ikut
     * ter-seed di Tahap 1 tidak pernah terbaca siapa pun: entitas Basic
     * berhenti lebih dulu di gate `custom_forms` dengan
     * `403 {feature: "custom_forms", limit: 0}`.
     *
     * Angka yang tidak pernah terbaca lebih buruk daripada tidak ada:
     * admin yang membuka dashboard paket melihat "5 isian" pada Basic dan
     * menyimpulkan Basic boleh punya formulir. Sama persis dengan alasan
     * `entity.forms.submissions.delete` dibuang di migration
     * `…_000100_drop_form_submissions_delete_permission` — lihat §0.0f.
     *
     * `PlanSeeder` hanya `upsert` dan tidak pernah MENGHAPUS baris
     * `plan_features`, jadi membuangnya dari seeder (sudah dilakukan)
     * tidak membersihkan database yang terlanjur ter-seed. Production
     * belum pernah ter-seed; development sudah.
     */
    public function up(): void
    {
        DB::table('plan_features')
            ->whereIn('plan_id', fn ($q) => $q->from('plans')->select('id')->where('slug', 'basic'))
            ->whereIn('feature_id', fn ($q) => $q->from('features')->select('id')->where('key', 'form_fields_max'))
            ->delete();
    }

    public function down(): void
    {
        $planId = DB::table('plans')->where('slug', 'basic')->value('id');
        $featureId = DB::table('features')->where('key', 'form_fields_max')->value('id');

        // Database yang belum pernah di-seed tidak punya keduanya; rollback
        // di sana tidak perlu menulis apa pun (dan FK-nya akan menolak).
        if ($planId === null || $featureId === null) {
            return;
        }

        DB::table('plan_features')->upsert([[
            'plan_id' => $planId,
            'feature_id' => $featureId,
            'value' => 5,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['plan_id', 'feature_id'], ['value', 'enabled', 'updated_at']);
    }
};
