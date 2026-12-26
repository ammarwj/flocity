"use client";

import { useRef, useState, type ChangeEvent } from "react";
import Image from "next/image";
import { useRouter } from "next/navigation";
import { toast } from "sonner";
import { Trash2Icon, UploadIcon } from "lucide-react";
import { PlanLimitNote } from "@/components/dashboard/plan-limit-note";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import type { EntityDashboard, MediaItem } from "@/lib/api/types";
import type { PlanOffer } from "@/lib/plan-upgrade";

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;
const ACCEPT = "image/jpeg,image/png,image/webp,image/gif";

type Slot = "logo" | "cover";

type ApiErrorPayload = { ok: false; message?: string; feature?: string };

/**
 * "Logo & cover" di halaman Profil dashboard. Pratinjaunya meniru kepala
 * profil publik (cover lebar, logo menumpang di tepi bawahnya), supaya
 * pemilik melihat hasilnya sebelum membuka profilnya sendiri.
 *
 * Semua aturan datang dari server: `can_manage_media` (izin galeri) dan
 * `can_upload_cover` (izin + paket mencakup `custom_cover`). Gerbang
 * sungguhannya tetap `EntityMediaController::store()`; 403 `feature` di
 * sana masih ditangani sebagai pesan, untuk paket yang berubah di antara
 * render dan klik.
 *
 * Unggahan baru MENGGANTI yang lama (API membuang yang lama). Sesudah tiap
 * perubahan `router.refresh()` membaca ulang entitas dari server — tidak
 * ada salinan aturan di sini.
 */
