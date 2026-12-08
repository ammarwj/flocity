<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Izin per-ANGGOTA, di atas izin per-role.
 *
 * Keputusan user 2026-12-08: role platform dipangkas jadi DUA
 * (`super_admin`, `admin`), dan super admin memberi permission ke admin
 * satu per satu — "admin untuk content" dan "admin untuk verifikasi"
 * adalah admin yang sama dengan permission berbeda, bukan role berbeda.
 * Ini juga yang akhirnya menjawab frasa "sesuai izin" di PRD §3.2 untuk
 * Admin dan Operator entitas (gap docs/erd.md §14).
 *
 * Bernomor 000049, SESUDAH `entity_members` (000042): FK ke tabel itu
 * tidak bisa dibuat sebelum tabelnya ada. Nomor awal 000023 (dekat
 * `permissions`) terlihat lebih rapi dan gagal di `migrate:fresh`.
 *
 * DUA tabel, bukan satu, karena CLAUDE.md: "role platform dan role
 * entitas adalah dua sumbu terpisah". Satu tabel `user_permissions`
 * dengan kolom scope akan membuat permission entitas bisa nyangkut ke
 * sumbu platform — persis kesalahan yang `role_permissions.role_scope`
 * dipasang untuk mencegah.
 *
 * Kolom `effect` ('grant'|'deny'), bukan sekadar baris = grant:
 * tanpa 'deny', satu-satunya cara mencabut satu permission dari seorang
 * admin adalah membuat role baru untuknya — dan itu mengembalikan
 * ledakan role yang justru sedang dihapus. Presedens penyelesaiannya
 * ditegakkan di satu tempat (PermissionResolver): deny > grant > role.
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         * Sumbu PLATFORM. Dilekatkan ke `users` langsung karena
         * keanggotaan platform memang `users.platform_role_id` —
         * tidak ada tabel perantara seperti di sumbu entitas.
         */
        Schema::create('user_platform_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->string('effect')->default('grant');

            // Audit: §11.2 mewajibkan perubahan role tercatat beserta
            // AKTOR-nya. nullOnDelete supaya menghapus akun pemberi tidak
            // ikut menghapus izin yang sudah diberikan.
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'permission_id']);
        });

        DB::statement(
            'ALTER TABLE user_platform_permissions ADD CONSTRAINT user_platform_permissions_effect_check '.
            "CHECK (effect IN ('grant','deny'))"
        );

        /*
         * Override hanya boleh menunjuk permission ber-scope 'platform'.
         * Tanpa trigger ini, `entity.gallery.manage` bisa diberikan di
         * sumbu platform dan resolver akan menghormatinya — kebocoran
         * antar-sumbu yang tidak akan terlihat sampai ada yang memakainya.
         * CHECK biasa tidak bisa, ia tidak boleh membaca tabel lain.
         */
        /*
         * CREATE OR REPLACE, bukan CREATE. `migrate:fresh` hanya men-drop
         * TABEL — function dan type buatan sendiri tetap hidup, jadi
         * `CREATE` telanjang gagal di `fresh` kedua dengan "function
         * already exists". Terbukti dengan menjalankan `fresh` dua kali.
         */
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION assert_permission_scope() RETURNS trigger AS $$
            DECLARE
                actual TEXT;
            BEGIN
                SELECT scope INTO actual FROM permissions WHERE id = NEW.permission_id;

                IF actual IS DISTINCT FROM TG_ARGV[0] THEN
                    RAISE EXCEPTION
                        'permission % ber-scope %, tidak boleh dipakai di %',
                        NEW.permission_id, actual, TG_TABLE_NAME;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER user_platform_permissions_scope
                BEFORE INSERT OR UPDATE ON user_platform_permissions
                FOR EACH ROW EXECUTE FUNCTION assert_permission_scope('platform');
        SQL);

        /*
         * Sumbu ENTITAS. Menunjuk `entity_members`, bukan (user, entity):
         * izin per-anggota ikut mati bersama keanggotaannya. Mencabut
         * seseorang dari entitas lalu memasukkannya lagi TIDAK
         * menghidupkan kembali izin lamanya — itu yang kita mau.
         */
        Schema::create('entity_member_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_member_id')->constrained('entity_members')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->string('effect')->default('grant');
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestampsTz();

            $table->unique(['entity_member_id', 'permission_id']);
        });

        DB::statement(
            'ALTER TABLE entity_member_permissions ADD CONSTRAINT entity_member_permissions_effect_check '.
            "CHECK (effect IN ('grant','deny'))"
        );

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER entity_member_permissions_scope
                BEFORE INSERT OR UPDATE ON entity_member_permissions
                FOR EACH ROW EXECUTE FUNCTION assert_permission_scope('entity');
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_member_permissions');
        Schema::dropIfExists('user_platform_permissions');

        // Function ikut turun; trigger sudah hilang bersama tabelnya.
        DB::unprepared('DROP FUNCTION IF EXISTS assert_permission_scope()');
    }
};
