"use client";

import { useRef, useState, type ChangeEvent } from "react";
import { toast } from "sonner";
import Image from "next/image";
import { Trash2Icon, UploadIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import type { EntityDashboard, MediaItem } from "@/lib/api/types";

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

/**
 * Pengelola galeri. Catatan kontrak API (lihat laporan akhir): endpoint
 * dashboard Phase 1 HANYA punya `POST .../media` dan
 * `DELETE .../media/{mediaUlid}` — tidak ada `GET` untuk daftar foto
 * tersimpan (routes/api.php, grup `entities/{ulid}` hanya mendaftarkan
 * dua verb itu plus `/qr`). Konsekuensinya: daftar foto di sini hanya
 * berisi yang diunggah/dihapus SELAMA sesi ini berjalan di browser —
 * me-refresh halaman mengosongkan daftar meski foto tetap ada di R2 dan
 * `gallery_used` di overview tetap benar (dihitung server). Ini gap
 * backend, bukan keputusan desain; "belum diisi" vs "tidak tersedia di
 * paket ini" tetap dibedakan di bawah.
 */
export function GalleryManager({ entity }: { entity: EntityDashboard }) {
  const [items, setItems] = useState<MediaItem[]>([]);
  const [pending, setPending] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);

  const atLimit = entity.gallery_used >= entity.gallery_limit;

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
    const payload = await res.json();
    setPending(false);

    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal mengunggah foto.");
      return;
    }

    setItems((prev) => [...prev, payload.data as MediaItem]);
    toast.success("Foto ditambahkan");
  }

  async function handleDelete(mediaId: string) {
    const res = await fetch(`/api/entities/${entity.id}/media`, {
      method: "DELETE",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ mediaUlid: mediaId }),
    });
    const payload = await res.json();

    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menghapus foto.");
      return;
    }

    setItems((prev) => prev.filter((item) => item.id !== mediaId));
    toast.success("Foto dihapus");
  }

  return (
    <div className="flex flex-col gap-6">
      {/*
        Batas 10MB ditampilkan SEBELUM user memilih berkas (CLAUDE.md:
        "Tampilkan batasnya sebelum user memilih berkas, bukan sesudah ia
        ditolak"), bukan di pesan error setelah ditolak.
      */}
      <p className="text-fc-body-sm text-fc-muted">
        Format JPG, PNG, WebP, atau GIF. Maksimal 10MB per berkas — dikonversi otomatis ke WebP.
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
        <p className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          Batas galeri paket Anda sudah tercapai.
        </p>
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
        <div className="grid gap-4" style={{ gridTemplateColumns: "repeat(auto-fit, minmax(160px, 1fr))" }}>
          {items.map((item) => (
            <div key={item.id} className="group relative overflow-hidden rounded-float bg-fc-bg-hero">
              {item.url && item.width && item.height ? (
                <Image
                  src={item.url}
                  alt={item.caption ?? "Foto galeri entitas"}
                  width={item.width}
                  height={item.height}
                  className="h-40 w-full object-cover"
                />
              ) : (
                <div className="h-40 w-full" />
              )}
              <Button
                type="button"
                variant="danger"
                size="icon"
                aria-label="Hapus foto ini"
                className="absolute right-2 top-2 size-9"
                onClick={() => handleDelete(item.id)}
              >
                <Trash2Icon className="size-4" />
              </Button>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
