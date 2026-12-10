import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";

/**
 * Proxy biner PDF invoice. `GET /api/invoices/{ulid}/pdf` di Laravel membalas
 * body PDF mentah (gate `InvoicePolicy::view()` — sama persis dengan
 * `GET /invoices/{ulid}`), bukan JSON — Route Handler ini meneruskan body &
 * header yang relevan apa adanya, TIDAK pernah `res.json()`. Pola persis
 * `app/api/entities/[ulid]/qr/route.ts`. Endpoint non-JSON ketiga di Flo City
 * sesudah QR Code dan invoice PDF ini sendiri.
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

export async function GET(request: Request, props: { params: Promise<{ invoice: string }> }) {
  const { invoice } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const res = await fetch(`${getApiBaseUrl()}/api/invoices/${invoice}/pdf`, {
    headers: { Authorization: `Bearer ${token}` },
    cache: "no-store",
  });

  if (!res.ok) {
    return NextResponse.json({ message: "Gagal memuat PDF tagihan." }, { status: res.status });
  }

  const bytes = await res.arrayBuffer();
  return new NextResponse(bytes, {
    status: 200,
    headers: {
      "Content-Type": res.headers.get("Content-Type") ?? "application/pdf",
      "Content-Disposition": res.headers.get("Content-Disposition") ?? "attachment",
    },
  });
}
