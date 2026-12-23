import "server-only";

import type { InvitationLink } from "@/lib/api/types";

function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set: lihat web/.env.example.");
  }
  return baseUrl;
}

/**
 * Baca tautan undangan dari email. Publik (pemegang tautan bisa belum
 * punya kata sandi), tanpa cache (tautan sekali pakai). `null` untuk
 * semua bentuk "tidak berlaku": API sengaja tidak membedakan token salah,
 * kedaluwarsa, dan sudah dipakai.
 */
export async function getInvitationLink(token: string): Promise<InvitationLink | null> {
  if (!/^[A-Za-z0-9]{64}$/.test(token)) return null;

  const res = await fetch(`${getApiBaseUrl()}/api/invitation-links/${token}`, {
    cache: "no-store",
    headers: { Accept: "application/json" },
  });

  if (res.status === 404) return null;
  if (!res.ok) throw new Error(`Gagal membaca undangan (${res.status}).`);

  const payload = (await res.json()) as { data: InvitationLink };
  return payload.data;
}
