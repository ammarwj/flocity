"use client";

import { useRef, useState, type ChangeEvent, type DragEvent, type FormEvent } from "react";
import { toast } from "sonner";
import Image from "next/image";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { motion, useReducedMotion } from "motion/react";
import { DragDropProvider } from "@dnd-kit/react";
import { useSortable } from "@dnd-kit/react/sortable";
import { move } from "@dnd-kit/helpers";
import { GripVerticalIcon, ImagePlusIcon, PencilIcon, Trash2Icon, UploadIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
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
import { cn } from "@/lib/cn";
import { FC_ACTION_TRANSITION } from "@/lib/motion";
import { formatRupiah } from "@/lib/utils";
import type { DashboardGalleryItem, EntityDashboard, MediaItem } from "@/lib/api/types";

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;
const MAX_CAPTION_LENGTH = 500;
/** Tampil SEBELUM memilih berkas, bukan sesudah ditolak. */
const FILE_HINT = "JPG, PNG, WebP, atau GIF. Maksimal 10MB per foto.";

const ACCEPTED_TYPES = ["image/jpeg", "image/png", "image/webp", "image/gif"];

/** Paket termurah yang memuat lebih banyak foto, dari `GET /api/plans`. */
export type GalleryUpgrade = { name: string; photos: number; priceMonthly: number };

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
 * Foto tersimpan datang dari server (`entity.gallery`, field 2026-12-20)
 * beserta `is_public` — foto di luar batas paket tetap tersimpan dan
 * ditandai "tidak tampil di profil". Sesudah unggah/hapus/urutkan,
 * `router.refresh()` membaca ulang dari server, termasuk `is_public`
 * baru; klien tidak menghitung sendiri foto mana yang tampil.
 *
 * Cover dan logo pindah ke halaman Profil (`BrandMediaManager`).
 */
export function GalleryManager({
  entity,
  upgrade,
}: {
  entity: EntityDashboard;
  upgrade: GalleryUpgrade | null;
}) {
  const router = useRouter();
  const [items, setItems] = useState<DashboardGalleryItem[]>(entity.gallery ?? []);
  // Sinkron ulang saat server mengirim galeri baru (sesudah router.refresh()).
  const [syncedFrom, setSyncedFrom] = useState(entity.gallery);
  if (entity.gallery !== syncedFrom) {
    setSyncedFrom(entity.gallery);
    setItems(entity.gallery ?? []);
  }
  const [pending, setPending] = useState(false);
  const [dragOver, setDragOver] = useState(false);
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

  const shouldReduceMotion = useReducedMotion();
  const atLimit = limitHit || entity.gallery_used >= entity.gallery_limit;
  const canUpload = entity.can_upload_photo && !atLimit;

  /** `false` = berhenti: batas paket tercapai, jadi berkas berikutnya pasti ditolak. */
  async function uploadOne(file: File): Promise<boolean> {
    if (!ACCEPTED_TYPES.includes(file.type)) {
      toast.error(`${file.name}: pakai JPG, PNG, WebP, atau GIF.`);
      return true;
    }
    if (file.size > MAX_UPLOAD_BYTES) {
      toast.error(`${file.name}: ukuran berkas maksimal 10MB.`);
      return true;
    }

    const formData = new FormData();
    formData.append("file", file);
    formData.append("collection", "gallery");

    try {
      const res = await fetch(`/api/entities/${entity.id}/media`, { method: "POST", body: formData });
      const payload = (await res.json()) as { ok: true; data: MediaItem } | ApiErrorPayload;
      if (!payload.ok) {
        // 403 + `feature` = batas PAKET (bukan izin): pesan server sudah
        // berbahasa pengguna, dan `limitHit` menukar tombol dengan ajakan
        // paket alih-alih membiarkan tombol yang sama ditekan lagi.
        if (payload.feature) setLimitHit(true);
        toast.error(payload.message ?? "Gagal mengunggah foto.");
        return !payload.feature;
      }
      setItems((prev) => [...prev, payload.data]);
      toast.success("Foto ditambahkan");
    } catch {
      toast.error(`${file.name} gagal diunggah. Periksa internet Anda, lalu coba lagi.`);
    }
    return true;
  }

  // Satu per satu: urutan tampil mengikuti urutan berkas yang dipilih.
  async function uploadAll(files: File[]) {
    if (files.length === 0 || pending) return;
    setPending(true);
    for (const file of files) {
      if (!(await uploadOne(file))) break;
    }
    setPending(false);
    router.refresh();
  }

  function handleFileChange(event: ChangeEvent<HTMLInputElement>) {
    const files = Array.from(event.target.files ?? []);
    event.target.value = "";
    void uploadAll(files);
  }

  // Hanya berkas dari perangkat; menyeret kartu foto milik dnd-kit.
  function handleDragOver(event: DragEvent) {
    if (!event.dataTransfer.types.includes("Files")) return;
    event.preventDefault();
    if (canUpload) setDragOver(true);
  }

  function handleDragLeave(event: DragEvent) {
    if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setDragOver(false);
  }

  function handleDrop(event: DragEvent) {
    if (!event.dataTransfer.types.includes("Files")) return;
    event.preventDefault();
    setDragOver(false);
    if (canUpload) void uploadAll(Array.from(event.dataTransfer.files));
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
    router.refresh();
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
    router.refresh();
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

    setItems((prev) =>
      prev.map((item) => (item.id === payload.data.id ? { ...item, ...payload.data } : item))
    );
    toast.success("Keterangan disimpan");
    setCaptionTarget(null);
  }

  // Di atas foto hanya saat penuh; selain itu unggah yang terlihat dulu.
  const upgradeNote = (upgrade || atLimit) && (
    <div className="flex flex-col gap-3 rounded-float bg-fc-bg-hero px-5 py-4 md:flex-row md:items-center md:justify-between">
      <div>
        <p className="text-fc-body font-semibold text-fc-ink">
          {atLimit && entity.gallery_limit > 0 ? "Galeri Anda sudah penuh" : "Butuh lebih banyak foto?"}
        </p>
        <p className="mt-0.5 text-fc-body-sm text-fc-ink-soft">
          {upgrade
            ? `Paket ${upgrade.name} memuat sampai ${upgrade.photos} foto, ${formatRupiah(upgrade.priceMonthly)} per bulan.`
            : "Hapus satu foto untuk menambah yang baru."}
        </p>
      </div>
      {upgrade && (
        <Button
          variant="outline"
          className="self-start md:self-auto"
          render={<Link href={`/dashboard/entitas/${entity.id}/langganan`} />}
        >
          Tingkatkan paket
        </Button>
      )}
    </div>
  );

  return (
    <div className="flex flex-col gap-8">
      <div
        className="flex flex-col gap-6"
        onDragOver={handleDragOver}
        onDragLeave={handleDragLeave}
        onDrop={handleDrop}
      >
        {canUpload && (
          <input
            ref={inputRef}
            type="file"
            multiple
            accept={ACCEPTED_TYPES.join(",")}
            onChange={handleFileChange}
            className="sr-only"
            tabIndex={-1}
            aria-label="Pilih foto galeri"
          />
        )}

        <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
          <GalleryUsage used={entity.gallery_used} limit={entity.gallery_limit} planName={entity.plan?.name} />
          {canUpload && items.length > 0 && (
            <Button type="button" className="self-start" disabled={pending} onClick={() => inputRef.current?.click()}>
              <UploadIcon />
              {pending ? "Mengunggah..." : "Tambah foto"}
            </Button>
          )}
        </div>

        {atLimit && upgradeNote}

        {items.some((item) => item.is_public === false) && (
          <p className="rounded-float bg-fc-bg-hero px-4 py-3 text-fc-body-sm text-fc-ink-soft">
            Sebagian foto tersimpan tetapi tidak tampil di profil karena melebihi batas paket Anda.
            Yang tampil adalah foto dari urutan teratas, jadi seret foto untuk memilih mana yang tampil.
          </p>
        )}

        {items.length === 0 ? (
          canUpload ? (
            <div
              className={cn(
                "flex flex-col items-center rounded-card border-2 border-dashed px-6 py-12 text-center transition-colors",
                dragOver ? "border-fc-primary bg-fc-bg-hero" : "border-fc-step bg-fc-bg"
              )}
            >
              <span className="grid size-12 place-items-center rounded-icon bg-fc-tint-default text-fc-primary" aria-hidden>
                <ImagePlusIcon className="size-6" />
              </span>
              <p className="mt-4 text-fc-h3-card font-semibold text-fc-ink">Tambahkan foto pertama</p>
              <p className="mt-1 text-fc-body text-fc-ink-soft">Seret foto ke sini, atau pilih dari perangkat Anda.</p>
              <Button type="button" className="mt-5" disabled={pending} onClick={() => inputRef.current?.click()}>
                <UploadIcon />
                {pending ? "Mengunggah..." : "Pilih foto"}
              </Button>
              <p className="mt-4 text-fc-body-sm text-fc-muted">{FILE_HINT}</p>
            </div>
          ) : (
            entity.gallery_limit > 0 && <p className="text-fc-body text-fc-muted">Belum ada foto.</p>
          )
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
              className={cn(
                "grid grid-cols-[repeat(auto-fill,minmax(220px,1fr))] gap-4 rounded-float",
                dragOver && "outline-2 outline-offset-8 outline-dashed outline-fc-primary"
              )}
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
            <p className="text-fc-body-sm text-fc-muted">
              {items.length > 1 && "Seret kartu untuk mengubah urutan. "}
              {canUpload && FILE_HINT}
            </p>
          </DragDropProvider>
        )}

        {!atLimit && upgradeNote}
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

function GalleryUsage({ used, limit, planName }: { used: number; limit: number; planName?: string }) {
  if (limit === 0) {
    return (
      <p className="text-fc-body text-fc-ink-soft">
        Galeri foto belum tersedia di paket{planName ? ` ${planName}` : ""} Anda.
      </p>
    );
  }

  return (
    <div className="w-full max-w-[320px]">
      <p className="text-fc-body text-fc-ink-soft">
        <span className="font-semibold text-fc-ink tabular-nums">
          {used} dari {limit}
        </span>{" "}
        foto terpakai{planName && ` di paket ${planName}`}
      </p>
      <div className="mt-2 h-1.5 overflow-hidden rounded-pill bg-fc-tint-default" aria-hidden>
        <div className="h-full rounded-pill bg-fc-primary" style={{ width: `${Math.min(100, (used / limit) * 100)}%` }} />
      </div>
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
  item: DashboardGalleryItem;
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
          className="absolute left-2 top-2 flex size-11 items-center justify-center rounded-pill bg-fc-surface/90 text-fc-ink-soft shadow-fc-card focus-visible:outline-2 focus-visible:outline-fc-primary"
        >
          <GripVerticalIcon className="size-4" />
        </button>

        <div className="absolute right-2 top-2 flex gap-1.5">
          <Button
            type="button"
            variant="outline"
            size="icon"
            aria-label="Ubah keterangan foto ini"
            className="bg-fc-surface/90"
            onClick={onEditCaption}
          >
            <PencilIcon className="size-4" />
          </Button>
          <Button
            type="button"
            variant="danger"
            size="icon"
            aria-label="Hapus foto ini"
            onClick={onDelete}
          >
            <Trash2Icon className="size-4" />
          </Button>
        </div>
      </div>

      {index === 0 && item.is_public !== false && (
        <Badge className="absolute top-32 left-2">Tampil paling besar</Badge>
      )}
      {item.is_public === false && (
        <p className="px-3 pt-2 text-fc-body-sm font-semibold text-fc-ink-soft">Tidak tampil di profil</p>
      )}
      {item.caption && (
        <p className="line-clamp-2 px-3 py-2 text-fc-body-sm text-fc-muted">{item.caption}</p>
      )}
    </motion.div>
  );
}
