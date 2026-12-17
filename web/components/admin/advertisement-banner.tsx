"use client";

import { useRef, useState } from "react";
import Image from "next/image";
import { useRouter } from "next/navigation";
import { toast } from "sonner";
import { UploadIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import type { AdminAdvertisement } from "@/lib/api/admin-types";

/** Batas unggah (CLAUDE.md). Pemeriksaan klien hanya kenyamanan — gerbangnya server. */
const MAX_BYTES = 10 * 1024 * 1024;

/**
 * Banner iklan. Batas 10MB dan jenis berkas yang diterima ditulis SEBELUM
 * admin memilih berkas, bukan sesudah ditolak. Konversi WebP dan kompresi
 * di server; tipe sesungguhnya (magic byte) dan penolakan SVG juga di
 * server — pemeriksaan di sini mencegah menunggu unggahan yang pasti gagal.
 *
 * Iklan `active` yang banner-nya diganti kembali ke draft (API). Itu
 * dikatakan di panel ini sebelum berkas dipilih. Pemanggil yang tidak
 * punya `ads.manage` tidak merender komponen ini sama sekali.
 */
export function AdvertisementBanner({ ad }: { ad: AdminAdvertisement }) {
  const router = useRouter();
  const inputRef = useRef<HTMLInputElement>(null);
  const [pending, setPending] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);

  async function handleFile(file: File) {
    setErrors([]);
    if (file.size > MAX_BYTES) {
      setErrors(["Ukuran berkas maksimal 10MB. Kecilkan gambar lalu pilih lagi."]);
      return;
    }

    setPending(true);
    const formData = new FormData();
    formData.set("file", file);

    try {
      const res = await fetch(`/api/admin/advertisements/${ad.ulid}/image`, {
        method: "POST",
        body: formData,
      });
      const payload = (await res.json().catch(() => ({}))) as {
        ok?: boolean;
        message?: string;
        errors?: Record<string, string[]>;
      };

      if (!res.ok) {
        const fieldMessages = Object.values(payload.errors ?? {}).flat();
        setErrors(fieldMessages.length > 0 ? fieldMessages : [payload.message ?? "Gagal mengunggah banner."]);
        return;
      }

      toast.success("Banner diunggah");
      router.refresh();
    } catch {
      setErrors(["Tidak dapat menghubungi server. Periksa koneksi lalu coba lagi."]);
    } finally {
      setPending(false);
      if (inputRef.current) inputRef.current.value = "";
    }
  }

  return (
    <div className="flex flex-col gap-4 rounded-card bg-fc-surface p-6 shadow-fc-card">
      <h2 className="text-fc-h3-card font-semibold text-fc-ink">Banner</h2>

      {ad.image ? (
        <Image
          src={ad.image.url}
          alt={`Banner ${ad.title}`}
          width={ad.image.width}
          height={ad.image.height}
          unoptimized
          className="h-auto w-full rounded-float"
        />
      ) : (
        <p className="rounded-float bg-fc-bg px-4 py-3 text-fc-body-sm text-fc-muted">
          Banner belum diunggah. Iklan tidak bisa ditayangkan tanpa banner.
        </p>
      )}

      <p className="text-fc-body-sm text-fc-muted">
        JPG, PNG, WebP, atau GIF, maksimal 10MB. SVG tidak diterima. Gambar dikonversi ke WebP di
        server.
        {ad.status === "active" && " Mengganti banner mengembalikan iklan ke draft sampai ditayangkan ulang."}
      </p>

      <FieldError messages={errors} />

      <div>
        <input
          ref={inputRef}
          id="banner-file"
          type="file"
          accept="image/jpeg,image/png,image/webp,image/gif"
          className="sr-only"
          disabled={pending}
          onChange={(event) => {
            const file = event.target.files?.[0];
            if (file) void handleFile(file);
          }}
        />
        <Button type="button" variant="outline" disabled={pending} onClick={() => inputRef.current?.click()}>
          <UploadIcon />
          {pending ? "Mengunggah..." : ad.image ? "Ganti banner" : "Unggah banner"}
        </Button>
      </div>
    </div>
  );
}
