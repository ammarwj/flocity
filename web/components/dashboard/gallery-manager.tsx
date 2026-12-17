"use client";

import { useRef, useState, type ChangeEvent, type FormEvent } from "react";
import { toast } from "sonner";
import Image from "next/image";
import Link from "next/link";
import { motion, useReducedMotion } from "motion/react";
import { DragDropProvider } from "@dnd-kit/react";
import { useSortable } from "@dnd-kit/react/sortable";
import { move } from "@dnd-kit/helpers";
import { GripVerticalIcon, PencilIcon, Trash2Icon, UploadIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { FieldError } from "@/components/ui/field-error";
import { FC_ACTION_TRANSITION } from "@/lib/motion";
import type { EntityDashboard, MediaItem } from "@/lib/api/types";

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;
const MAX_CAPTION_LENGTH = 500;

type ApiErrorPayload = {
  ok: false;
  message?: string;
  errors?: Record<string, string[]>;
  feature?: string;
  limit?: number;
};

/**
 * Pengelola galeri (Phase 1 unggah/hapus + Phase 4 Tahap 4 urutkan,
 * keterangan, cover — docs/phase4-progress.md "Tahap 4 — Galeri
 * lanjutan").
 *
 * **Keterbatasan yang DIWARISKAN dari Phase 1, BUKAN regresi tugas ini**
 * (dicatat ulang karena masih berlaku): endpoint dashboard TIDAK punya
 * `GET` untuk daftar foto tersimpan (`routes/api.php`, grup
 * `entities/{ulid}` hanya `POST`/`PUT reorder`/`PUT {mediaUlid}`/
 * `DELETE {mediaUlid}`/`GET /qr`) — kerja tugas ini TERBATAS pada
 * `web/`, jadi daftar foto di sini tetap hanya berisi yang
 * diunggah/diurutkan/diubah SELAMA sesi ini berjalan di browser;
 * me-refresh halaman mengosongkan daftar meski foto tetap ada di R2 dan
 * `gallery_used` di atas tetap benar (dihitung server). Konsekuensi yang
 * sama berlaku untuk COVER: tidak ada cara membaca cover yang sudah
 * tersimpan dari sesi sebelumnya, jadi bagian "Cover profil" di bawah
 * mulai kosong setiap reload walau sudah pernah diisi.
 *
 * **Gate `custom_cover` SENGAJA hanya REAKTIF** (dicatat di laporan
 * akhir, bukan diam-diam dibiarkan): `EntityResource` (lihat
 * `lib/api/types.ts` `EntityDashboard`) TIDAK menerbitkan flag paket
 * untuk `custom_cover` — hanya `gallery_limit`/`gallery_used` dan
 * (Tahap 4 B) `catalog_limit`/`articles_limit` yang ada. Tanpa flag itu,
 * proaktif berarti MENEBAK aturan paket di klien, yang CLAUDE.md
 * "klien tidak menyusun ulang aturan server" melarang. Upload/ganti
 * cover karena itu tampil dulu dan menyembunyikan dirinya REAKTIF begitu
 * server membalas 403 `feature: "custom_cover"` — pola yang sama dengan
 * `CatalogManager` SEBELUM Tahap 4 B menambah `can_manage_catalog`,
 * sekarang BERBEDA dari galeri/katalog/artikel yang semuanya sudah
 * proaktif lewat flag turunan masing-masing.
 */
export function GalleryManager({ entity }: { entity: EntityDashboard }) {
  const [items, setItems] = useState<MediaItem[]>([]);
  const [cover, setCover] = useState<MediaItem | null>(null);
  const [pending, setPending] = useState(false);
  const [coverPending, setCoverPending] = useState(false);
  const [coverLimitMessage, setCoverLimitMessage] = useState<string | null>(null);
  const [reorderPending, setReorderPending] = useState(false);
  const [captionTarget, setCaptionTarget] = useState<MediaItem | null>(null);
  const [captionValue, setCaptionValue] = useState("");
  const [captionError, setCaptionError] = useState<string[] | undefined>();
  const [captionPending, setCaptionPending] = useState(false);
  const [deleteTarget, setDeleteTarget] = useState<MediaItem | null>(null);
  const [deletePending, setDeletePending] = useState(false);

  /**
   * Reaktif, bukan hanya proaktif (CLAUDE.md "Gate proaktif + reaktif").
   * `atLimit` di bawah menyembunyikan tombol SEBELUM user mencoba
   * (dihitung dari flag server `gallery_used`/`gallery_limit`, tidak
   * pernah dari nama paket) — ini menangkap 403 `feature` yang server
   * tolak REAKTIF kalau batasnya berubah di antara render dan klik
   * (tab lain, downgrade yang baru diterapkan scheduler, dll).
   */
  const [limitHit, setLimitHit] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);
  const coverInputRef = useRef<HTMLInputElement>(null);

  const shouldReduceMotion = useReducedMotion();
  const atLimit = limitHit || entity.gallery_used >= entity.gallery_limit;

  async function handleFileChange(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;

    if (file.size > MAX_UPLOAD_BYTES) {
      toast.error("Ukuran berkas maksimal 10MB.");
      return;
    }

    setPending(true);
    const formData = new FormData();
    formData.append("file", file);
    formData.append("collection", "gallery");

    const res = await fetch(`/api/entities/${entity.id}/media`, { method: "POST", body: formData });
    const payload = (await res.json()) as { ok: true; data: MediaItem } | ApiErrorPayload;
    setPending(false);

    if (!payload.ok) {
      // 403 + `feature` = batas PAKET (bukan izin) — pesan server sudah
      // berbahasa pemilik warung ("Paket Anda mencakup N foto..."),
      // dan `limitHit` menukar tombol jadi pesan + tautan ke /paket
      // alih-alih membiarkan user menekan tombol yang sama lagi.
      if (payload.feature) setLimitHit(true);
      toast.error(payload.message ?? "Gagal mengunggah foto.");
      return;
    }

    setItems((prev) => [...prev, payload.data]);
    toast.success("Foto ditambahkan");
  }

  async function handleCoverChange(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;

    if (file.size > MAX_UPLOAD_BYTES) {
      toast.error("Ukuran berkas maksimal 10MB.");
      return;
    }

    setCoverPending(true);
    const formData = new FormData();
    formData.append("file", file);
    formData.append("collection", "cover");

    const res = await fetch(`/api/entities/${entity.id}/media`, { method: "POST", body: formData });
    const payload = (await res.json()) as { ok: true; data: MediaItem } | ApiErrorPayload;
    setCoverPending(false);

    if (!payload.ok) {
      // Lihat docblock komponen — `custom_cover` TIDAK punya flag
      // proaktif di `EntityDashboard`, jadi ini SATU-SATUNYA gerbang
      // untuk fitur ini (reaktif murni, disengaja).
      if (payload.feature) {
        setCoverLimitMessage(
          payload.message ?? "Paket Anda tidak mencakup cover profil khusus."
        );
      } else {
        toast.error(payload.message ?? "Gagal mengunggah cover.");
      }
      return;
    }

    setCover(payload.data);
    toast.success("Cover profil disimpan");
  }

  async function handleDelete() {
    if (!deleteTarget) return;
    setDeletePending(true);

    const res = await fetch(`/api/entities/${entity.id}/media`, {
      method: "DELETE",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ mediaUlid: deleteTarget.id }),
    });
    const payload = (await res.json()) as { ok: true } | ApiErrorPayload;
    setDeletePending(false);

    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menghapus foto.");
      setDeleteTarget(null);
      return;
    }

    setItems((prev) => prev.filter((item) => item.id !== deleteTarget.id));
    toast.success("Foto dihapus");
    setDeleteTarget(null);
  }

  async function persistOrder(ordered: MediaItem[]) {
    setReorderPending(true);
    const res = await fetch(`/api/entities/${entity.id}/media/reorder`, {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        items: ordered.map((item, index) => ({ media_ulid: item.id, sort_order: index })),
      }),
    });
    const payload = (await res.json()) as { ok: true } | ApiErrorPayload;
    setReorderPending(false);

    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menyimpan urutan.");
      return;
    }

    toast.success("Urutan disimpan");
  }

  function openCaption(item: MediaItem) {
    setCaptionTarget(item);
    setCaptionValue(item.caption ?? "");
    setCaptionError(undefined);
  }

  async function handleCaptionSubmit(event: FormEvent) {
    event.preventDefault();
    if (!captionTarget) return;
    setCaptionPending(true);
    setCaptionError(undefined);

    const res = await fetch(`/api/entities/${entity.id}/media/${captionTarget.id}`, {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ caption: captionValue.trim() || null }),
    });
    const payload = (await res.json()) as { ok: true; data: MediaItem } | ApiErrorPayload;
    setCaptionPending(false);

    if (!payload.ok) {
      if (payload.errors?.caption) {
        setCaptionError(payload.errors.caption);
        return;
      }
      toast.error(payload.message ?? "Gagal menyimpan keterangan.");
      return;
    }

    setItems((prev) => prev.map((item) => (item.id === payload.data.id ? payload.data : item)));
    toast.success("Keterangan disimpan");
    setCaptionTarget(null);
  }

  return (
    <div className="flex flex-col gap-8">
      <div className="flex flex-col gap-6">
        {/*
          Batas 10MB ditampilkan SEBELUM user memilih berkas (CLAUDE.md:
          "Tampilkan batasnya sebelum user memilih berkas, bukan sesudah ia
          ditolak"), bukan di pesan error setelah ditolak.
        */}
        <p className="text-fc-body-sm text-fc-muted">
          Format JPG, PNG, WebP, atau GIF. Maksimal 10MB per berkas — dikonversi otomatis ke WebP.
          Seret kartu foto untuk mengubah urutan tampil di profil publik.
        </p>

        <div className="flex items-center gap-3">
          <p className="text-fc-body text-fc-ink-soft">
            <span className="tabular-nums font-medium text-fc-ink">{entity.gallery_used}</span> dari{" "}
            <span className="tabular-nums">{entity.gallery_limit}</span> foto terpakai
          </p>
        </div>

        {/*
          "Batas tercapai" ditampilkan sebagai PESAN, bukan tombol yang
          disembunyikan diam-diam (CLAUDE.md "BUKAN sembunyikan tombol
          diam-diam, beda dari 'tidak tersedia di paket ini'") — pemilik
          warung perlu tahu KENAPA tidak bisa menambah, bukan menduga
          tombolnya hilang karena bug.
        */}
        {atLimit ? (
          <div className="flex flex-wrap items-center gap-3 rounded-float bg-fc-danger-bg px-4 py-3">
            <p className="text-fc-body-sm text-fc-danger-cta">
              Batas galeri paket Anda sudah tercapai. Hapus satu foto atau tingkatkan paket untuk
              menambah lebih banyak.
            </p>
            <Button variant="outline" size="sm" className="min-h-11" render={<Link href="/paket" />}>
              Tingkatkan paket
            </Button>
          </div>
        ) : entity.can_upload_photo ? (
          <div>
            <input
              ref={inputRef}
              type="file"
              accept="image/jpeg,image/png,image/webp,image/gif"
              onChange={handleFileChange}
              className="sr-only"
              id="gallery-upload"
            />
            <Button
              type="button"
              variant="outline"
              disabled={pending}
              onClick={() => inputRef.current?.click()}
            >
              <UploadIcon />
              {pending ? "Mengunggah..." : "Tambah Foto"}
            </Button>
          </div>
        ) : null}

        {items.length === 0 ? (
          <p className="text-fc-body text-fc-muted">Belum ada foto ditambahkan di sesi ini.</p>
        ) : (
          <DragDropProvider
            onDragEnd={(event) => {
              if (event.canceled) return;
              setItems((current) => {
                const reordered = move(current, event);
                void persistOrder(reordered);
                return reordered;
              });
            }}
          >
            <div
              className="grid gap-4"
              style={{ gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))" }}
            >
              {items.map((item, index) => (
                <GalleryCard
                  key={item.id}
                  item={item}
                  index={index}
                  disabled={reorderPending}
                  reduceMotion={Boolean(shouldReduceMotion)}
                  onEditCaption={() => openCaption(item)}
                  onDelete={() => setDeleteTarget(item)}
                />
              ))}
            </div>
          </DragDropProvider>
        )}
      </div>

      <div className="flex flex-col gap-4 rounded-float border border-fc-line p-5">
        <div>
          <h3 className="text-fc-h3-card font-semibold text-fc-ink">Cover profil</h3>
          <p className="mt-1 text-fc-body-sm text-fc-muted">
            Gambar lebar yang tampil di bagian atas profil publik Anda, terpisah dari galeri foto.
          </p>
        </div>

        {coverLimitMessage ? (
          <div className="flex flex-wrap items-center gap-3 rounded-float bg-fc-danger-bg px-4 py-3">
            <p className="text-fc-body-sm text-fc-danger-cta">{coverLimitMessage}</p>
            <Button variant="outline" size="sm" className="min-h-11" render={<Link href="/paket" />}>
              Lihat paket
            </Button>
          </div>
        ) : (
          <div className="flex flex-wrap items-center gap-4">
            <div className="relative h-24 w-40 shrink-0 overflow-hidden rounded-float bg-fc-bg-hero">
              {cover?.url && cover.width && cover.height ? (
                <Image src={cover.url} alt="Cover profil" fill sizes="160px" className="object-cover" />
              ) : null}
            </div>
            <div>
              <input
                ref={coverInputRef}
                type="file"
                accept="image/jpeg,image/png,image/webp,image/gif"
                onChange={handleCoverChange}
                className="sr-only"
                id="cover-upload"
              />
              <Button
                type="button"
                variant="outline"
                disabled={coverPending}
                onClick={() => coverInputRef.current?.click()}
              >
                <UploadIcon />
                {coverPending ? "Mengunggah..." : cover ? "Ganti cover" : "Tambah cover"}
              </Button>
            </div>
          </div>
        )}
      </div>

      <Dialog open={captionTarget !== null} onOpenChange={(open) => !open && setCaptionTarget(null)}>
        <DialogContent className="sm:max-w-sm">
          <form onSubmit={handleCaptionSubmit} className="flex flex-col gap-4">
            <DialogHeader>
              <DialogTitle>Ubah keterangan foto</DialogTitle>
            </DialogHeader>
            <div>
              <Input
                id="gallery-caption"
                value={captionValue}
                onChange={(e) => setCaptionValue(e.target.value)}
                maxLength={MAX_CAPTION_LENGTH}
                aria-invalid={Boolean(captionError)}
                placeholder="Contoh: Tampak depan toko"
              />
              <FieldError messages={captionError} />
            </div>
            <DialogFooter>
              <Button type="submit" disabled={captionPending}>
                {captionPending ? "Menyimpan..." : "Simpan keterangan"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
        <DialogContent className="sm:max-w-sm">
          <DialogHeader>
            <DialogTitle>Hapus foto ini?</DialogTitle>
          </DialogHeader>
          <p className="text-fc-body text-fc-muted">
            Foto akan hilang dari profil publik dan tidak bisa dikembalikan.
          </p>
          <DialogFooter>
            <Button type="button" variant="danger" disabled={deletePending} onClick={handleDelete}>
              {deletePending ? "Menghapus..." : "Hapus foto"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

function GalleryCard({
  item,
  index,
  disabled,
  reduceMotion,
  onEditCaption,
  onDelete,
}: {
  item: MediaItem;
  index: number;
  disabled: boolean;
  reduceMotion: boolean;
  onEditCaption: () => void;
  onDelete: () => void;
}) {
  const { ref, handleRef, isDragging } = useSortable({
    id: item.id,
    index,
    disabled,
    // `transition: null` saat `prefers-reduced-motion` menonaktifkan
    // animasi perpindahan dnd-kit (CLAUDE.md "`prefers-reduced-motion`
    // dihormati lewat hook yang Motion sediakan" — `useReducedMotion`
    // di komponen induk, bukan media query manual di sini).
    transition: reduceMotion ? null : undefined,
  });

  return (
    <motion.div
      ref={ref as never}
      layout={!reduceMotion}
      transition={reduceMotion ? { duration: 0 } : FC_ACTION_TRANSITION}
      className="group relative flex flex-col overflow-hidden rounded-float border border-fc-line bg-fc-bg-hero"
      style={{ opacity: isDragging ? 0.5 : 1 }}
    >
      <div className="relative h-40 w-full">
        {item.url && item.width && item.height ? (
          <Image
            src={item.url}
            alt={item.caption ?? "Foto galeri entitas"}
            fill
            sizes="(max-width: 900px) 50vw, 240px"
            className="object-cover"
          />
        ) : null}

        <button
          ref={handleRef as never}
          type="button"
          aria-label="Seret untuk mengurutkan foto ini"
          className="absolute left-2 top-2 flex size-9 items-center justify-center rounded-pill bg-fc-surface/90 text-fc-ink-soft shadow-fc-card focus-visible:outline-2 focus-visible:outline-fc-primary"
        >
          <GripVerticalIcon className="size-4" />
        </button>

        <div className="absolute right-2 top-2 flex gap-1.5">
          <Button
            type="button"
            variant="outline"
            size="icon"
            aria-label="Ubah keterangan foto ini"
            className="size-9 bg-fc-surface/90"
            onClick={onEditCaption}
          >
            <PencilIcon className="size-4" />
          </Button>
          <Button
            type="button"
            variant="danger"
            size="icon"
            aria-label="Hapus foto ini"
            className="size-9"
            onClick={onDelete}
          >
            <Trash2Icon className="size-4" />
          </Button>
        </div>
      </div>

      {item.caption && (
        <p className="line-clamp-2 px-3 py-2 text-fc-body-sm text-fc-muted">{item.caption}</p>
      )}
    </motion.div>
  );
}
