"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { toast } from "sonner";
import { RichTextEditor } from "@/components/dashboard/lazy-rich-text-editor";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import type { EntityDashboard } from "@/lib/api/types";

type Payload = { ok: boolean; message?: string; errors?: Record<string, string[]> };

/**
 * Deskripsi lengkap, tampil sebagai bagian "Tentang" di profil publik.
 * `can_set_full_description` (izin + paket) dan gerbang sungguhannya dari
 * API; isi yang tersimpan tetap bisa dihapus walau paket turun.
 */
export function FullDescriptionForm({ entity }: { entity: EntityDashboard }) {
  const router = useRouter();
  const saved = entity.full_description ?? "";
  const [body, setBody] = useState(saved);
  // Editor menyimpan isinya sendiri, jadi mengosongkannya berarti memasang ulang.
  const [editorKey, setEditorKey] = useState(0);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [pending, setPending] = useState<"save" | "remove" | null>(null);

  async function send(method: "PUT" | "DELETE"): Promise<Payload> {
    try {
      const res = await fetch(`/api/entities/${entity.id}/description`, {
        method,
        ...(method === "PUT" && {
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ body }),
        }),
      });
      return (await res.json()) as Payload;
    } catch {
      return { ok: false, message: "Tidak tersambung. Periksa koneksi, lalu coba lagi." };
    }
  }

  async function save(event: FormEvent) {
    event.preventDefault();
    setPending("save");
    const payload = await send("PUT");
    setPending(null);
    setErrors(payload.errors ?? {});
    if (!payload.ok) {
      if (!payload.errors) toast.error(payload.message ?? "Gagal menyimpan deskripsi.");
      return;
    }
    toast.success("Tersimpan");
    router.refresh();
  }

  async function remove() {
    setPending("remove");
    const payload = await send("DELETE");
    setPending(null);
    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menghapus deskripsi.");
      return;
    }
    setBody("");
    setEditorKey((key) => key + 1);
    setErrors({});
    toast.success("Deskripsi dihapus");
    router.refresh();
  }

  const removeButton = saved && (
    <Button type="button" variant="outline" disabled={pending !== null} onClick={remove}>
      {pending === "remove" ? "Menghapus..." : "Hapus deskripsi"}
    </Button>
  );

  return (
    <section
      aria-labelledby="full-description-heading"
      className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5"
    >
      <h2 id="full-description-heading" className="text-fc-h3-card font-semibold text-fc-ink">
        Deskripsi lengkap
      </h2>
      <p className="mt-1 max-w-[70ch] text-fc-body-sm text-fc-muted">
        Cerita, layanan, atau keunggulan Anda. Tampil sebagai bagian Tentang di profil.
      </p>

      {entity.can_set_full_description ? (
        <form onSubmit={save} noValidate className="mt-6 flex flex-col gap-5">
          <div>
            <RichTextEditor
              key={editorKey}
              initialHtml={body}
              onChange={setBody}
              labelledBy="full-description-heading"
              invalid={Boolean(errors.body?.length)}
            />
            <FieldError messages={errors.body} />
          </div>
          <div className="flex flex-wrap gap-3">
            <Button type="submit" disabled={pending !== null}>
              {pending === "save" ? "Menyimpan..." : "Simpan deskripsi"}
            </Button>
            {removeButton}
          </div>
        </form>
      ) : (
        <div className="mt-5 flex flex-wrap items-center gap-3 rounded-float bg-fc-bg-hero px-4 py-3">
          <p className="flex-1 basis-60 text-fc-body-sm text-fc-ink-soft">
            {saved
              ? "Deskripsi Anda tersimpan, tetapi tidak tampil karena paket saat ini tidak mencakupnya."
              : "Paket Anda saat ini belum mencakup deskripsi lengkap."}
          </p>
          <Button variant="outline" render={<Link href={`/dashboard/entitas/${entity.id}/langganan`} />}>
            Lihat paket
          </Button>
          {removeButton}
        </div>
      )}
    </section>
  );
}
