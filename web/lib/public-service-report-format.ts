/**
 * Daftar tertutup `issue_type` — cerminan `StoreRequest::ISSUE_TYPES`
 * (API, docs/phase3-progress.md Tahap 6), SATU sumber dipakai dari
 * form publik (`components/layanan/report-issue-form.tsx`) MAUPUN
 * dashboard admin (`components/admin/public-service-report*`) — bukan
 * dua daftar label yang bisa bersilang.
 */
export const ISSUE_TYPES: { value: string; label: string }[] = [
  { value: "nomor_tidak_aktif", label: "Nomor telepon tidak aktif" },
  { value: "alamat_salah", label: "Alamat salah" },
  { value: "jam_operasional_salah", label: "Jam operasional salah" },
  { value: "layanan_sudah_tutup", label: "Layanan ini sudah tutup atau tidak ada lagi" },
  { value: "lainnya", label: "Lainnya" },
];

/** Nilai yang tidak dikenal (seharusnya tidak terjadi) ditampilkan apa adanya, bukan disembunyikan. */
export function issueTypeLabel(value: string): string {
  return ISSUE_TYPES.find((item) => item.value === value)?.label ?? value;
}
