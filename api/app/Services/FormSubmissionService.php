<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\EntityForm;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\User;
use App\Rules\NoNulByte;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * PENULIS dan PENGHAPUS TUNGGAL `form_submissions` (Phase 4 Tahap 5,
 * docs/phase4-progress.md §0.5, §0.0f). Tidak ada INSERT atau DELETE
 * atas tabel ini di tempat lain — `FormSubmissionSingleWriterTest`
 * memindai `api/app/` untuk memastikannya.
 *
 * Data di sini adalah data pribadi warga yang bukan pengguna sistem
 * (UU PDP). Tiga keputusan yang mengikat:
 *
 * 1. Validasi KETAT dan menolak, tidak memotong: key tak dikenal,
 *    NUL byte, tipe tak terduga, dan payload melebihi batas semuanya
 *    422 — pemotongan diam-diam membuat pengirim bisa menyembunyikan
 *    isi dari pembacanya.
 * 2. `ip_hash` adalah HMAC bergaram `APP_KEY`, bukan IP dan bukan
 *    SHA-256 polos (audit Phase 3: ruang IPv4 kecil, tabel pelangi
 *    membaliknya). Ia tidak pernah keluar di response mana pun.
 * 3. Penghapusan HARD DELETE + satu baris audit beraktor per kiriman,
 *    dan operasi massal GAGAL UTUH: satu ULID yang bukan milik
 *    formulir itu = nol baris terhapus. Soft delete pada permintaan
 *    penghapusan data pribadi berarti datanya masih ada.
 */
class FormSubmissionService
{
    /** Batas total `data` setelah di-encode, dalam byte. */
    public const MAX_DATA_BYTES = 16384;

    /** Batas jumlah kiriman per satu panggilan hapus massal. */
    public const MAX_BULK_DELETE = 100;

    public function __construct(
        private readonly ProfileEventService $events,
        private readonly FormSubmissionNotifier $notifier,
    ) {}

    /**
     * @param  Collection<int, FormField>  $fields  field yang TAMPIL (sudah dipotong batas paket)
     */
    public function submit(EntityForm $form, Collection $fields, mixed $data, ?string $ip): FormSubmission
    {
        $clean = $this->validate($fields, $data);

        $submission = new FormSubmission;
        $submission->forceFill([
            'form_id' => $form->id,
            // Redundan DENGAN SENGAJA (§0.5 poin 3): gerbang isolasi
            // membaca kolom ini tanpa join.
            'entity_id' => $form->entity_id,
            'data' => $clean,
            'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
            'submitted_at' => now(),
        ])->save();

        $this->recordAnalytics($form);
        $this->notifier->received($form);

        return $submission;
    }

