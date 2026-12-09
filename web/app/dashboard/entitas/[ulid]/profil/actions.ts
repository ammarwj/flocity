"use server";

import { revalidatePath } from "next/cache";
import { updateEntity } from "@/lib/api/entities";
import { ApiError } from "@/lib/api/client";

export type UpdateProfileState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export async function updateProfileAction(
  ulid: string,
  _prevState: UpdateProfileState,
  formData: FormData
): Promise<UpdateProfileState> {
  const name = String(formData.get("name") ?? "");
  const category = String(formData.get("category") ?? "");
  const shortDescription = String(formData.get("short_description") ?? "").trim();

  try {
    await updateEntity(ulid, {
      name,
      category,
      short_description: shortDescription || null,
    });
    revalidatePath(`/dashboard/entitas/${ulid}`);
    revalidatePath(`/dashboard/entitas/${ulid}/profil`);
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}
