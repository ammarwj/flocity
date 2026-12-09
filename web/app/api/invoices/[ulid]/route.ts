import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import type { Invoice } from "@/lib/api/types";

/**
 * Proxy `GET /api/invoices/{ulid}` — dipanggil dari `InvoiceStatusPoller`
 * (`"use client"`), yang tidak bisa membaca cookie httpOnly sendiri.
 * GET murni, tanpa efek samping, jadi TIDAK butuh `isSameOrigin`: tidak
 * ada state yang diubah, hanya dibaca ulang (beda dari
 * `checkout/route.ts` yang membuat invoice).
 *
 * Tidak pernah menulis `paid` — ini pass-through baca saja. Satu-satunya
 * penulis status invoice tetap `PaymentNotificationService` di API
 * (CLAUDE.md "Pembayaran").
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

export async function GET(_request: Request, props: { params: Promise<{ ulid: string }> }) {
  const { ulid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const res = await fetch(`${getApiBaseUrl()}/api/invoices/${ulid}`, {
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
    cache: "no-store",
  });

  let payload: Record<string, unknown> = {};
  try {
    payload = await res.json();
  } catch {
    // Badan bukan JSON.
  }

  if (!res.ok) {
    return NextResponse.json(
      { ok: false, message: (payload.message as string) ?? "Gagal memuat invoice." },
      { status: res.status }
    );
  }

  return NextResponse.json({ ok: true, data: (payload.data ?? payload) as Invoice });
}
