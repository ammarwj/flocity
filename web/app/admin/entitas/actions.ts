"use server";

import { revalidatePath } from "next/cache";
import { updateEntityStatus } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";

export type AdminActionState = {
  message: string | null;
  success: boolean;
};

export async function updateEntityStatusAction(
  ulid: string,
  status: "draft" | "published" | "unpublished" | "suspended"
): Promise<AdminActionState> {
  try {
    await updateEntityStatus(ulid, status);
    revalidatePath("/admin/entitas");
    return { message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { message: error.message, success: false };
    }
    throw error;
  }
}
