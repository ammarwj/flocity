"use client";

import { useState } from "react";
import { toast } from "sonner";
import { SlidersHorizontalIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { FieldError } from "@/components/ui/field-error";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { syncPlanFeaturesAction } from "@/app/admin/paket/actions";
import type { AdminPlan, FeatureType } from "@/lib/api/admin-types";

type Row = {
  key: string;
  name: string;
  type: FeatureType;
  unit: string | null;
  /**
   * Apakah baris ini DISERTAKAN di payload sync. Tiga keadaan yang
   * harus dibedakan (skill design-system §7, CLAUDE.md):
   *   - `included = false` → "tidak tersedia di paket ini". Baris TIDAK
   *     dikirim ke API sama sekali; sync menghapusnya dari
   *     `plan_features` kalau sebelumnya ada.
   *   - `included = true`, `value = null` (hanya fitur `limit`) →
   *     "belum diisi". Diblokir dari simpan sampai admin mengisi angka
   *     — BUKAN diam-diam dikirim sebagai 0.
   *   - `included = true`, `value = 0` → batas SAH bernilai nol ("tidak
   *     boleh sama sekali"), berbeda dari dua keadaan di atas.
   */
  included: boolean;
  value: number | null;
  enabled: boolean;
};

/**
 * Editor batas fitur satu paket — `PUT /admin/plans/{ulid}/features`.
 *
 * Mengikat:
 * - **Sync, bukan merge** — tapi sync TIDAK berarti "kirim setiap key
 *   katalog tanpa kecuali". Baris yang tidak disertakan admin (switch
 *   "Termasuk" nonaktif, dan belum pernah ada konfigurasi untuk paket
 *   ini) TIDAK dikirim di payload, supaya sync tidak menciptakan baris
 *   `plan_features` untuk fitur yang sengaja belum diputuskan (lihat
 *   `max_managers` di `PlanSeeder` — API MEMANG tidak memasang baris
 *   apa pun untuknya di paket mana pun, dan editor ini wajib
 *   menghormati itu, bukan menimpanya diam-diam).
 * - `type = 'limit'` → switch "Termasuk" (terpisah dari switch boolean
 *   biasa) + input angka yang hanya aktif saat disertakan. `type =
 *   'boolean'` → satu switch yang sekaligus keterangan sertakan DAN
 *   nilainya (tidak ada ambiguitas nol untuk boolean, beda dari limit).
 * - `value` TIDAK PERNAH diam-diam diisi 0 — admin wajib mengisi angka
 *   sendiri sebelum baris limit yang disertakan bisa disimpan.
 */
export function PlanFeaturesEditor({
  plan,
  allFeatures,
}: {
  plan: AdminPlan;
  allFeatures: { key: string; name: string; type: FeatureType; unit: string | null }[];
}) {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [message, setMessage] = useState<string | null>(null);

  const existingByKey = new Map(plan.features.map((f) => [f.key, f]));
  const [rows, setRows] = useState<Row[]>(() =>
    allFeatures.map((feature) => {
      const existing = existingByKey.get(feature.key);
      return {
        key: feature.key,
        name: feature.name,
        type: feature.type,
        unit: feature.unit,
        // Hanya "disertakan" kalau paket ini SUDAH punya baris
        // `plan_features` untuk key ini. Fitur yang belum pernah
        // dikonfigurasi (mis. `max_managers`, sengaja tanpa baris di
        // paket mana pun) dimulai TIDAK tersertakan — admin harus
        // menyalakannya secara sadar, bukan mewarisi 0 diam-diam.
        included: existing !== undefined,
        value: existing?.value ?? null,
        enabled: existing?.enabled ?? false,
      };
    })
  );

  function updateRow(key: string, patch: Partial<Row>) {
    setRows((prev) => prev.map((row) => (row.key === key ? { ...row, ...patch } : row)));
  }

  async function handleSave() {
    setMessage(null);

    // Validasi klien: baris `limit` yang disertakan WAJIB punya angka.
    // Tidak pernah default ke 0 — nol adalah batas sah ("tidak boleh
    // sama sekali"), beda dari "belum diisi".
    const incomplete = rows.filter(
      (row) => row.type === "limit" && row.included && row.value === null
    );
    if (incomplete.length > 0) {
      const nextErrors: Record<string, string[]> = {};
      for (const row of incomplete) {
        nextErrors[`features.${row.key}.value`] = [
          "Isi batas angka, atau matikan Termasuk kalau fitur ini tidak tersedia di paket ini.",
        ];
      }
      setErrors(nextErrors);
      return;
    }

    setPending(true);
    setErrors({});

    // Baris yang TIDAK disertakan dikecualikan dari payload sepenuhnya
    // — bukan dikirim dengan value 0 atau enabled:false — supaya sync
    // menghapusnya (atau tidak pernah menciptakannya) di
    // `plan_features`. Untuk `boolean`, "tidak disertakan" dan
    // "enabled: false" berarti sama persis bagi `FeatureResolver`
    // (baris hilang dibaca sebagai false) — jadi fitur boolean yang
    // dimatikan TIDAK perlu baris eksplisit, sama seperti limit yang
    // tidak disertakan.
    const payload = rows
      .filter((row) => (row.type === "limit" ? row.included : row.enabled))
      .map((row) => ({
        key: row.key,
        // `enabled` untuk baris `limit` yang dikirim selalu `true` —
        // API (`PlanConfigurationService::syncFeatures`) memaksanya
        // begitu untuk fitur limit yang disertakan, jadi ini hanya
        // menyamai kontrak, bukan sumber keputusannya.
        value: row.type === "limit" ? row.value : null,
        enabled: true,
      }));

    const result = await syncPlanFeaturesAction(plan.id, payload);
    setPending(false);

    if (!result.success) {
      setErrors(result.errors);
      setMessage(result.errors && Object.keys(result.errors).length > 0 ? null : result.message);
      toast.error("Gagal menyimpan batas fitur.");
      return;
    }

    toast.success("Batas fitur disimpan");
    setOpen(false);
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (!next) {
          setErrors({});
          setMessage(null);
        }
      }}
    >
      <DialogTrigger
        render={
          <Button variant="outline" size="sm" className="min-h-11" aria-label={`Atur fitur paket ${plan.name}`} />
        }
      >
        <SlidersHorizontalIcon />
        Fitur
      </DialogTrigger>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Batas fitur — {plan.name}</DialogTitle>
          <DialogDescription>
            Berlaku langsung untuk entitas yang berlangganan paket ini, tanpa deploy.
            Fitur yang Termasuk-nya dimatikan tidak tersedia pada paket {plan.name} —
            beda dengan batas angka bernilai 0, yang berarti tersedia tapi dibatasi
            sama sekali.
          </DialogDescription>
        </DialogHeader>

        {message && (
          <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
            {message}
          </p>
        )}

        <div className="flex max-h-96 flex-col gap-3 overflow-y-auto pr-1">
          {rows.length === 0 ? (
            <p className="text-fc-body-sm text-fc-muted">
              Belum ada fitur di katalog. Tambah fitur lebih dulu di halaman Fitur.
            </p>
          ) : (
            rows.map((row) => (
              <div
                key={row.key}
                className="flex flex-wrap items-center justify-between gap-3 rounded-float border border-fc-line p-3"
              >
                <div>
                  <p className="text-fc-body-sm font-medium text-fc-ink">{row.name}</p>
                  {row.unit && <p className="text-fc-body-sm text-fc-muted">Satuan: {row.unit}</p>}
                </div>

                {row.type === "limit" ? (
                  <div className="flex flex-wrap items-center gap-3">
                    <div className="flex items-center gap-2">
                      <Switch
                        checked={row.included}
                        onCheckedChange={(checked) =>
                          updateRow(row.key, {
                            included: checked,
                            // Mematikan "Termasuk" mengosongkan angkanya —
                            // kalau dinyalakan lagi, admin mengisi ulang,
                            // tidak mewarisi angka lama diam-diam.
                            value: checked ? row.value : null,
                          })
                        }
                        aria-label={`Sertakan ${row.name} di paket ${plan.name}`}
                      />
                      <Label className="text-fc-body-sm text-fc-muted">
                        {row.included ? "Termasuk" : "Tidak tersedia"}
                      </Label>
                    </div>
                    <div>
                      <Input
                        type="number"
                        min={0}
                        inputMode="numeric"
                        disabled={!row.included}
                        value={row.value ?? ""}
                        placeholder={row.included ? "Isi batas" : "—"}
                        onChange={(e) =>
                          updateRow(row.key, {
                            value: e.target.value === "" ? null : Number(e.target.value),
                          })
                        }
                        className="h-11 w-28"
                        aria-label={`Batas ${row.name}`}
                        aria-invalid={Boolean(errors[`features.${row.key}.value`])}
                      />
                      <FieldError messages={errors[`features.${row.key}.value`]} />
                    </div>
                  </div>
                ) : (
                  <div className="flex items-center gap-2">
                    <Switch
                      checked={row.enabled}
                      onCheckedChange={(checked) => updateRow(row.key, { enabled: checked })}
                      aria-label={`Aktifkan ${row.name}`}
                    />
                    <Label className="text-fc-body-sm text-fc-muted">
                      {row.enabled ? "Aktif" : "Nonaktif"}
                    </Label>
                  </div>
                )}
              </div>
            ))
          )}
          <FieldError messages={errors.features} />
        </div>

        <DialogFooter className="-mx-0 -mb-0 rounded-none border-0 bg-transparent p-0">
          <Button type="button" disabled={pending} onClick={handleSave}>
            {pending ? "Menyimpan..." : "Simpan"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
