"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Switch } from "@/components/ui/switch";
import type { EntityDashboard, EntityForm } from "@/lib/api/types";

/**
 * Formulir kontak: isiannya tetap, jadi yang diatur hanya nyala atau mati.
 * `has_contact_form` (paket) dan `can_manage_forms` (izin) dari server.
 * Kiriman lama tetap bisa dibuka walau formulirnya mati atau paket turun.
 */
export function ContactFormCard({
  entity,
  form,
}: {
  entity: Pick<EntityDashboard, "id" | "can_manage_forms" | "has_contact_form">;
  form?: EntityForm;
}) {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const allowed = Boolean(entity.has_contact_form);
  const active = Boolean(form?.is_active);

  async function toggle(next: boolean) {
    setPending(true);
    try {
      const res = await fetch(`/api/entities/${entity.id}/contact-form`, {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ is_active: next }),
      });
      const payload = (await res.json()) as { ok: boolean; message?: string };
      if (payload.ok) {
        toast.success(next ? "Formulir kontak dinyalakan" : "Formulir kontak dimatikan");
        router.refresh();
      } else {
        toast.error(payload.message ?? "Gagal mengubah formulir kontak.");
      }
    } catch {
      toast.error("Tidak tersambung. Periksa koneksi, lalu coba lagi.");
    } finally {
      setPending(false);
    }
  }

  return (
    <section
      aria-labelledby="contact-form-heading"
      className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5"
    >
      <div className="flex items-start justify-between gap-6">
        <div>
          <h2 id="contact-form-heading" className="text-fc-h3-card font-semibold text-fc-ink">
            Formulir kontak
          </h2>
          <p className="mt-1 max-w-[70ch] text-fc-body-sm text-fc-muted">
            Pengunjung profil mengisi nama, nomor WhatsApp atau email, dan pesan. Tidak perlu akun.
          </p>
        </div>
        {allowed && (
          <Switch
            checked={active}
            disabled={pending || !entity.can_manage_forms}
            onCheckedChange={toggle}
            aria-labelledby="contact-form-heading"
          />
        )}
      </div>

      {!allowed && (
        <div className="mt-5 flex flex-wrap items-center gap-3 rounded-float bg-fc-bg-hero px-4 py-3">
          <p className="flex-1 basis-60 text-fc-body-sm text-fc-ink-soft">
            {active
              ? "Formulir kontak tidak tampil karena paket saat ini tidak mencakupnya. Pesan lama tetap bisa dibaca."
              : "Paket Anda saat ini belum mencakup formulir kontak."}
          </p>
          <Button variant="outline" render={<Link href={`/dashboard/entitas/${entity.id}/langganan`} />}>
            Lihat paket
          </Button>
        </div>
      )}

      {form?.can_view_submissions && (
        <Button
          variant="outline"
          className="mt-5"
          render={<Link href={`/dashboard/entitas/${entity.id}/formulir/${form.id}/kiriman`} />}
        >
          Lihat pesan
          {form.submissions_count !== null && (
            <span className="tabular-nums"> ({form.submissions_count})</span>
          )}
        </Button>
      )}
    </section>
  );
}