export function BrandMediaManager({ entity, coverOffer }: { entity: EntityDashboard; coverOffer: PlanOffer }) {
  const router = useRouter();
  const [pending, setPending] = useState<Slot | null>(null);
  const [coverBlocked, setCoverBlocked] = useState<string | null>(null);
  const [confirm, setConfirm] = useState<Slot | null>(null);
  const logoInput = useRef<HTMLInputElement>(null);
  const coverInput = useRef<HTMLInputElement>(null);

  const logo = entity.logo ?? null;
  const cover = entity.cover ?? null;
  const canManage = Boolean(entity.can_manage_media);
  const canCover = Boolean(entity.can_upload_cover) && coverBlocked === null;

  async function upload(slot: Slot, event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    if (file.size > MAX_UPLOAD_BYTES) {
      toast.error("Ukuran berkas maksimal 10MB.");
      return;
    }

    setPending(slot);
    const formData = new FormData();
    formData.append("file", file);
    formData.append("collection", slot);
    const res = await fetch(`/api/entities/${entity.id}/media`, { method: "POST", body: formData });
    const payload = (await res.json()) as { ok: true; data: MediaItem } | ApiErrorPayload;
    setPending(null);

    if (!payload.ok) {
      if (slot === "cover" && payload.feature) {
        setCoverBlocked(payload.message ?? "Paket Anda saat ini belum mencakup cover khusus.");
        router.refresh();
        return;
      }
      toast.error(payload.message ?? "Gagal mengunggah gambar.");
      return;
    }

    toast.success(slot === "logo" ? "Logo disimpan" : "Cover disimpan");
    router.refresh();
  }

  async function remove(slot: Slot, media: MediaItem) {
    setPending(slot);
    const res = await fetch(`/api/entities/${entity.id}/media`, {
      method: "DELETE",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ mediaUlid: media.id }),
    });
    const payload = (await res.json()) as { ok: true } | ApiErrorPayload;
    setPending(null);

    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menghapus gambar.");
      return;
    }
    setConfirm(null);
    toast.success(slot === "logo" ? "Logo dihapus" : "Cover dihapus");
    router.refresh();
  }

  return (
    <section aria-labelledby="brand-heading">
      <h2 id="brand-heading" className="text-fc-h3-card font-semibold text-fc-ink">
        Logo & cover
      </h2>
      <p className="mt-1 text-fc-body-sm text-fc-muted">
        Tampil di bagian atas profil publik Anda. Format JPG, PNG, WebP, atau GIF, maksimal 10MB.
      </p>

      {/* Pratinjau: bentuk yang sama dengan kepala profil publik. */}
      <div className="relative mt-5" aria-hidden>
        <div
          className={
            cover?.url
              ? "relative aspect-[16/5] overflow-hidden rounded-panel bg-fc-tint-default max-[900px]:aspect-[2/1]"
              : "h-28 rounded-panel bg-fc-tint-default max-[900px]:h-20"
          }
        >
          {cover?.url && (
            <Image
              src={cover.url}
              alt=""
              fill
              sizes="(min-width: 900px) 760px, 100vw"
              className={entity.can_upload_cover ? "object-cover" : "object-cover opacity-40"}
            />
          )}
        </div>
        <div className="absolute -bottom-10 left-6 size-24 overflow-hidden rounded-card border-4 border-fc-surface bg-fc-tint-default shadow-fc-float max-[900px]:left-4 max-[900px]:size-20">
          {logo?.url ? (
            <Image src={logo.url} alt="" fill sizes="96px" className="object-cover" />
          ) : (
            <span className="grid size-full place-items-center text-[36px] font-extrabold text-fc-ink">
              {entity.name.trim().charAt(0).toUpperCase()}
            </span>
          )}
        </div>
      </div>

      <div className="mt-16 flex flex-col divide-y divide-fc-line">
        <SlotRow
          title="Logo"
          hint="Gambar persegi, misalnya 400×400 piksel. Tanpa logo, profil memakai huruf pertama nama."
          media={logo}
          canManage={canManage}
          pending={pending === "logo"}
          onPick={() => logoInput.current?.click()}
          onRemove={() => setConfirm("logo")}
        />
        <SlotRow
          title="Cover"
          hint="Gambar lebar, misalnya 1600×500 piksel. Bagian tengahnya yang paling terlihat di ponsel."
          media={cover}
          canManage={canManage && canCover}
          pending={pending === "cover"}
          onPick={() => coverInput.current?.click()}
          onRemove={() => setConfirm("cover")}
          // Cover yang sudah tersimpan tetap bisa dihapus walau paket turun.
          canRemove={canManage && Boolean(cover)}
          notice={
            canManage && !canCover ? (
              <div className="mt-3">
                <PlanLimitNote
                  entityId={entity.id}
                  moduleName="Cover khusus"
                  unit="cover"
                  planName={entity.plan?.name}
                  limit={0}
                  used={cover ? 1 : 0}
                  offer={coverOffer}
                  message={coverBlocked}
                  note="Cover Anda tetap tersimpan, tetapi profil memakai warna kategori sampai paket ditingkatkan."
                  variant="outline"
                />
              </div>
            ) : null
          }
        />
      </div>

      {!canManage && (
        <p className="mt-4 text-fc-body-sm text-fc-muted">
          Anda tidak memiliki izin untuk mengubah logo dan cover entitas ini.
        </p>
      )}

      <Dialog open={confirm !== null} onOpenChange={(open) => !open && setConfirm(null)}>
        <DialogContent className="sm:max-w-sm" showCloseButton={false}>
          <DialogHeader>
            <DialogTitle>{confirm === "logo" ? "Hapus logo?" : "Hapus cover?"}</DialogTitle>
            <DialogDescription>
              {confirm === "logo"
                ? "Logo dihapus permanen. Profil kembali memakai huruf pertama nama."
                : "Cover dihapus permanen. Profil kembali memakai warna kategori."}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setConfirm(null)}>
              Batal
            </Button>
            <Button
              variant="danger"
              disabled={pending !== null}
              onClick={() => {
                const media = confirm === "logo" ? logo : cover;
                if (confirm && media) void remove(confirm, media);
              }}
            >
              {pending ? "Menghapus..." : "Hapus"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <input ref={logoInput} type="file" accept={ACCEPT} className="sr-only" tabIndex={-1} aria-hidden onChange={(e) => upload("logo", e)} />
      <input ref={coverInput} type="file" accept={ACCEPT} className="sr-only" tabIndex={-1} aria-hidden onChange={(e) => upload("cover", e)} />
    </section>
  );
}

function SlotRow({
  title,
  hint,
  media,
  canManage,
  canRemove,
  pending,
  onPick,
  onRemove,
  notice,
}: {
  title: string;
  hint: string;
  media: MediaItem | null;
  canManage: boolean;
  canRemove?: boolean;
  pending: boolean;
  onPick: () => void;
  onRemove: () => void;
  notice?: React.ReactNode;
}) {
  const removable = canRemove ?? canManage;
  return (
    <div className="py-5 first:pt-0 last:pb-0">
      <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
        <div className="min-w-0 flex-1 basis-60">
          <h3 className="text-fc-body font-semibold text-fc-ink">{title}</h3>
          <p className="mt-0.5 text-fc-body-sm text-fc-muted">{hint}</p>
        </div>
        <div className="flex gap-2.5">
          {canManage && (
            <Button type="button" variant="outline" disabled={pending} onClick={onPick}>
              <UploadIcon aria-hidden />
              {pending ? "Mengunggah..." : media ? `Ganti ${title.toLowerCase()}` : `Tambah ${title.toLowerCase()}`}
            </Button>
          )}
          {removable && media && (
            <Button
              type="button"
              variant="ghost"
              size="icon"
              disabled={pending}
              onClick={onRemove}
              aria-label={`Hapus ${title.toLowerCase()}`}
              className="text-fc-danger-cta hover:text-fc-danger-cta"
            >
              <Trash2Icon className="size-4" />
            </Button>
          )}
        </div>
      </div>
      {notice}
    </div>
  );
}
