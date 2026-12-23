"use server";

import { revalidatePath } from "next/cache";
import {
  createAdminUser,
  getUserPermissions,
  updateUserStatus,
  updateUserPlatformRole,
  setUserPermission,
  clearUserPermission,
} from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { AdminUserPermissionList, PlatformRoleSlug } from "@/lib/api/admin-types";
import type { CreateUserFormState } from "./form-state";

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

/**
 * Tambah pengguna. `platform_role` hanya dikirim kalau form memuat
 * pilihannya (viewer boleh memberi role); gate sesungguhnya tetap
 * `UserPolicy::create` + `managePlatformRole` di API.
 */
export async function createUserAction(
  _prevState: CreateUserFormState,
  formData: FormData
): Promise<CreateUserFormState> {
  const role = String(formData.get("platform_role") ?? "none");
  const email = String(formData.get("email") ?? "").trim();

  try {
    await createAdminUser({
      name: String(formData.get("name") ?? "").trim(),
      email,
      password: String(formData.get("password") ?? ""),
      password_confirmation: String(formData.get("password_confirmation") ?? ""),
      platform_role: role === "admin" || role === "super_admin" ? role : null,
    });
  } catch (error) {
    if (error instanceof ApiError) {
      return {
        errors: error.errors ?? {},
        message: error.errors ? null : error.message,
        success: false,
        createdEmail: null,
      };
    }
    throw error;
  }

  revalidatePath("/admin/pengguna");
  return { errors: {}, message: null, success: true, createdEmail: email };
}

export type UserPermissionsResult =
  | { ok: true; list: AdminUserPermissionList }
  | { ok: false; message: string };

/** Dibaca dialog izin saat dibuka dan sesudah tiap perubahan. */
export async function getUserPermissionsAction(ulid: string): Promise<UserPermissionsResult> {
  try {
    return { ok: true, list: await getUserPermissions(ulid) };
  } catch (error) {
    if (error instanceof ApiError) return { ok: false, message: error.message };
    throw error;
  }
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
