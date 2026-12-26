import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import type { BusinessCardResponse } from "@/lib/business-card";
import { renderBusinessCard } from "@/lib/og/render-business-card";

/**
 * Kartu nama tersimpan sebagai PNG siap cetak. Hak akses dan paket dijawab
 * API: 403 kalau bukan pengelola, `meta.enabled` false kalau paketnya tidak
 * mencakup. QR diambil tanpa `download=1`, jadi tidak terhitung unduhan QR.
 */
export async function GET(_request: Request, props: { params: Promise<{ ulid: string }> }) {
  const { ulid } = await props.params;
  const token = await readAccessToken();
  if (!token) return failure("Sesi berakhir. Masuk kembali.", 401);

  const base = `${process.env.NEXT_PUBLIC_API_BASE_URL}/api/entities/${encodeURIComponent(ulid)}`;
  const init: RequestInit = {
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
    cache: "no-store",
  };

  const res = await fetch(`${base}/business-card`, init);
  if (!res.ok) return failure("Kartu nama tidak bisa dibuka.", res.status);

  const { data: card, meta } = (await res.json()) as BusinessCardResponse;
  if (!meta.enabled) return failure("Paket Anda tidak mencakup kartu nama.", 403);

  let qrSvg: string | null = null;
  if (card.fields.qr.show) {
    const qr = await fetch(`${base}/qr`, init);
    if (!qr.ok) return failure("QR Code gagal dimuat. Coba lagi.", 502);
    qrSvg = await qr.text();
  }

  const png = await renderBusinessCard(card, qrSvg);
  if (!png) return failure("Logo atau gambar kartu gagal dimuat. Coba lagi.", 502);

  return new NextResponse(png, {
    headers: {
      "Content-Type": "image/png",
      "Content-Disposition": `attachment; filename="kartu-nama-${card.slug.replace(/[^a-z0-9-]/gi, "")}.png"`,
      "Cache-Control": "private, no-store",
    },
  });
}

function failure(message: string, status: number) {
  return NextResponse.json({ ok: false, message }, { status });
}
