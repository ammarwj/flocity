"use server";

import { revalidatePath } from "next/cache";
import {
  updateUserStatus,
  updateUserPlatformRole,
  setUserPermission,
  clearUserPermission,
} from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { PlatformRoleSlug } from "@/lib/api/admin-types";

export type AdminActionState = {
  message: string | null;
  success: boolean;
};

const initialOk: AdminActionState = { message: null, success: true };

function toErrorState(error: unknown): AdminActionState {
  if (error instanceof ApiError) {
    return { message: error.message, success: false };
  }
  throw error;
}

export async function updateUserStatusAction(
  ulid: string,
  status: "active" | "suspended" | "banned"
): Promise<AdminActionState> {
  try {
    await updateUserStatus(ulid, status);
    revalidatePath("/admin/pengguna");
    return initialOk;
  } catch (error) {
    return toErrorState(error);
  }
}

export async function updateUserPlatformRoleAction(
  ulid: string,
  platformRole: PlatformRoleSlug | null
): Promise<AdminActionState> {
  try {
    await updateUserPlatformRole(ulid, platformRole);
    revalidatePath("/admin/pengguna");
    return initialOk;
  } catch (error) {
    return toErrorState(error);
  }
}

export async function setUserPermissionAction(
  ulid: string,
  permission: string,
  effect: "grant" | "deny"
): Promise<AdminActionState> {
  try {
    await setUserPermission(ulid, permission, effect);
    revalidatePath("/admin/pengguna");
    return initialOk;
  } catch (error) {
    return toErrorState(error);
  }
}

export async function clearUserPermissionAction(
  ulid: string,
  permission: string
): Promise<AdminActionState> {
  try {
    await clearUserPermission(ulid, permission);
    revalidatePath("/admin/pengguna");
    return initialOk;
  } catch (error) {
    return toErrorState(error);
  }
}
