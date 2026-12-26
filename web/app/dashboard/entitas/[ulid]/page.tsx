import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { MessageCircleIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { PublishToggle } from "@/components/dashboard/publish-toggle";
import {
  ProfileReadiness,
  type ReadinessItem,
} from "@/components/dashboard/profile-readiness";
import { ShareButton } from "@/components/entity/share-button";
import { getCurrentUser } from "@/lib/api/auth";
import { getEntity, getEntityLinks, getEntityLocation } from "@/lib/api/entities";
import { siteUrl } from "@/lib/site-url";
import { formatTanggal } from "@/lib/utils";
import type { EntityDashboard, EntityLinkAuthed, EntityLocationAuthed } from "@/lib/api/types";
import { PageHeader } from "@/components/shell/page-header";
import { OverviewSkeleton } from "@/components/dashboard/page-skeletons";

export async function generateMetadata(
  props: PageProps<"/dashboard/entitas/[ulid]">
): Promise<Metadata> {
  const { ulid } = await props.params;
  const entity = await getEntity(ulid);
  return { title: entity.name };
}

/**
 * Ringkasan entitas.
 *
 * Pertanyaan yang halaman ini jawab, dalam urutan yang ditanyakan
 * pemilik warung atau kepala sekolah saat membukanya: "halaman saya
 * sudah bisa ditemukan orang atau belum, alamatnya apa", lalu "apa yang
 * masih kosong", lalu "paket saya apa dan batasnya berapa".
 *
 * Versi sebelumnya menjawab nol dari ketiganya: empat kartu seukuran
 * berisi "Kelola profil / lokasi / kontak / galeri" — yaitu empat tautan
 * yang SUDAH ada persis di atasnya sebagai tab, ditulis dua kali.
 *
 * Tiga hal yang sengaja TIDAK ada di sini:
 * - Nol deret kartu statistik. Angka besar tanpa pertanyaan di
 *   belakangnya adalah dekorasi; statistik punya halamannya sendiri dan
 *   hanya diringkas di sini ketika profilnya memang sudah terbit.
 * - Nol pengulangan tab sebagai kartu.
 * - Nol klaim "lengkapi dulu baru bisa terbit" — lihat docblock
 *   `ProfileReadiness`; API tidak punya syarat itu.
 *
 * Isi dibungkus `<Suspense>` — lihat docblock di `profil/page.tsx` untuk
 * alasan (`getEntity` membaca cookie httpOnly, cacheComponents Next.js 16
 * mewajibkan akses itu di dalam boundary).
 */
export default function EntityOverviewPage(props: PageProps<"/dashboard/entitas/[ulid]">) {
  return (
    <Suspense fallback={<OverviewSkeleton />}>
      <EntityOverviewContent params={props.params} />
    </Suspense>
  );
}

async function EntityOverviewContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]">, "params">) {
  const { ulid } = await params;
  const entity = await getEntity(ulid);

  // Lokasi dan kontak dibaca paralel: keduanya hanya dipakai untuk
  // menjawab "sudah terisi atau belum", jadi tidak ada alasan menunggu
  // berurutan.
  const [location, links, user] = await Promise.all([
    getEntityLocation(entity.id),
    getEntityLinks(entity.id),
    getCurrentUser(),
  ]);

  return (
    <div className="fc-page">
      {/*
        Gated PROAKTIF: tombol publikasi hanya dirender kalau
        `can_publish` true: disembunyikan, bukan disable (skill
        design-system, "kontrol yang hanya bisa menjawab 422/403
        disembunyikan, bukan dikelabukan").
      */}
      <PageHeader
        title={entity.name}
        description={
          <span className="flex flex-wrap items-center gap-2">
            {entity.category?.name}
            <VerificationBadge status={entity.verification_status} />
          </span>
        }
        actions={
          entity.can_publish && (
            <PublishToggle ulid={entity.id} isPublished={entity.is_published} email={user.email} />
          )
        }
      />

      {/*
        Dua kolom, bukan grid kartu seragam: kiri adalah pekerjaan
        (keadaan halaman publik + apa yang masih kosong), kanan adalah
        keterangan yang jarang berubah (paket dan batasnya). Memberi
        keduanya lebar yang sama akan menyatakan bahwa keduanya sama
        pentingnya, dan tidak.
      */}
      <div className="mt-7 grid items-start gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div className="flex flex-col gap-5">
          <PublicPageStatus entity={entity} />
          <ProfileReadiness items={readinessItems(entity, location, links)} />
        </div>

        <div className="flex flex-col gap-5">
          <PlanPanel entity={entity} />
          {entity.priority_support_url && <PrioritySupport url={entity.priority_support_url} />}
        </div>
      </div>
    </div>
  );
}

