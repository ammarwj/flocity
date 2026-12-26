"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { toast } from "sonner";
import { PlanLimitNote } from "@/components/dashboard/plan-limit-note";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import type { CustomCta, EntityDashboard } from "@/lib/api/types";
import type { PlanOffer } from "@/lib/plan-upgrade";

type Payload = { ok: boolean; message?: string; errors?: Record<string, string[]>; data?: CustomCta };

/**
 * Tombol khusus di kepala profil publik. `can_set_custom_cta` (izin + paket)
 * dan gerbang sungguhannya dari API; tombol yang tersimpan tetap bisa
 * dihapus walau paket turun.
 */
export function CustomCtaForm({ entity, offer }: { entity: EntityDashboard; offer: PlanOffer }) {
  const router = useRouter();
  const saved = entity.custom_cta ?? null;
  const [label, setLabel] = useState(saved?.label ?? "");
  const [url, setUrl] = useState(saved?.url ?? "");
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [pending, setPending] = useState<"save" | "remove" | null>(null);
  const allowed = Boolean(entity.can_set_custom_cta);

  async function send(method: "PUT" | "DELETE"): Promise<Payload> {
    try {
      const res = await fetch(`/api/entities/${entity.id}/cta`, {
        method,
        ...(method === "PUT" && {
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ label, url }),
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
      if (!payload.errors) toast.error(payload.message ?? "Gagal menyimpan tombol.");
      return;
    }
    // Server bisa menambahkan `https://` di depan tautan.
    if (payload.data) setUrl(payload.data.url);
    toast.success("Tersimpan");
    router.refresh();
  }

  async function remove() {
    setPending("remove");
    const payload = await send("DELETE");
    setPending(null);
    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menghapus tombol.");
      return;
    }
    setLabel("");
    setUrl("");
    setErrors({});
    toast.success("Tombol dihapus");
    router.refresh();
  }

  const removeButton = saved && (
    <Button type="button" variant="outline" disabled={pending !== null} onClick={remove}>
      {pending === "remove" ? "Menghapus..." : "Hapus tombol"}
    </Button>
  );

  return (
    <section
      aria-labelledby="cta-heading"
      className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5"
    >
      <h2 id="cta-heading" className="text-fc-h3-card font-semibold text-fc-ink">
        Tombol khusus
      </h2>
      <p className="mt-1 max-w-[70ch] text-fc-body-sm text-fc-muted">
        Satu tombol di bagian atas profil, misalnya untuk pemesanan atau pendaftaran.
      </p>

      {allowed ? (
        <form onSubmit={save} noValidate className="mt-6 flex flex-col gap-5">
          <div className="grid items-start gap-5 md:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
            <div>
              <Label htmlFor="cta-label">Teks tombol</Label>
              <Input
                id="cta-label"
                value={label}
                maxLength={30}
                placeholder="Pesan sekarang"
                onChange={(event) => setLabel(event.target.value)}
                className="mt-2"
                aria-invalid={Boolean(errors.label)}
              />
              <FieldError messages={errors.label} />
            </div>
            <div>
              <Label htmlFor="cta-url">Tautan</Label>
              <Input
                id="cta-url"
                type="url"
                inputMode="url"
                value={url}
                maxLength={2048}
                placeholder="https://tokosaya.com/pesan"
                onChange={(event) => setUrl(event.target.value)}
                className="mt-2"
                aria-invalid={Boolean(errors.url)}
              />
              <FieldError messages={errors.url} />
            </div>
          </div>
          <div className="flex flex-wrap gap-3">
            <Button type="submit" disabled={pending !== null}>
              {pending === "save" ? "Menyimpan..." : "Simpan tombol"}
            </Button>
            {removeButton}
          </div>
        </form>
      ) : (
        <div className="mt-5">
          <PlanLimitNote
            entityId={entity.id}
            moduleName="Tombol khusus"
            unit="tombol khusus"
            planName={entity.plan?.name}
            limit={0}
            used={saved ? 1 : 0}
            offer={offer}
            note={saved ? `Tombol "${saved.label}" tetap tersimpan, tetapi tidak tampil sampai paket ditingkatkan.` : undefined}
            variant="outline"
          />
          {removeButton && <div className="mt-3">{removeButton}</div>}
        </div>
      )}
    </section>
  );
}
