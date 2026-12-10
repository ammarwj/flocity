import { NextResponse } from "next/server";
import { postPublicApi } from "@/lib/api/public-api";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { extractClientIp, forwardedForHeader } from "@/lib/client-ip";

/**
 * POST /api/public-services/[slug]/reports (Route Handler Next.js,
 * BUKAN endpoint Laravel) — proksi untuk laporan warga "nomor ini
 * salah" (docs/phase3-progress.md Tahap 6, `components/layanan/report-issue-form.tsx`).
 *
 * Endpoint Laravel di belakangnya ANONIM — tidak ada token untuk
 * dicuri di sini. `isSameOrigin` tetap dipasang mengikuti pola ENAM
 * handler tulis lain (`lib/auth/same-origin.ts`): permintaan yang
 * bukan dari `flocity.id` sendiri ditolak sebelum menyentuh rate limit
 * API, konsisten dengan tiap Route Handler tulis lain di project ini —
 * bukan karena ada sesi yang bisa dibajak.
 *
 * 429 dari `throttle:3,10` (API) DITERJEMAHKAN jadi kalimat manusiawi
 * di sini (CLAUDE.md "429 adalah keadaan normal yang harus dijelaskan
 * manusiawi") — bukan "Too Many Requests" mentah, dan bukan error toast
 * merah; pemanggil (`ReportIssueForm`) menampilkannya sebagai panel
 * netral.
 */
export async function POST(request: Request, { params }: { params: Promise<{ slug: string }> }) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { slug } = await params;
  const body = await request.json();

  const result = await postPublicApi<{ message: string }>(
    `/api/public-services/${slug}/reports`,
    body,
    forwardedForHeader(extractClientIp(request.headers))
  );

  if (!result.ok) {
    if (result.status === 429) {
      return NextResponse.json(
        {
          ok: false,
          message:
            "Laporan untuk layanan ini sudah terkirim. Tunggu beberapa menit sebelum mengirim laporan lagi.",
        },
        { status: 429 }
      );
    }
    return NextResponse.json(
      { ok: false, message: result.message, errors: result.errors },
      { status: result.status }
    );
  }

  return NextResponse.json({ ok: true, message: result.data.message }, { status: 201 });
}