/**
 * Satu-satunya elemen yang ditinggikan di halaman ini: keadaan halaman
 * publik, dengan alamatnya sendiri sebagai buktinya.
 *
 * Radius `panel` (28px) dan latar `bg-hero` membedakannya dari kartu
 * biasa di bawahnya — "radius berbeda menandai hierarki berbeda" (skill
 * design-system §3), bukan dekorasi.
 *
 * Saat masih draf, alamat ditampilkan sebagai TEKS, bukan tautan:
 * tautannya akan membalas 404 bagi siapa pun yang mengkliknya, termasuk
 * pemiliknya sendiri, dan tautan yang pasti rusak lebih buruk daripada
 * tidak ada tautan.
 */
function PublicPageStatus({ entity }: { entity: EntityDashboard }) {
  const path = entity.category ? `/${entity.category.slug}/${entity.slug}` : null;
  const address = path ? siteUrl(path) : null;

  return (
    <section className="rounded-panel bg-fc-bg-hero p-7 max-[900px]:p-6">
      <div className="flex flex-wrap items-center gap-2">
        <Badge variant={entity.is_published ? "ok" : "outline"}>
          {entity.is_published ? "Terbit" : statusLabel(entity.status)}
        </Badge>
        {entity.is_published && entity.published_at && (
          <span className="text-fc-body-sm text-fc-ink-soft">
            Sejak {formatTanggal(entity.published_at)}
          </span>
        )}
      </div>

      <p className="mt-3 max-w-[540px] text-fc-lead font-semibold text-fc-ink">
        {entity.is_published
          ? "Halaman ini terbuka untuk umum dan muncul di direktori."
          : entity.status === "suspended"
            ? "Halaman ini ditangguhkan admin Flocity. Hubungi kami untuk menayangkannya lagi."
            : "Halaman ini belum bisa dibuka siapa pun selain pengelolanya."}
      </p>

      {address && (
        <div className="mt-4">
          {entity.is_published ? (
            <div className="flex flex-wrap items-center gap-x-5 gap-y-3">
              <Link
                href={path!}
                target="_blank"
                rel="noopener noreferrer"
                className="inline-flex min-h-11 items-center break-all text-fc-body font-medium text-fc-primary hover:underline"
              >
                {address}
              </Link>
              <ShareButton title={entity.name} url={address} />
            </div>
          ) : (
            <>
              <p className="break-all text-fc-body text-fc-ink-soft">{address}</p>
              {entity.status !== "suspended" && (
                <p className="mt-1 text-fc-body-sm text-fc-muted">
                  Alamat ini aktif begitu halaman diterbitkan, dan tetap sama walau nama
                  entitas berubah.
                </p>
              )}
            </>
          )}
        </div>
      )}

      {/*
        Entitas tanpa kategori tidak punya URL publik sama sekali —
        bentuk URL profil adalah `/<kategori>/<slug>` (PRD §5.4). Itu
        keadaan yang bisa diperbaiki, jadi dikatakan apa adanya dan
        diberi jalan keluarnya.
      */}
      {!address && (
        <div className="mt-4">
          <p className="text-fc-body text-fc-ink-soft">
            Alamat halaman publik terbentuk dari kategori entitas, dan kategorinya belum
            dipilih.
          </p>
          <Link
            href={`/dashboard/entitas/${entity.id}/profil`}
            className="mt-2 inline-flex min-h-11 items-center text-fc-body-sm font-semibold text-fc-primary hover:underline"
          >
            Pilih kategori
          </Link>
        </div>
      )}
    </section>
  );
}

/**
 * Paket dan batas yang sedang berlaku. SELURUH angkanya dibaca dari flag
 * turunan API (`gallery_limit`, `catalog_limit`, ...), nol yang dihitung
 * ulang dari nama paket — `plan.name` hanya dicetak sebagai nama
 * (CLAUDE.md "tidak ada nama paket di dalam kode").
 *
 * `0` berarti paket ini tidak mencakup modulnya sama sekali, dan itu
 * kalimat yang BERBEDA dari "belum diisi" — keduanya tidak pernah
 * ditulis dengan teks yang sama.
 */
