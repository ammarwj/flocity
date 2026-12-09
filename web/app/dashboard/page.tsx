import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { PlusIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { listEntities } from "@/lib/api/entities";

export const metadata: Metadata = {
  title: "Entitas Saya",
};

/**
 * Daftar entitas milik akun (PRD §3.3 "satu akun, banyak entitas").
 * Server component penuh. `apiFetchAuthed` membaca cookie httpOnly —
 * dengan `cacheComponents` itu wajib terjadi di dalam `<Suspense>` supaya
 * shell halaman (judul, tombol tambah) tetap bisa diprerender dan hanya
 * daftar entitas yang stream saat request (sama pola dengan
 * `app/direktori/page.tsx`).
 */
export default function DashboardPage() {
  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
            Entitas Saya
          </h1>
          <p className="mt-2 text-fc-body text-fc-muted">
            Kelola profil, lokasi, kontak, dan galeri setiap entitas Anda.
          </p>
        </div>
        <Button variant="accent" size="lg" render={<Link href="/dashboard/entitas/baru" />}>
          <PlusIcon />
          Tambah Entitas
        </Button>
      </div>

      <Suspense fallback={<EntityListFallback />}>
        <EntityList />
      </Suspense>
    </div>
  );
}

function EntityListFallback() {
  return (
    <div className="mt-8 grid gap-[18px]" style={{ gridTemplateColumns: "repeat(auto-fit, minmax(260px, 1fr))" }}>
      {[0, 1, 2].map((item) => (
        <div key={item} className="h-[140px] rounded-card bg-fc-surface shadow-fc-card" />
      ))}
    </div>
  );
}

async function EntityList() {
  const { data: entities } = await listEntities();

  return (
    <>
      {entities.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-12 text-center">
          <p className="text-fc-body text-fc-muted">
            Belum ada entitas. Tambah entitas pertama Anda.
          </p>
          <Button
            variant="accent"
            className="mt-5"
            render={<Link href="/dashboard/entitas/baru" />}
          >
            <PlusIcon />
            Tambah Entitas
          </Button>
        </div>
      ) : (
        <div className="mt-8 grid gap-[18px]" style={{ gridTemplateColumns: "repeat(auto-fit, minmax(260px, 1fr))" }}>
          {entities.map((entity) => (
            <Link
              key={entity.id}
              href={`/dashboard/entitas/${entity.id}`}
              className="flex flex-col gap-3 rounded-card bg-fc-surface p-6 shadow-fc-card transition-transform duration-200 hover:-translate-y-1 focus-visible:-translate-y-1"
            >
              <h2 className="text-fc-h3-card font-semibold text-fc-ink">{entity.name}</h2>
              {entity.category && (
                <p className="text-fc-body-sm text-fc-muted">{entity.category.name}</p>
              )}
              <div className="mt-auto flex flex-wrap items-center gap-1.5">
                <Badge variant={entity.is_published ? "ok" : "outline"}>
                  {entity.is_published ? "Terpublikasi" : "Draf"}
                </Badge>
                {entity.verification_status === "verified" && (
                  <Badge variant="ok">Terverifikasi</Badge>
                )}
              </div>
            </Link>
          ))}
        </div>
      )}
    </>
  );
}
