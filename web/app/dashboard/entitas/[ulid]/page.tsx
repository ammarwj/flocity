import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { Badge } from "@/components/ui/badge";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { PublishToggle } from "@/components/dashboard/publish-toggle";
import { getEntity } from "@/lib/api/entities";

export async function generateMetadata(
  props: PageProps<"/dashboard/entitas/[ulid]">
): Promise<Metadata> {
  const { ulid } = await props.params;
  const entity = await getEntity(ulid);
  return { title: entity.name };
}

/**
 * Overview entitas — status, verifikasi, tombol publikasi. Status
 * publikasi (`is_published`) dan verifikasi (`verification_status`)
 * adalah DUA hal berbeda (CLAUDE.md "Verified tidak pernah diturunkan
 * dari paket") — verifikasi badge keadaan saja, tidak actionable di sini
 * (verifikasi dilakukan admin lewat dokumen, bukan tombol pemilik).
 *
 * Isi dibungkus `<Suspense>` — lihat docblock di `profil/page.tsx` untuk
 * alasan (`getEntity` membaca cookie httpOnly, cacheComponents Next.js 16
 * mewajibkan akses itu di dalam boundary).
 */
export default function EntityOverviewPage(props: PageProps<"/dashboard/entitas/[ulid]">) {
  return (
    <Suspense fallback={null}>
      <EntityOverviewContent params={props.params} />
    </Suspense>
  );
}

async function EntityOverviewContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]">, "params">) {
  const { ulid } = await params;
  const entity = await getEntity(ulid);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <div className="flex flex-wrap items-center gap-2">
            <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
              {entity.name}
            </h1>
            <Badge variant={entity.is_published ? "ok" : "outline"}>
              {entity.is_published ? "Terpublikasi" : statusLabel(entity.status)}
            </Badge>
            <VerificationBadge status={entity.verification_status} />
          </div>
          {entity.category && (
            <p className="mt-2 text-fc-body text-fc-muted">{entity.category.name}</p>
          )}
        </div>

        {/*
          Gated PROAKTIF: tombol publikasi hanya dirender kalau
          `can_publish` true — disembunyikan, bukan disable (skill
          design-system, "kontrol yang hanya bisa menjawab 422/403
          disembunyikan, bukan dikelabukan").
        */}
        {entity.can_publish && (
          <PublishToggle ulid={entity.id} isPublished={entity.is_published} />
        )}
      </div>

      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="" />
      </div>

      {/*
        Empat kartu seukuran dengan radius, bayangan, dan susunan yang
        sama persis terbaca sebagai template, bukan sebagai halaman yang
        dirancang — temuan `unslop` 2026-12-09.

        Profil dibuat tile utama (`md:col-span-2`, radius `panel` 28px),
        tiga sisanya tetap kartu biasa (radius `card` 22px). Itu bukan
        hiasan: profil adalah satu-satunya yang harus terisi sebelum
        entitas bisa dipublikasikan, jadi hierarki visualnya mengikuti
        urutan kerja yang sebenarnya. "Radius berbeda menandai hierarki
        berbeda" — skill design-system §3.

        Empat kartu di grid tiga kolom menyisakan satu sel kosong di
        kanan bawah, jadi Galeri ikut `row-span-2`: ia memanjang di kolom
        ketiga sejajar Profil DAN baris di bawahnya, dan gridnya tertutup
        penuh tanpa kartu palsu sebagai pengisi.
      */}
      <div className="mt-7 grid gap-5 md:grid-cols-3">
        <SummaryCard
          title="Profil"
          description={entity.short_description ?? "Belum diisi."}
          primary
        >
          <Link
            href={`/dashboard/entitas/${entity.id}/profil`}
            className="inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
          >
            Kelola profil
          </Link>
        </SummaryCard>

        {/*
          `gallery_limit: 0` berarti paket entitas ini belum memberi
          kuota foto sama sekali — dan "0 dari 0 foto terpakai" membaca
          seperti kerusakan, bukan keadaan. CLAUDE.md juga memisahkan
          "belum diisi" dari "tidak tersedia di paket ini"; kalimat yang
          sama untuk dua keadaan itu menghilangkan bedanya.

          Angka tetap dibaca dari flag turunan API, tidak dihitung ulang
          di sini (invarian "klien tidak menyusun ulang aturan server").
        */}
        <SummaryCard
          title="Galeri"
          className="md:row-span-2"
          description={
            entity.gallery_limit === 0
              ? "Paket entitas ini belum termasuk galeri foto."
              : `${entity.gallery_used} dari ${entity.gallery_limit} foto terpakai.`
          }
        >
          <Link
            href={`/dashboard/entitas/${entity.id}/galeri`}
            className="inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
          >
            Kelola galeri
          </Link>
        </SummaryCard>

        <SummaryCard title="Lokasi" description="Atur alamat dan wilayah entitas Anda.">
          <Link
            href={`/dashboard/entitas/${entity.id}/lokasi`}
            className="inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
          >
            Kelola lokasi
          </Link>
        </SummaryCard>

        <SummaryCard title="Kontak" description="Atur telepon, WhatsApp, dan media sosial.">
          <Link
            href={`/dashboard/entitas/${entity.id}/kontak`}
            className="inline-flex min-h-11 items-center text-fc-body-sm font-medium text-fc-primary hover:underline"
          >
            Kelola kontak
          </Link>
        </SummaryCard>
      </div>
    </div>
  );
}

function SummaryCard({
  title,
  description,
  children,
  primary = false,
  className = "",
}: {
  title: string;
  description: string;
  children: React.ReactNode;
  /** Tile utama: lebih lebar, radius panel, judul sekelas di atas yang lain. */
  primary?: boolean;
  className?: string;
}) {
  return (
    <div
      className={`${
        primary
          ? "flex flex-col gap-3 rounded-panel bg-fc-surface p-7 shadow-fc-card md:col-span-2"
          : "flex flex-col gap-3 rounded-card bg-fc-surface p-6 shadow-fc-card"
      } ${className}`}
    >
      <h2
        className={
          primary
            ? "text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]"
            : "text-fc-h3-card font-semibold text-fc-ink"
        }
      >
        {title}
      </h2>
      <p className="text-fc-body text-fc-muted">{description}</p>
      <div className="mt-auto">{children}</div>
    </div>
  );
}

function statusLabel(status: string): string {
  if (status === "draft") return "Draf";
  if (status === "unpublished") return "Tidak dipublikasikan";
  return status;
}

function VerificationBadge({ status }: { status: string }) {
  if (status === "verified") return <Badge variant="ok">Terverifikasi</Badge>;
  if (status === "pending") return <Badge variant="outline">Verifikasi diajukan</Badge>;
  if (status === "rejected") return <Badge variant="outline">Verifikasi ditolak</Badge>;
  return null;
}
