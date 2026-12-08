"use client";

import { useState, type FormEvent } from "react";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";

/**
 * Bar pencarian hero. Interaktif (state input terkontrol), jadi dipisah
 * sebagai komponen client kecil — bukan menaikkan "use client" ke seluruh
 * halaman (skill design-system, invarian "halaman publik di-render di
 * server").
 *
 * Pencarian sesungguhnya (endpoint direktori) belum ada; submit sementara
 * tidak melakukan apa pun selain mencegah reload. Ganti saat API direktori
 * & search siap (CLAUDE.md Stack: search "belum diputuskan").
 */
export function HeroSearchBar() {
  const [query, setQuery] = useState("");

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    // TODO: hubungkan ke endpoint pencarian direktori saat tersedia.
  }

  return (
    <form
      onSubmit={handleSubmit}
      className="mx-auto flex max-w-[800px] flex-wrap items-center gap-1.5 rounded-pill bg-white p-1.5 shadow-fc-search max-[900px]:rounded-[28px] max-[900px]:p-2.5"
    >
      <Input
        aria-label="Cari"
        placeholder="Cari nama usaha, sekolah, layanan..."
        value={query}
        onChange={(event) => setQuery(event.target.value)}
        className="h-13 min-h-[46px] flex-1 basis-60 border-0 shadow-none focus-visible:border-transparent max-[900px]:basis-full"
      />
      <span className="border-l border-fc-line px-4 text-fc-nav font-semibold text-fc-ink-soft max-[900px]:flex-1 max-[900px]:border-l-0 max-[900px]:px-2">
        Seluruh Indonesia
      </span>
      <Button type="submit" className="px-9 max-[900px]:flex-none">
        Cari
      </Button>
    </form>
  );
}
