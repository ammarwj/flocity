import { beforeEach, describe, expect, test, vi } from "vitest";
import { ApiError } from "@/lib/api/client";
import { initialCreateUserFormState } from "@/app/admin/pengguna/form-state";

/**
 * `createUserAction`: menerjemahkan form jadi payload API, dan 422 API jadi
 * error per-field (tampil inline di bawah field, bukan toast).
 */

vi.mock("next/cache", () => ({ revalidatePath: vi.fn() }));
vi.mock("@/lib/api/admin", () => ({
  createAdminUser: vi.fn(),
  getUserPermissions: vi.fn(),
  updateUserStatus: vi.fn(),
  updateUserPlatformRole: vi.fn(),
  setUserPermission: vi.fn(),
  clearUserPermission: vi.fn(),
}));

function form(values: Record<string, string>): FormData {
  const data = new FormData();
  for (const [key, value] of Object.entries(values)) data.set(key, value);
  return data;
}

const base = {
  name: "  Ina Bere  ",
  email: " ina@contoh.id ",
  password: "rahasia-awal-123",
  password_confirmation: "rahasia-awal-123",
};

describe("createUserAction", () => {
  beforeEach(() => vi.clearAllMocks());

  test("pilihan 'Pengguna biasa' dikirim sebagai null, role sungguhan dikirim apa adanya", async () => {
    const { createAdminUser } = await import("@/lib/api/admin");
    const { createUserAction } = await import("@/app/admin/pengguna/actions");
    vi.mocked(createAdminUser).mockResolvedValue({} as never);

    await createUserAction(initialCreateUserFormState, form({ ...base, platform_role: "none" }));
    await createUserAction(initialCreateUserFormState, form({ ...base, platform_role: "admin" }));
    // Form tanpa pemilih role (viewer tidak boleh memberi role).
    await createUserAction(initialCreateUserFormState, form(base));

    const calls = vi.mocked(createAdminUser).mock.calls.map(([input]) => input.platform_role);
    expect(calls).toEqual([null, "admin", null]);
    expect(vi.mocked(createAdminUser).mock.calls[0][0]).toMatchObject({ name: "Ina Bere", email: "ina@contoh.id" });
  });

  test("nilai role di luar daftar tidak diteruskan", async () => {
    const { createAdminUser } = await import("@/lib/api/admin");
    const { createUserAction } = await import("@/app/admin/pengguna/actions");
    vi.mocked(createAdminUser).mockResolvedValue({} as never);

    await createUserAction(initialCreateUserFormState, form({ ...base, platform_role: "owner" }));
    expect(vi.mocked(createAdminUser).mock.calls[0][0].platform_role).toBeNull();
  });

  test("berhasil vs 422: hanya yang berhasil me-revalidate dan menandai sukses", async () => {
    const { createAdminUser } = await import("@/lib/api/admin");
    const { revalidatePath } = await import("next/cache");
    const { createUserAction } = await import("@/app/admin/pengguna/actions");

    vi.mocked(createAdminUser).mockResolvedValueOnce({} as never);
    const ok = await createUserAction(initialCreateUserFormState, form(base));
    expect(ok).toEqual({ errors: {}, message: null, success: true, createdEmail: "ina@contoh.id" });
    expect(revalidatePath).toHaveBeenCalledTimes(1);

    vi.mocked(createAdminUser).mockRejectedValueOnce(
      new ApiError(422, "Data tidak valid.", { email: ["Email sudah dipakai."] })
    );
    const failed = await createUserAction(initialCreateUserFormState, form(base));
    expect(failed.success).toBe(false);
    expect(failed.errors.email).toEqual(["Email sudah dipakai."]);
    expect(failed.message).toBeNull();
    expect(revalidatePath).toHaveBeenCalledTimes(1);
  });

  test("403 tanpa error field tampil sebagai pesan umum", async () => {
    const { createAdminUser } = await import("@/lib/api/admin");
    const { createUserAction } = await import("@/app/admin/pengguna/actions");
    vi.mocked(createAdminUser).mockRejectedValueOnce(new ApiError(403, "Anda tidak berhak."));

    const state = await createUserAction(initialCreateUserFormState, form(base));
    expect(state).toMatchObject({ success: false, message: "Anda tidak berhak.", errors: {} });
  });
});
