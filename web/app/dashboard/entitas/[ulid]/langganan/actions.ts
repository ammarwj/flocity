"use server";

import { revalidatePath } from "next/cache";
import { scheduleDowngrade, cancelScheduledDowngrade } from "@/lib/api/subscriptions";
import { ApiError } from "@/lib/api/client";

export type SubscriptionActionState = {
  message: string | null;
  success: boolean;
};

/**
 * Downgrade berlaku AKHIR PERIODE (keputusan user 2026-12-09 poin 1) —
 * server menjadwalkan, tidak langsung menurunkan akses. Nama aksi
 * konsisten: tombol "Turunkan ke <paket>" → toast "Penurunan dijadwalkan".
 */
export async function scheduleDowngradeAction(
  entityUlid: string,
  planUlid: string
): Promise<SubscriptionActionState> {
  try {
    await scheduleDowngrade(entityUlid, planUlid);
    revalidatePath(`/dashboard/entitas/${entityUlid}/langganan`);
    return { message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { message: error.message, success: false };
    }
    throw error;
  }
}

export async function cancelScheduledDowngradeAction(
  entityUlid: string
): Promise<SubscriptionActionState> {
  try {
    await cancelScheduledDowngrade(entityUlid);
    revalidatePath(`/dashboard/entitas/${entityUlid}/langganan`);
    return { message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { message: error.message, success: false };
    }
    throw error;
  }
}
