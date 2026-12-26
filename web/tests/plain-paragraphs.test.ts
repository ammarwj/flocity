import { describe, expect, it } from "vitest";
import { plainParagraphs } from "@/lib/plain-paragraphs";

describe("plainParagraphs", () => {
  it("memisah di baris kosong, termasuk ganti baris kiriman formulir (CRLF)", () => {
    expect(plainParagraphs("Satu\r\n\r\nDua\r\nmasih dua\n \n\n\nTiga\n")).toEqual([
      "Satu",
      "Dua\nmasih dua",
      "Tiga",
    ]);
  });

  it("teks kosong tidak menghasilkan paragraf", () => {
    expect(plainParagraphs(" \n\n ")).toEqual([]);
  });
});
