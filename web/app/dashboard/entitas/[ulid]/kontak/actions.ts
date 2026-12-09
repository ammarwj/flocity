"use server";

import { revalidatePath } from "next/cache";
import { updateEntityLinks } from "@/lib/api/entities";
import { ApiError } from "@/lib/api/client";
import type { EntityLinkType } from "@/lib/api/types";

export type UpdateLinksState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

/**
 * Replace PENUH (kontrak §6: PUT /links mengganti seluruh daftar) — baris
 * dikirim sebagai array terindeks dari form (`links[0][type]` dst),
 * disusun ulang di sini dari FormData.
 */
export async function updateLinksAction(
  ulid: string,
  _prevState: UpdateLinksState,
  formData: FormData
): Promise<UpdateLinksState> {
  const types = formData.getAll("type") as string[];
  const values = formData.getAll("value") as string[];
  const labels = formData.getAll("label") as string[];

  const links = types
    .map((type, index) => ({
      type: type as EntityLinkType,
      value: (values[index] ?? "").trim(),
      label: (labels[index] ?? "").trim() || null,
    }))
    .filter((link) => link.type && link.value);

  try {
    await updateEntityLinks(ulid, links);
    revalidatePath(`/dashboard/entitas/${ulid}/kontak`);
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}
