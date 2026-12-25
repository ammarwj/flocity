<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\EntityForm;
use App\Models\FormSubmission;
use App\Models\User;
use App\Support\DisplayTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Csv\EscapeFormula;
use League\Csv\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor kiriman formulir ke CSV (keputusan user 2026-12-17). Ini
 * jalur keluar data pribadi warga dalam jumlah besar, jadi aturannya
 * lebih ketat dari membaca satu kiriman:
 *
 * 1. HANYA MEMBACA `form_submissions` — ia bukan penulis maupun
 *    penghapus (`FormSubmissionService` tetap satu-satunya).
 * 2. Audit log beraktor DENGAN JUMLAH BARIS, ditulis SEBELUM byte
 *    pertama keluar: saat insiden yang perlu dijawab adalah siapa
 *    menarik berapa baris kapan. Ekspor yang putus di tengah tetap
 *    tercatat — lebih baik berlebih daripada hilang.
 * 3. Lebih dari `forms.export_max_rows` ditolak (422), bukan dipotong.
 * 4. Kolom internal TIDAK ikut: `ip_hash`, id numerik, ULID kiriman.
 *    Isi berkas = waktu kirim + jawaban per field.
 * 5. Sel diloloskan dari formula injection (`=`, `+`, `-`, `@`, tab, CR
 *    di awal sel diberi awalan tab) lewat `League\Csv\EscapeFormula`.
 *    Isi kiriman berasal dari orang asing di internet; pemilik yang
 *    membuka berkas di Excel tidak boleh menjalankan rumus mereka.
 *
 * Jumlah baris di audit sama dengan jumlah baris di berkas: id baris
 * dibekukan sekali (`prepare`), lalu dua kali dibaca per potongan.
 */
class FormSubmissionExportService
{
    private const CHUNK = 500;

    /**
     * Memvalidasi batas, menulis audit log, lalu mengembalikan respons
     * unduhan yang menstream CSV.
     */
    public function export(EntityForm $form, User $actor, ?string $from, ?string $to, ?string $ip): StreamedResponse
    {
        $tz = DisplayTime::timezone();

        $query = FormSubmission::query()
            ->where('form_id', $form->id)
            ->where('entity_id', $form->entity_id);

        if ($from) {
            $query->where('submitted_at', '>=', Carbon::parse($from, $tz)->startOfDay()->utc());
        }

        if ($to) {
            $query->where('submitted_at', '<=', Carbon::parse($to, $tz)->endOfDay()->utc());
        }

        $max = (int) config('forms.export_max_rows');
        $total = (clone $query)->count();

        if ($total > $max) {
            throw ValidationException::withMessages([
                'to' => ["Ada {$total} kiriman pada rentang ini, melebihi batas {$max} baris per ekspor. Persempit rentang tanggal."],
            ]);
        }

        $ids = $query->orderBy('submitted_at')->orderBy('id')->limit($max)->pluck('id')->all();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'form_submission.exported',
            subjectType: 'entity_form',
            subjectId: $form->id,
            changes: [
                'entity_id' => $form->entity_id,
                'rows' => count($ids),
                'from' => $from,
                'to' => $to,
            ],
            ipHash: $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
        );

        $columns = $this->columns($form, $ids);
        $filename = Str::slug($form->slug).'-kiriman-'.now($tz)->format('Ymd-His').'.csv';

        return response()->streamDownload(
            function () use ($ids, $columns, $tz): void {
                // BOM supaya Excel membaca UTF-8 (nama berdiakritik).
                echo "\xEF\xBB\xBF";

                $writer = Writer::from('php://output', 'w');
                $writer->addFormatter((new EscapeFormula)->escapeRecord(...));

                $writer->insertOne(['Dikirim pada ('.now($tz)->format('T').')', ...array_values($columns)]);

                foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                    $rows = FormSubmission::whereIn('id', $chunk)
                        ->orderBy('submitted_at')->orderBy('id')
                        ->get(['id', 'data', 'submitted_at']);

                    foreach ($rows as $row) {
                        $record = [$row->submitted_at->setTimezone($tz)->format('Y-m-d H:i:s')];

                        foreach (array_keys($columns) as $key) {
                            $record[] = $this->cell($row->data[$key]['value'] ?? null);
                        }

                        $writer->insertOne($record);
                    }
                }
            },
            $filename,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    /**
     * Kolom = field formulir SAAT INI (urutan susunan), lalu field yang
     * sudah dihapus dari susunan tapi masih ada di kiriman lama
     * (label dari snapshot kiriman). Kiriman lama tidak boleh kehilangan
     * kolomnya hanya karena formulir direvisi.
     *
     * @param  array<int, int>  $ids
     * @return array<string, string> ulid field => judul kolom
     */
    private function columns(EntityForm $form, array $ids): array
    {
        $columns = $form->fields()->orderBy('sort_order')->orderBy('id')->pluck('label', 'ulid')->all();

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (FormSubmission::whereIn('id', $chunk)->orderBy('id')->get(['id', 'data']) as $row) {
                foreach ($row->data as $key => $answer) {
                    $columns[$key] ??= (string) ($answer['label'] ?? 'Field dihapus');
                }
            }
        }

        return $columns;
    }

    private function cell(mixed $value): string
    {
        if (is_array($value)) {
            return implode('; ', array_map('strval', $value));
        }

        return $value === null ? '' : (string) $value;
    }
}
