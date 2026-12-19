import Form from "next/form";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";

/**
 * Bar pencarian hero → `/direktori?q=…`.
 *
 * `next/form` dengan `action` berupa string: dirender sebagai `<form
 * method="get">` biasa, lalu di-upgrade jadi navigasi client + prefetch
 * `/direktori` saat terlihat. Akibatnya pencarian BERFUNGSI walau
 * JavaScript belum termuat (sinyal lemah, ponsel murah) — form GET
 * biasa tetap membawa `?q=` ke halaman yang sama.
 *
 * Tanpa state dan tanpa `"use client"`: nilai input dibaca dari form
 * saat dikirim, bukan disalin ke state di setiap ketukan. Pencarian
 * sebenarnya (PostgreSQL FTS) dijalankan `/direktori`, yang membaca `q`
 * dan mengisinya kembali ke kolom filternya — satu tempat pencarian,
 * bukan dua.
 *
 * Kosong → `/direktori` tanpa filter (seluruh direktori). Itu jawaban
 * yang masuk akal untuk "Cari" tanpa kata kunci, jadi input tidak diberi
 * `required` yang hanya akan memunculkan balon validasi browser.
 *
 * "Seluruh Indonesia" adalah keterangan cakupan, bukan pemilih wilayah:
 * filter wilayah ada di `/direktori`. Kalau nanti dibuat bisa dipilih,
 * nilainya dikirim sebagai `province` lewat field di form ini.
 */
export function HeroSearchBar() {
  return (
    <Form
      action="/direktori"
      role="search"
      className="mx-auto flex max-w-[800px] flex-wrap items-center gap-1.5 rounded-pill bg-white p-1.5 shadow-fc-search max-[900px]:rounded-[28px] max-[900px]:p-2.5"
    >
      <Input
        type="search"
        name="q"
        aria-label="Cari nama usaha, sekolah, atau layanan"
        placeholder="Cari nama usaha, sekolah, layanan..."
        enterKeyHint="search"
        autoComplete="off"
        className="h-13 min-h-[46px] flex-1 basis-60 border-0 shadow-none focus-visible:border-transparent max-[900px]:basis-full"
      />
      <span className="border-l border-fc-line px-4 text-fc-nav font-semibold text-fc-ink-soft max-[900px]:flex-1 max-[900px]:border-l-0 max-[900px]:px-2">
        Seluruh Indonesia
      </span>
      <Button type="submit" className="px-9 max-[900px]:flex-none">
        Cari
      </Button>
    </Form>
  );
}