function PlanPanel({ entity }: { entity: EntityDashboard }) {
  const quotas = [
    { label: "Foto galeri", used: entity.gallery_used, limit: entity.gallery_limit },
    { label: "Produk dan layanan", used: entity.catalog_used, limit: entity.catalog_limit },
    { label: "Artikel", used: entity.articles_used, limit: entity.articles_limit },
    { label: "Formulir", used: entity.forms_used, limit: entity.forms_limit },
  ];

  return (
    <section className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-6">
      <h2 className="text-fc-h3-card font-semibold text-fc-ink">Paket</h2>

      <p className="mt-2 text-fc-stat font-extrabold text-fc-ink">
        {entity.plan?.name ?? "-"}
      </p>

      {entity.subscription_active && entity.subscription_ends_at && (
        <p className="mt-1 text-fc-body-sm text-fc-muted">
          Berlaku sampai {formatTanggal(entity.subscription_ends_at)}.
        </p>
      )}

      <dl className="mt-5 flex flex-col">
        {quotas.map((quota) => (
          <div
            key={quota.label}
            className="flex items-baseline justify-between gap-4 border-t border-fc-line py-3"
          >
            <dt className="text-fc-body-sm text-fc-muted">{quota.label}</dt>
            <dd className="text-fc-body-sm font-medium text-fc-ink">
              {quota.limit === 0 ? (
                <span className="text-fc-muted">Tidak di paket ini</span>
              ) : (
                <span className="tabular-nums">
                  {quota.used} dari {quota.limit}
                </span>
              )}
            </dd>
          </div>
        ))}
      </dl>

      <Button
        variant="outline"
        className="mt-5 w-full"
        render={<Link href={`/dashboard/entitas/${entity.id}/langganan`} />}
      >
        Ubah paket
      </Button>
    </section>
  );
}

/** Hanya tampil di paket yang mencakupnya; tautannya disusun API. */
function PrioritySupport({ url }: { url: string }) {
  return (
    <section className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-6">
      <h2 className="text-fc-h3-card font-semibold text-fc-ink">Dukungan prioritas</h2>
      <p className="mt-2 text-fc-body-sm text-fc-muted">
        Butuh bantuan mengelola profil? Kirim pesan langsung ke tim Flocity lewat WhatsApp.
      </p>
      <Button
        variant="outline"
        className="mt-5 w-full"
        render={<a href={url} target="_blank" rel="noopener noreferrer" />}
      >
        <MessageCircleIcon aria-hidden />
        Hubungi dukungan prioritas
      </Button>
    </section>
  );
}

/**
 * Menyusun baris kelengkapan dari data yang BENAR-BENAR dibaca, bukan
 * dari tebakan: lokasi dan kontak datang dari endpointnya masing-masing.
 *
 * Baris foto hanya ikut kalau paketnya memang punya kuota galeri —
 * menuntut orang mengunggah foto yang paketnya tidak mengizinkan adalah
 * pekerjaan rumah yang mustahil diselesaikan.
 */
function readinessItems(
  entity: EntityDashboard,
  location: EntityLocationAuthed,
  links: EntityLinkAuthed[]
): ReadinessItem[] {
  const base = `/dashboard/entitas/${entity.id}`;

  const hasRegion = Boolean(
    location.province ?? location.regency ?? location.district ?? location.village
  );
  const hasLocation = Boolean(location.address) || hasRegion;

  const items: ReadinessItem[] = [
    {
      label: "Kategori",
      done: Boolean(entity.category),
      consequence:
        "Tanpa kategori, profil tidak punya alamat publik dan tidak muncul saat orang menelusuri kategori.",
      href: `${base}/profil`,
      action: "Pilih kategori",
    },
    {
      label: "Deskripsi singkat",
      done: Boolean(entity.short_description),
      consequence:
        "Pengunjung membuka profil tanpa satu kalimat pun yang menjelaskan apa ini.",
      href: `${base}/profil`,
      action: "Tulis deskripsi",
    },
    {
      label: "Alamat dan wilayah",
      done: hasLocation,
      consequence:
        "Pengunjung tidak tahu di mana Anda berada, dan profil tidak ikut tersaring saat orang memfilter wilayah.",
      href: `${base}/lokasi`,
      action: "Isi alamat",
    },
    {
      label: "Cara dihubungi",
      done: links.length > 0,
      consequence:
        "Orang yang tertarik tidak punya satu pun cara menghubungi Anda dari halaman profil.",
      href: `${base}/kontak`,
      action: "Tambah kontak",
    },
  ];

  if (entity.gallery_limit > 0) {
    items.push({
      label: "Foto",
      done: entity.gallery_used > 0,
      consequence: "Halaman profil belum punya foto apa pun untuk dilihat.",
      href: `${base}/galeri`,
      action: "Unggah foto",
    });
  }

  return items;
}

function statusLabel(status: string): string {
  if (status === "draft") return "Draf";
  if (status === "unpublished") return "Tidak dipublikasikan";
  if (status === "suspended") return "Ditangguhkan";
  return status;
}

function VerificationBadge({ status }: { status: string }) {
  if (status === "verified") return <Badge variant="ok">Terverifikasi</Badge>;
  if (status === "pending") return <Badge variant="outline">Verifikasi diajukan</Badge>;
  if (status === "rejected") return <Badge variant="outline">Verifikasi ditolak</Badge>;
  return null;
}
