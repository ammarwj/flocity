import { describe, expect, test } from "vitest";
import { safeLoginNext } from "@/lib/auth/login-next";

describe("safeLoginNext", () => {
  test.each([
    "/dashboard/entitas/01MAQYWBHCRND77PEHC81YGGTP/formulir/01MAR6EP3WWB4E3FQ4J9MXFQJT/kiriman",
    `/undangan/${"a".repeat(64)}`,
  ])("diterima: %s", (next) => expect(safeLoginNext(next)).toBe(next));

  test.each([
    null,
    "",
    "/admin/pengguna",
    "//evil.test/dashboard/x",
    "https://evil.test/dashboard/x",
    "/dashboard//evil.test",
    "/dashboard/../admin",
    "/dashboard/%2e%2e/admin",
    "/dashboard/x?y=1",
    "/dashboard/\\evil.test",
    "/dashboardx/y",
    "/dashboard/x\n",
  ])("ditolak: %s", (next) => expect(safeLoginNext(next)).toBeNull());
});
