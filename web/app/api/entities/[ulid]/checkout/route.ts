import { NextResponse } from "next/server";
import { readAccessToken } from "@/lib/auth/session";
import { isSameOrigin } from "@/lib/auth/same-origin";
import type { CheckoutResult } from "@/lib/api/types";

/**
 * Proxy checkout — Route Handler, bukan Server Action, karena hasilnya
 * (`snap_token`) dikonsumsi `SnapCheckoutButton` (`"use client"`,
 * satu-satunya client component di alur ini) lewat `fetch` biasa, pola
 * yang sama dengan `app/api/entities/[ulid]/media/route.ts`: baca cookie
 * httpOnly sendiri lewat `readAccessToken()`, teruskan ke
 * `POST /api/entities/{ulid}/checkout` Laravel, balas JSON apa adanya.
 *
 * `isSameOrigin` sebagai lapis kedua di belakang `SameSite=Lax` (lihat
 * docblock `lib/auth/same-origin.ts`) — endpoint ini membuat invoice dan
 * menerbitkan Snap token, jadi POST lintas-situs yang dipalsukan bukan
 * sesuatu yang boleh diizinkan lewat begitu saja.
 *
 * TIDAK pernah menulis status `paid` — balasan ini hanya meneruskan
 * `invoice` berstatus `pending` dari Laravel (CLAUDE.md "Pembayaran").
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

export async function POST(request: Request, props: { params: Promise<{ ulid: string }> }) {
  if (!isSameOrigin(request)) {
    return NextResponse.json({ ok: false, message: "Permintaan ditolak." }, { status: 403 });
  }

  const { ulid } = await props.params;
  const token = await readAccessToken();
  if (!token) {
    return NextResponse.json({ ok: false, message: "Sesi berakhir. Masuk kembali." }, { status: 401 });
  }

  const body = await request.json();

  const res = await fetch(`${getApiBaseUrl()}/api/entities/${ulid}/checkout`, {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify(body),
  });

  let payload: Record<string, unknown> = {};
  try {
    payload = await res.json();
  } catch {
    // Badan bukan JSON.
  }

  if (!res.ok) {
    return NextResponse.json(
      {
        ok: false,
        message: (payload.message as string) ?? "Gagal memulai pembayaran.",
        errors: payload.errors,
        feature: payload.feature,
        limit: payload.limit,
      },
      { status: res.status }
    );
  }

  return NextResponse.json({ ok: true, data: payload as unknown as CheckoutResult });
}
