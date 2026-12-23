"use client";

import { useState } from "react";
import { DownloadIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/field-error";

/**
 * Ekspor kiriman formulir ke CSV. Hanya dirender untuk owner
 * (`can_export_submissions`, hak kepemilikan, bukan izin), dan API
 * menegakkannya lagi.
 *
 * Rentang tanggal opsional; kosong = semua kiriman. Lebih dari batas baris
 * per ekspor, API membalas 422 dengan jumlahnya, dan pesan itu tampil di
 * bawah kolom "Sampai" supaya jelas yang perlu diubah adalah rentangnya.
 *
 * Unduhan lewat `fetch` + blob, bukan tautan biasa: Route Handler-nya POST
 * (lihat docblock `submissions/export/route.ts`), dan error harus tampil di
 * halaman ini, bukan sebagai JSON mentah di tab baru.
 */
export function SubmissionExport({ entityUlid, formUlid }: { entityUlid: string; formUlid: string }) {
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [pending, setPending] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [message, setMessage] = useState<string | null>(null);

  async function handleExport() {
    setPending(true);
    setErrors({});
    setMessage(null);

    const res = await fetch(`/api/entities/${entityUlid}/forms/${formUlid}/submissions/export`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ from: from || undefined, to: to || undefined }),
    });

    setPending(false);

    if (!res.ok) {
      const payload = (await res.json().catch(() => ({}))) as {
        message?: string;
        errors?: Record<string, string[]>;
      };
      if (payload.errors && Object.keys(payload.errors).length > 0) {
        setErrors(payload.errors);
      } else {
        setMessage(payload.message ?? "Gagal mengekspor kiriman.");
      }
      return;
    }

    const blob = await res.blob();
    const disposition = res.headers.get("Content-Disposition") ?? "";
    const filename = /filename="?([^";]+)"?/.exec(disposition)?.[1] ?? "kiriman.csv";

    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
  }

  return (
    <div className="rounded-float border border-fc-line px-5 py-4">
      <p className="text-fc-body font-semibold text-fc-ink">Unduh kiriman sebagai CSV</p>
      <p className="mt-0.5 max-w-[60ch] text-fc-body-sm text-fc-ink-soft">
        Berkas ini berisi data pribadi pengirim. Simpan di tempat yang aman, dan jangan
        dibagikan ke orang yang tidak berhak. Setiap unduhan tercatat.
      </p>
      <div className="mt-4 flex flex-wrap items-end gap-4">
        <div className="w-[180px] max-[400px]:w-full">
          <Label htmlFor="export-from">Dari tanggal</Label>
          <Input
            id="export-from"
            type="date"
            value={from}
            onChange={(event) => setFrom(event.target.value)}
            className="mt-2"
            aria-invalid={Boolean(errors.from)}
          />
        </div>
        <div className="w-[180px] max-[400px]:w-full">
          <Label htmlFor="export-to">Sampai tanggal</Label>
          <Input
            id="export-to"
            type="date"
            value={to}
            onChange={(event) => setTo(event.target.value)}
            className="mt-2"
            aria-invalid={Boolean(errors.to)}
          />
        </div>
        <Button
          variant="outline"
          className="max-[400px]:w-full"
          disabled={pending}
          onClick={handleExport}
        >
          <DownloadIcon />
          {pending ? "Menyiapkan berkas..." : "Unduh CSV"}
        </Button>
      </div>
      {/* Error di bawah baris, bukan di bawah tiap kolom: tombol tetap
          sejajar dengan kolom tanggal, dan pesan batas baris (di `to`)
          sudah menyebut bahwa rentangnya yang perlu dipersempit. */}
      <FieldError messages={[...(errors.from ?? []), ...(errors.to ?? [])]} />
      <p className="mt-2 text-fc-body-sm text-fc-muted">Kosongkan tanggal untuk mengunduh semua kiriman.</p>
      {message && (
        <p role="alert" className="mt-2 text-fc-body-sm text-fc-danger-cta">
          {message}
        </p>
      )}
    </div>
  );
}
