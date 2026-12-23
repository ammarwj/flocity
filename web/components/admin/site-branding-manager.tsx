"use client";

import { useRef, useState, type ChangeEvent } from "react";
import Image from "next/image";
import { useRouter } from "next/navigation";
import { toast } from "sonner";
import { RotateCcwIcon, UploadIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import type { SiteBranding, SiteBrandingAsset } from "@/lib/api/types";

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;
const ACCEPT = "image/jpeg,image/png,image/webp,image/gif";

type Asset = keyof SiteBranding;

const COPY: Record<Asset, { title: string; hint: string; reset: string }> = {
  logo: {
    title: "Logo",
    hint: "Tampil di navigasi atas dan footer setiap halaman publik, setinggi 36 sampai 40 piksel. Pakai logo mendatar berlatar transparan (PNG atau WebP), minimal 32 piksel tingginya.",
    reset: "Situs kembali menampilkan tulisan Flocity.",
  },
  favicon: {
    title: "Favicon",
    hint: "Ikon kecil di tab browser dan markah. Wajib persegi, minimal 48 x 48 piksel; 512 x 512 paling tajam.",
    reset: "Tab browser kembali menampilkan favicon bawaan.",
  },
};

type Result = { ok: true; data: SiteBranding } | { ok: false; message?: string };

/**
 * Logo & favicon situs. Unggahan baru MENGGANTI yang lama (API membuang
 * objek lama di R2). Semua aturan berkas (10MB, tipe nyata, favicon
 * persegi) ditegakkan API; pemeriksaan ukuran di sini hanya supaya
 * berkas 50MB tidak dikirim dulu baru ditolak.
 *
 * Sesudah tiap perubahan `router.refresh()` membaca ulang dari server.
 */
export function SiteBrandingManager({ branding }: { branding: SiteBranding }) {
  const router = useRouter();
  const [pending, setPending] = useState<Asset | null>(null);
  const [errors, setErrors] = useState<Partial<Record<Asset, string>>>({});
  const [confirm, setConfirm] = useState<Asset | null>(null);
  const inputs = { logo: useRef<HTMLInputElement>(null), favicon: useRef<HTMLInputElement>(null) };

  async function send(asset: Asset, init: RequestInit): Promise<boolean> {
    setPending(asset);
    setErrors((prev) => ({ ...prev, [asset]: undefined }));

    let result: Result;
    try {
      const res = await fetch(`/api/admin/settings/branding/${asset}`, init);
      result = (await res.json()) as Result;
    } catch {
      result = { ok: false, message: "Tidak dapat terhubung. Periksa koneksi lalu coba lagi." };
    }
    setPending(null);

    if (!result.ok) {
      // Error berkas tampil di barisnya, bukan toast (CLAUDE.md aturan UI).
      setErrors((prev) => ({ ...prev, [asset]: result.message ?? "Gagal menyimpan gambar." }));
      return false;
    }

    router.refresh();
    return true;
  }

  async function upload(asset: Asset, event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    if (file.size > MAX_UPLOAD_BYTES) {
      setErrors((prev) => ({ ...prev, [asset]: "Ukuran berkas maksimal 10MB." }));
      return;
    }

    const formData = new FormData();
    formData.append("file", file);
    if (await send(asset, { method: "POST", body: formData })) {
      toast.success(`${COPY[asset].title} disimpan`);
    }
  }

  async function reset(asset: Asset) {
    if (await send(asset, { method: "DELETE" })) {
      setConfirm(null);
      toast.success(`${COPY[asset].title} dikembalikan ke bawaan`);
    }
  }

  return (
    <>
      <div className="flex flex-col divide-y divide-fc-line rounded-card bg-fc-surface px-7 shadow-fc-card max-[900px]:px-5">
        {(Object.keys(COPY) as Asset[]).map((asset) => (
          <AssetRow
            key={asset}
            asset={asset}
            media={branding[asset]}
            error={errors[asset]}
            pending={pending === asset}
            disabled={pending !== null}
            onPick={() => inputs[asset].current?.click()}
            onReset={() => setConfirm(asset)}
          />
        ))}
      </div>

      <Dialog open={confirm !== null} onOpenChange={(open) => !open && setConfirm(null)}>
        <DialogContent className="sm:max-w-sm" showCloseButton={false}>
          <DialogHeader>
            <DialogTitle>{confirm ? `Kembalikan ${COPY[confirm].title.toLowerCase()} bawaan?` : ""}</DialogTitle>
            <DialogDescription>
              {confirm ? `Gambar yang diunggah dihapus permanen. ${COPY[confirm].reset}` : ""}
            </DialogDescription>
          </DialogHeader>
          {confirm && errors[confirm] && (
            <p role="alert" className="text-fc-body-sm text-fc-danger">
              {errors[confirm]}
            </p>
          )}
          <DialogFooter>
            <Button variant="outline" onClick={() => setConfirm(null)}>
              Batal
            </Button>
            <Button variant="danger" disabled={pending !== null} onClick={() => confirm && void reset(confirm)}>
              {pending ? "Mengembalikan..." : "Kembalikan bawaan"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {(Object.keys(COPY) as Asset[]).map((asset) => (
        <input
          key={asset}
          ref={inputs[asset]}
          type="file"
          accept={ACCEPT}
          className="sr-only"
          tabIndex={-1}
          aria-hidden
          onChange={(e) => upload(asset, e)}
        />
      ))}
    </>
  );
}

function AssetRow({
  asset,
  media,
  error,
  pending,
  disabled,
  onPick,
  onReset,
}: {
  asset: Asset;
  media: SiteBrandingAsset | null;
  error: string | undefined;
  pending: boolean;
  disabled: boolean;
  onPick: () => void;
  onReset: () => void;
}) {
  const { title, hint } = COPY[asset];
  const errorId = `${asset}-error`;

  return (
    <section aria-labelledby={`${asset}-heading`} className="py-7 max-[900px]:py-5">
      <div className="flex flex-wrap items-start gap-x-8 gap-y-4">
        <Preview asset={asset} media={media} />

        <div className="min-w-0 flex-1 basis-64">
          <h2 id={`${asset}-heading`} className="text-fc-h3-card font-semibold text-fc-ink">
            {title}
          </h2>
          <p className="mt-1 max-w-[70ch] text-fc-body-sm text-fc-muted">{hint}</p>
          <p className="mt-2 text-fc-body-sm text-fc-ink-soft">
            {media ? `Dipakai: ${media.width} x ${media.height} piksel, WebP.` : "Dipakai: bawaan Flocity."}
          </p>

          <div className="mt-4 flex flex-wrap gap-2.5">
            <Button
              type="button"
              variant="outline"
              disabled={disabled}
              onClick={onPick}
              aria-describedby={error ? errorId : undefined}
            >
              <UploadIcon aria-hidden />
              {pending ? "Mengunggah..." : media ? `Ganti ${title.toLowerCase()}` : `Unggah ${title.toLowerCase()}`}
            </Button>
            {media && (
              <Button type="button" variant="ghost" disabled={disabled} onClick={onReset}>
                <RotateCcwIcon aria-hidden />
                Kembalikan bawaan
              </Button>
            )}
          </div>

          {error && (
            <p id={errorId} role="alert" className="mt-3 text-fc-body-sm text-fc-danger">
              {error}
            </p>
          )}
        </div>
      </div>
    </section>
  );
}

/**
 * Pratinjau di tempat aslinya: logo di atas latar nav (`bg`), favicon
 * di bentuk tab browser. Wordmark/huruf "F" menandai bawaan.
 */
function Preview({ asset, media }: { asset: Asset; media: SiteBrandingAsset | null }) {
  if (asset === "logo") {
    return (
      <div className="grid h-24 w-60 shrink-0 place-items-center rounded-float bg-fc-bg px-5 max-[900px]:w-full" aria-hidden>
        {media ? (
          <Image
            src={media.url}
            alt=""
            width={Math.min(Math.round((media.width / media.height) * 36), 200)}
            height={36}
            className="object-contain"
          />
        ) : (
          <span className="text-[24px] font-extrabold tracking-[-0.5px] text-fc-primary">Flocity</span>
        )}
      </div>
    );
  }

  return (
    <div className="flex h-24 w-60 shrink-0 items-center rounded-float bg-fc-bg px-5 max-[900px]:w-full" aria-hidden>
      <div className="flex min-w-0 flex-1 items-center gap-2.5 rounded-dot bg-fc-surface px-3 py-2.5 shadow-fc-btn-outline">
        {media ? (
          <Image src={media.url} alt="" width={20} height={20} className="size-5 shrink-0" />
        ) : (
          <span className="grid size-5 shrink-0 place-items-center bg-fc-primary text-fc-tag font-extrabold text-white">
            F
          </span>
        )}
        <span className="truncate text-fc-body-sm text-fc-ink-soft">Flocity</span>
      </div>
    </div>
  );
}
