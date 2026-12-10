"use server";

import { revalidatePath } from "next/cache";
import { handleAdminPublicServiceReport } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { PublicServiceReportActionState } from "./form-state";

/**
 * Dipanggil LANGSUNG dari `onClick` (pola `decideVerificationAction` +
 * `VerificationDecision`), bukan `useActionState` — tidak ada field
 * wajib di sini, `adminNote` sudah dibaca dari state komponen sebelum
 * dipanggil. `handled_by` TIDAK ADA parameter di sini — server selalu
 * mengambilnya dari aktor yang login (docs/phase3-progress.md Tahap 6).
 */
export async function handlePublicServiceReportAction(
  ulid: string,
  status: "resolved" | "rejected",
  adminNote: string | null
): Promise<PublicServiceReportActionState> {
  try {
    await handleAdminPublicServiceReport(ulid, status, adminNote);
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }

  revalidatePath("/admin/laporan-layanan");
  revalidatePath(`/admin/laporan-layanan/${ulid}`);
  return { errors: {}, message: null, success: true };
}
