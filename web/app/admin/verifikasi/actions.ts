"use server";

import { revalidatePath } from "next/cache";
import { decideVerification } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";

export type AdminActionState = {
  message: string | null;
  success: boolean;
};

/**
 * Path param-nya ulid ENTITAS (lihat admin-types.ts). Satu-satunya
 * penulis status verifikasi — tidak ada jalur lain di dashboard admin
 * yang menyentuh `entity_verifications` (CLAUDE.md "Verified tidak
 * pernah diturunkan dari paket").
 */
export async function decideVerificationAction(
  entityUlid: string,
  decision: "verified" | "rejected" | "suspended" | "pending",
  notes?: string
): Promise<AdminActionState> {
  try {
    await decideVerification(entityUlid, decision, notes);
    revalidatePath("/admin/verifikasi");
    revalidatePath("/admin/entitas");
    return { message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { message: error.message, success: false };
    }
    throw error;
  }
}
