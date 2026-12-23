"use server";

import { revalidatePath } from "next/cache";
import {
  inviteEntityMember,
  removeEntityMember,
  setMemberPermission,
  clearMemberPermission,
} from "@/lib/api/entities";
import { ApiError } from "@/lib/api/client";

export type InviteMemberState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export async function inviteMemberAction(
  ulid: string,
  _prevState: InviteMemberState,
  formData: FormData
): Promise<InviteMemberState> {
  const email = String(formData.get("email") ?? "").trim();
  const name = String(formData.get("name") ?? "").trim();

  try {
    await inviteEntityMember(ulid, email, name || undefined);
    revalidatePath(`/dashboard/entitas/${ulid}/anggota`);
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

export async function removeMemberAction(ulid: string, memberUlid: string): Promise<void> {
  await removeEntityMember(ulid, memberUlid);
  revalidatePath(`/dashboard/entitas/${ulid}/anggota`);
}

export async function setMemberPermissionAction(
  ulid: string,
  memberUlid: string,
  permission: string,
  effect: "grant" | "deny"
): Promise<void> {
  await setMemberPermission(ulid, memberUlid, { permission, effect });
  revalidatePath(`/dashboard/entitas/${ulid}/anggota`);
}

export async function clearMemberPermissionAction(
  ulid: string,
  memberUlid: string,
  permission: string
): Promise<void> {
  await clearMemberPermission(ulid, memberUlid, permission);
  revalidatePath(`/dashboard/entitas/${ulid}/anggota`);
}
