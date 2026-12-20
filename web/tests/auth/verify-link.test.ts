import { describe, expect, test } from "vitest";
import { parseVerifyLink, verifyApiPath } from "@/lib/auth/verify-link";

/**
 * Bagian tautan disisipkan ke PATH API (`/email/verify/{id}/{hash}`), jadi
 * bentuknya diperiksa di web sebelum diteruskan. Tiap kasus tolak punya
 * pembanding sah yang hanya berbeda di satu bagian.
 */
const valid = {
  id: "42",
  hash: "a".repeat(40),
  expires: "1797724671",
  signature: "b".repeat(64),
};

describe("parseVerifyLink", () => {
  test("tautan utuh diterima dan path API disusun kembali", () => {
    const link = parseVerifyLink(valid);
    expect(link).toEqual(valid);
    expect(verifyApiPath(link!)).toBe(
      `/api/auth/email/verify/42/${"a".repeat(40)}?expires=1797724671&signature=${"b".repeat(64)}`
    );
  });

  test.each([
    ["id berisi traversal", { id: "../admin" }],
    ["hash berisi garis miring", { hash: `${"a".repeat(39)}/` }],
    ["hash huruf besar", { hash: "A".repeat(40) }],
    ["signature terpotong", { signature: "b".repeat(63) }],
    ["expires bukan angka", { expires: "besok" }],
    ["bagian hilang", { signature: undefined }],
    ["bukan string", { id: 42 }],
  ])("%s ditolak, padahal sisanya sah", (_label, override) => {
    expect(parseVerifyLink(valid)).not.toBeNull();
    expect(parseVerifyLink({ ...valid, ...override })).toBeNull();
  });
});
