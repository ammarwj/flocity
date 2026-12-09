import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";

/**
 * Proxy biner QR Code. `GET /api/entities/{ulid}/qr` di Laravel membalas
 * body SVG mentah (`EntityQrController::show`), bukan JSON — Route
 * Handler ini meneruskan body & Content-Type apa adanya, TIDAK pernah
 * `res.json()` (sesuai arahan). Dipakai sebagai `src` di `<img>` dan
 * sebagai target unduh native browser (kontrak §6).
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

export async function GET(request: Request, props: { params: Promise<{ ulid: string }> }) {
  const { ulid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const format = new URL(request.url).searchParams.get("format");
  const qs = format ? `?format=${encodeURIComponent(format)}` : "";

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/qr${qs}`, {
    headers: { Authorization: `Bearer ${token}` },
    cache: "no-store",
  });

  if (!res.ok) {
    return NextResponse.json({ message: "Gagal memuat QR Code." }, { status: res.status });
  }

  const bytes = await res.arrayBuffer();
  return new NextResponse(bytes, {
    status: 200,
    headers: {
      "Content-Type": res.headers.get("Content-Type") ?? "image/svg+xml",
    },
  });
}
