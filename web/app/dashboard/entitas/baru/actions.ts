"use server";

import { redirect } from "next/navigation";
import { createEntity } from "@/lib/api/entities";
import { ApiError } from "@/lib/api/client";

export type CreateEntityState = {
  errors: Record<string, string[]>;
  message: string | null;
};

/**
 * Server Action — dipanggil langsung dari `<form action={...}>` di
 * `NewEntityForm`. Tidak lewat Route Handler: `createEntity` memakai
 * `apiFetchAuthed` (server-only, baca cookie httpOnly langsung), jadi
 * tidak ada alasan menambah hop HTTP sendiri di antaranya.
 */
export async function createEntityAction(
  _prevState: CreateEntityState,
  formData: FormData
): Promise<CreateEntityState> {
  const name = String(formData.get("name") ?? "");
  const category = String(formData.get("category") ?? "");
  const shortDescription = String(formData.get("short_description") ?? "").trim();
  const agreed = formData.get("agree_terms") === "on";

  if (!agreed) {
    return { errors: { agree_terms: ["Anda harus menyetujui ketentuan penggunaan."] }, message: null };
  }

  try {
    const entity = await createEntity({
      name,
      category,
      short_description: shortDescription || undefined,
      agree_terms: true,
    });

    redirect(`/dashboard/entitas/${entity.id}`);
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message };
    }
    throw error;
  }
}
