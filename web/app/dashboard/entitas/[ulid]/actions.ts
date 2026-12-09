"use server";

import { revalidatePath } from "next/cache";
import { publishEntity, unpublishEntity } from "@/lib/api/entities";

/**
 * Server Actions publikasi — nama aksi konsisten ("Publikasikan" →
 * "Dipublikasikan", CLAUDE.md "UI & design system"). `revalidatePath`
 * dipanggil supaya overview langsung menampilkan status baru tanpa
 * navigasi penuh.
 */
export async function publishEntityAction(ulid: string): Promise<void> {
  await publishEntity(ulid);
  revalidatePath(`/dashboard/entitas/${ulid}`);
}

export async function unpublishEntityAction(ulid: string): Promise<void> {
  await unpublishEntity(ulid);
  revalidatePath(`/dashboard/entitas/${ulid}`);
}
