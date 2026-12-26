"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";
import { PlanLimitNote } from "@/components/dashboard/plan-limit-note";
import { Button } from "@/components/ui/button";
import { Switch } from "@/components/ui/switch";
import type { EntityDashboard, EntityForm } from "@/lib/api/types";
import type { PlanOffer } from "@/lib/plan-upgrade";

/**
 * Formulir kontak: isiannya tetap, jadi yang diatur hanya nyala atau mati.
 * `has_contact_form` (paket) dan `can_manage_forms` (izin) dari server.
 * Kiriman lama tetap bisa dibuka walau formulirnya mati atau paket turun.
 */
export function ContactFormCard({
  entity,
  form,
  offer,
}: {
  entity: Pick<EntityDashboard, "id" | "can_manage_forms" | "has_contact_form" | "plan">;
  form?: EntityForm;
  offer: PlanOffer;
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
        <div className="mt-5">
          <PlanLimitNote
            entityId={entity.id}
            moduleName="Formulir kontak"
            unit="formulir"
            planName={entity.plan?.name}
            limit={0}
            used={active ? 1 : 0}
            offer={offer}
            note="Formulir kontak Anda tidak tampil di profil sampai paket ditingkatkan. Pesan lama tetap bisa dibaca."
          />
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
