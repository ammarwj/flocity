import { createCn } from "cn/config";

/**
 * `cn` yang mengenal skala tipografi Flo City (`--text-fc-*` di
 * app/globals.css). Tanpa ini, `text-fc-tag` dan `text-fc-btn` dibaca
 * sebagai WARNA teks — tidak ada di tema bawaan — lalu dibuang saat
 * bertemu `text-white` atau `text-fc-ok-ink` di varian yang sama. Akibatnya
 * setiap tombol dan badge tampil 16px, bukan 14px/12px, tanpa satu error.
 *
 * Token ukuran baru di globals.css WAJIB ditambahkan ke daftar ini.
 */
export const FC_FONT_SIZES = [
  "fc-display",
  "fc-h2",
  "fc-h2-lg",
  "fc-h3-card",
  "fc-stat",
  "fc-lead",
  "fc-body",
  "fc-body-sm",
  "fc-eyebrow",
  "fc-tag",
  "fc-nav",
  "fc-btn",
  "fc-footer",
] as const;

export const cn = createCn({
  extend: { classGroups: { "font-size": [{ text: [...FC_FONT_SIZES] }] } },
});
