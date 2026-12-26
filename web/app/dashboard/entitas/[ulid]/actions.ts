"use server";

import { revalidatePath } from "next/cache";
import { ApiError } from "@/lib/api/client";
import { publishEntity, unpublishEntity } from "@/lib/api/entities";

/**
 * Server Actions publikasi — nama aksi konsisten ("Publikasikan" →
 * "Dipublikasikan", CLAUDE.md "UI & design system"). `revalidatePath`
 * dipanggil supaya overview langsung menampilkan status baru tanpa
 * navigasi penuh.
 */
export async function publishEntityAction(
  ulid: string
): Promise<{ ok: true } | { ok: false; reason: "email_unverified" }> {
  try {
    await publishEntity(ulid);
  } catch (error) {
    // Dikembalikan, bukan dilempar: Next.js menyamarkan isi error server
    // action di production, jadi klien tidak bisa mengenalinya.
    if (error instanceof ApiError && error.code === "email_verification_required") {
      return { ok: false, reason: "email_unverified" };
    }
    throw error;
  }
  revalidatePath(`/dashboard/entitas/${ulid}`);
  return { ok: true };
}

export async function unpublishEntityAction(ulid: string): Promise<void> {
  await unpublishEntity(ulid);
  revalidatePath(`/dashboard/entitas/${ulid}`);
}
