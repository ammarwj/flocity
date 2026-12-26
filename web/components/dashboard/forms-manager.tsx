"use client";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { toast } from "sonner";
import { PlusIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { FieldError } from "@/components/ui/field-error";
import type { EntityDashboard, EntityForm } from "@/lib/api/types";

type ApiErrorPayload = {
  ok: false;
  message?: string;
  errors?: Record<string, string[]>;
  feature?: string;
  limit?: number;
};

type Props = {
  entity: Pick<
    EntityDashboard,
    "id" | "can_manage_forms" | "forms_limit" | "forms_used"
  >;
  forms: EntityForm[];
};

/**
 * Daftar formulir entitas + tombol "Buat formulir" (Phase 4 Tahap 5).
 *
 * Gate proaktif + reaktif:
 * - proaktif: `can_manage_forms` (izin) dan `forms_limit`/`forms_used`
 *   (batas paket, dihitung server) menentukan apakah tombol ADA.
 *   `forms_limit` 0 berarti paket tidak mencakup formulir — kalimat
 *   "tidak tersedia di paket ini", bukan "belum ada formulir".
 * - reaktif: 403 dengan `feature` pada POST mengganti tombol dengan
 *   pesan batas + tautan paket; 422 tampil inline di dialog.
 *
 * Nol-kiriman tetap dicetak "0": `submissions_count` null (tanpa izin
 * baca kiriman) tidak menampilkan hitungan sama sekali, bukan "0".
 */
export function FormsManager({ entity, forms }: Props) {
  const router = useRouter();
  const [dialogOpen, setDialogOpen] = useState(false);
  const [name, setName] = useState("");
  const [description, setDescription] = useState("");
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [pending, setPending] = useState(false);
  const [limitMessage, setLimitMessage] = useState<string | null>(null);
  const [forbidden, setForbidden] = useState(false);

  const planHasForms = entity.forms_limit > 0;
  const atLimit = planHasForms && entity.forms_used >= entity.forms_limit;
  const canCreate =
    entity.can_manage_forms && planHasForms && !atLimit && !forbidden && !limitMessage;

  function openCreate() {
    setName("");
    setDescription("");
    setErrors({});
    setDialogOpen(true);
  }

  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    setPending(true);
    setErrors({});

    const res = await fetch(`/api/entities/${entity.id}/forms`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        name: name.trim(),
        description: description.trim() || null,
      }),
    });
    const payload = (await res.json()) as { ok: true; data: EntityForm } | ApiErrorPayload;
    setPending(false);

    if (!payload.ok) {
      if (payload.feature) {
        setLimitMessage(payload.message ?? "Paket Anda belum mencakup formulir tambahan.");
        setDialogOpen(false);
        return;
      }
      if (payload.errors) {
        setErrors(payload.errors);
        return;
      }
      setForbidden(true);
      setDialogOpen(false);
      toast.error(payload.message ?? "Anda tidak berhak membuat formulir di entitas ini.");
      return;
    }

    toast.success("Formulir dibuat");
    router.push(`/dashboard/entitas/${entity.id}/formulir/${payload.data.id}`);
  }

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-x-8 gap-y-4 md:flex-row md:items-start md:justify-between">
        <div>
          <h2 id="custom-forms-heading" className="text-fc-h3-card font-semibold text-fc-ink">
            Formulir buatan sendiri
          </h2>
          <p className="mt-1 max-w-[70ch] text-fc-body-sm text-fc-muted">
            Isiannya Anda tentukan, misalnya untuk pesanan atau pendaftaran. Isian warga hanya terbaca oleh
            pengelola yang berizin di entitas ini.
          </p>
        </div>
        {canCreate && (
          <Button type="button" variant="outline" onClick={openCreate} className="self-start md:shrink-0">
            <PlusIcon />
            Buat formulir
          </Button>
        )}
      </div>

      {!planHasForms && (
        <div className="flex flex-wrap items-center gap-3 rounded-float bg-fc-bg-hero px-4 py-3">
          <p className="text-fc-body-sm text-fc-ink-soft">
            Paket entitas ini tidak mencakup formulir buatan sendiri.
            {forms.length > 0 &&
              " Formulir yang sudah dibuat tidak menerima kiriman baru, dan kiriman lama tetap bisa dibaca."}
          </p>
          <Button variant="outline" size="sm" className="min-h-11" render={<Link href="/paket" />}>
            Lihat paket
          </Button>
        </div>
      )}

      {(atLimit || limitMessage) && (
        <div className="flex flex-wrap items-center gap-3 rounded-float bg-fc-danger-bg px-4 py-3">
          <p className="text-fc-body-sm text-fc-danger-cta">
            {limitMessage ??
              `Batas formulir paket ini sudah terpakai (${entity.forms_used} dari ${entity.forms_limit}).`}
          </p>
          <Button variant="outline" size="sm" className="min-h-11" render={<Link href="/paket" />}>
            Lihat paket
          </Button>
        </div>
      )}

      {forbidden && (
        <div className="rounded-float bg-fc-danger-bg px-4 py-3">
          <p className="text-fc-body-sm text-fc-danger-cta">
            Anda tidak berhak membuat formulir. Minta pemilik entitas memberi izin merancang
            formulir.
          </p>
        </div>
      )}

      {forms.length === 0 ? (
        planHasForms && (
          <p className="text-fc-body text-fc-muted">
            Belum ada formulir.
            {entity.can_manage_forms
              ? " Buat formulir pertama untuk menerima pertanyaan, pesanan, atau pendaftaran dari pengunjung."
              : " Pengelola yang berizin merancang formulir bisa membuatnya."}
          </p>
        )
      ) : (
        <ul className="flex flex-col gap-3">
          {forms.map((form) => (
            <li key={form.id} className="rounded-float border border-fc-line p-4">
              <div className="flex flex-wrap items-center gap-2">
                <h3 className="text-fc-h3-card font-semibold text-fc-ink">{form.name}</h3>
                {!form.is_active ? (
                  <Badge variant="outline">Nonaktif</Badge>
                ) : form.is_accepting_submissions ? (
                  <Badge variant="ok">Menerima kiriman</Badge>
                ) : (
                  <Badge variant="outline">Tidak menerima kiriman</Badge>
                )}
              </div>
              {form.description && (
                <p className="mt-1 line-clamp-2 text-fc-body-sm text-fc-muted">
                  {form.description}
                </p>
              )}
              {form.is_active && !form.is_accepting_submissions && (
                <p className="mt-1 text-fc-body-sm text-fc-muted">
                  Formulir ini di luar batas paket saat ini, jadi tidak tampil di profil dan tidak
                  menerima kiriman baru.
                </p>
              )}
              <div className="mt-3 flex flex-wrap items-center gap-2">
                <Button
                  variant="outline"
                  size="sm"
                  className="min-h-11"
                  render={<Link href={`/dashboard/entitas/${entity.id}/formulir/${form.id}`} />}
                >
                  {form.can_edit ? "Atur isian" : "Lihat isian"}
                </Button>
                {form.can_view_submissions && (
                  <Button
                    variant="ghost"
                    size="sm"
                    className="min-h-11"
                    render={
                      <Link
                        href={`/dashboard/entitas/${entity.id}/formulir/${form.id}/kiriman`}
                      />
                    }
                  >
                    Kiriman
                    {form.submissions_count !== null && (
                      <span className="tabular-nums"> ({form.submissions_count})</span>
                    )}
                  </Button>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Buat formulir</DialogTitle>
            <DialogDescription>
              Isian ditambahkan di langkah berikutnya.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSubmit} className="flex flex-col gap-4" noValidate>
            <div>
              <Label htmlFor="form-name">Nama formulir</Label>
              <Input
                id="form-name"
                value={name}
                onChange={(e) => setName(e.target.value)}
                maxLength={120}
                aria-invalid={Boolean(errors.name)}
                className="mt-2"
                placeholder="Mis. Pemesanan atau Pendaftaran"
              />
              <FieldError messages={errors.name} />
            </div>
            <div>
              <Label htmlFor="form-description">Keterangan (opsional)</Label>
              <Textarea
                id="form-description"
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                maxLength={1000}
                aria-invalid={Boolean(errors.description)}
                className="mt-2"
              />
              <FieldError messages={errors.description} />
            </div>
            <DialogFooter>
              <Button type="submit" disabled={pending}>
                {pending ? "Membuat..." : "Buat formulir"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