    /**
     * Hitungan "Kiriman formulir" di dashboard analitik (keputusan user
     * 2026-12-17). Dua syarat mengikat:
     *
     * - Kegagalan pencatatan TIDAK PERNAH menggagalkan kiriman warga:
     *   kiriman sudah tersimpan, dan angka statistik tidak sepenting
     *   korespondensi seseorang. Dilaporkan ke log, ditelan di sini.
     *   `DB::transaction` membuat savepoint, supaya INSERT yang gagal
     *   tidak meracuni transaksi luar (PostgreSQL menolak perintah
     *   apa pun sesudah error dalam transaksi yang sama).
     * - Dicatat TANPA melihat paket: tersedianya angka itu di dashboard
     *   urusan pembaca (`EntityAnalyticsController`), bukan penulis.
     *   Entitas yang naik paket kemudian tetap punya riwayatnya.
     *
     * Penulisnya tetap `ProfileEventService` — tidak ada INSERT
     * `profile_events` di sini.
     */
    private function recordAnalytics(EntityForm $form): void
    {
        try {
            DB::transaction(fn () => $this->events->recordFormSubmit($form->entity));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  Collection<int, FormField>  $fields
     * @return array<string, array{label: string, type: string, value: string|array<int, string>}>
     */
    private function validate(Collection $fields, mixed $data): array
    {
        if (! is_array($data)) {
            throw ValidationException::withMessages(['data' => ['Isian formulir tidak valid.']]);
        }

        // Ukuran dicek SEBELUM apa pun diproses — payload megabyte tidak
        // boleh sampai ke validator per field.
        $encoded = json_encode($data);

        if ($encoded === false || strlen($encoded) > self::MAX_DATA_BYTES) {
            throw ValidationException::withMessages(['data' => ['Isian formulir terlalu besar.']]);
        }

        $known = $fields->keyBy('ulid');

        // Key tak dikenal ditolak, BUKAN disimpan dan BUKAN diabaikan.
        // Key-nya sengaja tidak dikutip di pesan (bisa berisi apa saja).
        foreach (array_keys($data) as $key) {
            if (! $known->has((string) $key)) {
                throw ValidationException::withMessages(['data' => ['Formulir berisi isian yang tidak dikenal.']]);
            }
        }

        $errors = [];
        $clean = [];

        foreach ($fields as $field) {
            $value = $data[$field->ulid] ?? null;

            // `ConvertEmptyStringsToNull` membuat "" tak dibedakan dari
            // null: untuk field opsional keduanya = tidak diisi.
            if ($value === null) {
                if ($field->is_required) {
                    $errors["data.{$field->ulid}"] = ["{$field->label} wajib diisi."];
                }

                continue;
            }

            $validator = Validator::make(
                ['value' => $value],
                $this->rulesFor($field),
                [],
                ['value' => $field->label],
            );

            if ($validator->fails()) {
                $errors["data.{$field->ulid}"] = collect($validator->errors()->all())->unique()->values()->all();

                continue;
            }

            $clean[$field->ulid] = [
                'label' => $field->label,
                'type' => $field->type,
                'value' => $value,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($clean === []) {
            throw ValidationException::withMessages(['data' => ['Isi minimal satu kolom formulir.']]);
        }

        return $clean;
    }

    /**
     * Batas panjang untuk SETIAP tipe teks — audit Tahap 2 menemukan
     * `description` tanpa batas yang ikut ke response publik.
     *
     * @return array<string, array<int, mixed>>
     */
    private function rulesFor(FormField $field): array
    {
        $options = $field->options ?? [];

        return match ($field->type) {
            'name' => ['value' => ['string', 'max:150', new NoNulByte]],
            'email' => ['value' => ['string', 'max:254', 'email:rfc', new NoNulByte]],
            // `\z` + modifier D: `$` biasa meloloskan "\n" di ujung.
            'phone' => ['value' => ['string', 'regex:/^[0-9+\-() .]{5,32}\z/D']],
            'text' => ['value' => ['string', 'max:500', new NoNulByte]],
            'textarea' => ['value' => ['string', 'max:2000', new NoNulByte]],
            'radio' => ['value' => ['string', Rule::in($options)]],
            'checkbox' => [
                'value' => ['array', 'min:1', 'max:'.max(1, count($options))],
                'value.*' => ['string', 'distinct', Rule::in($options)],
            ],
            'date' => ['value' => ['string', 'date_format:Y-m-d']],
            default => ['value' => ['prohibited']],
        };
    }

    public function delete(FormSubmission $submission, User $actor): void
    {
        $this->purge(collect([$submission]), $actor);
    }

    /**
     * Hapus sekaligus. Semua-atau-tidak-ada: setiap ULID harus milik
     * `$form` ini, kalau satu saja tidak, NOL baris terhapus.
     *
     * @param  array<int, string>  $ulids
     */
    public function deleteMany(EntityForm $form, array $ulids, User $actor): int
    {
        $ulids = array_values(array_unique($ulids));

        $submissions = FormSubmission::where('form_id', $form->id)
            ->where('entity_id', $form->entity_id)
            ->whereIn('ulid', $ulids)
            ->get();

        if ($submissions->count() !== count($ulids)) {
            throw ValidationException::withMessages([
                'submissions' => ['Satu atau lebih kiriman tidak ditemukan di formulir ini. Tidak ada yang dihapus.'],
            ]);
        }

        $this->purge($submissions, $actor);

        return $submissions->count();
    }

    /**
     * Satu-satunya `DELETE` atas `form_submissions`. Sengaja BUKAN
     * dipanggil dari scheduler/job mana pun: nol retensi otomatis
     * (§0.0f) — tidak ada jalur yang menghilangkan data warga tanpa ada
     * yang memintanya.
     *
     * @param  Collection<int, FormSubmission>  $submissions
     */
    private function purge(Collection $submissions, User $actor): void
    {
        DB::transaction(function () use ($submissions, $actor): void {
            foreach ($submissions as $submission) {
                $id = $submission->id;
                $formId = $submission->form_id;
                $entityId = $submission->entity_id;

                FormSubmission::whereKey($id)->delete();

                // Isi kiriman TIDAK masuk audit log — log bukan salinan
                // kedua data pribadi yang justru diminta dihapus.
                AuditLog::record(
                    actorId: $actor->id,
                    actorType: 'user',
                    action: 'form_submission.deleted',
                    subjectType: 'form_submission',
                    subjectId: $id,
                    changes: ['form_id' => $formId, 'entity_id' => $entityId],
                );
            }
        });
    }
}
