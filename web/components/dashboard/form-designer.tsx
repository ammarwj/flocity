"use client";

import { useRef, useState, type FormEvent } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { toast } from "sonner";
import { ArrowDownIcon, ArrowUpIcon, PlusIcon, Trash2Icon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Switch } from "@/components/ui/switch";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { FieldError } from "@/components/ui/field-error";
import {
  FIELD_TYPE_LABEL,
  FIELD_TYPE_ORDER,
  fieldTypeUsesOptions,
} from "@/lib/form-field-types";
import type { EntityDashboard, EntityForm, EntityFormField, FormFieldType } from "@/lib/api/types";

type ApiErrorPayload = {
  ok: false;
  message?: string;
  errors?: Record<string, string[]>;
  feature?: string;
  limit?: number;
};

type Row = {
  /** Kunci lokal React; BUKAN id server. */
  key: string;
  /** Id server — hanya ada pada field yang sudah tersimpan. */
  id?: string;
  type: FormFieldType;
  label: string;
  help_text: string;
  is_required: boolean;
  optionsText: string;
};

function rowFromField(field: EntityFormField): Row {
  return {
    key: field.id,
    id: field.id,
    type: field.type,
    label: field.label,
    help_text: field.help_text ?? "",
    is_required: field.is_required,
    optionsText: (field.options ?? []).join("\n"),
  };
}

function parseOptions(text: string): string[] {
  return text
    .split("\n")
    .map((line) => line.trim())
    .filter((line) => line !== "");
}

/**
 * Perancang formulir (Phase 4 Tahap 5). Dua penyimpanan terpisah karena
 * dua endpoint terpisah: pengaturan (`PUT .../forms/{id}`) dan SELURUH
 * susunan isian sekaligus (`PUT .../forms/{id}/fields`) — susunan adalah
 * satu keputusan, bukan CRUD per isian.
 *
 * Tidak ada jenis "unggah berkas": jenis isian adalah daftar tertutup di
 * API (keputusan produk 2026-12-10), dan select ini hanya menawarkan
 * jenis yang API terima.
 *
 * Gate: `form.can_edit` menentukan apakah perancang atau tampilan baca
 * saja yang muncul; `form_fields_limit` dari server menentukan apakah
 * "Tambah isian" ada. Penolakan server (403 batas/izin, 422) tetap
 * ditangani — inline untuk 422, panel untuk batas paket.
 */
export function FormDesigner({
  entity,
  form,
}: {
  entity: Pick<EntityDashboard, "id" | "form_fields_limit" | "can_manage_forms">;
  form: EntityForm;
}) {
  const router = useRouter();
  const keyCounter = useRef(0);
  const nextKey = () => `new-${++keyCounter.current}`;

  const [settings, setSettings] = useState({
    name: form.name,
    description: form.description ?? "",
    success_message: form.success_message ?? "",
    is_active: form.is_active,
  });
  const [settingsErrors, setSettingsErrors] = useState<Record<string, string[]>>({});
  const [settingsPending, setSettingsPending] = useState(false);

  const [rows, setRows] = useState<Row[]>((form.fields ?? []).map(rowFromField));
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [fieldsPending, setFieldsPending] = useState(false);
  const [fieldsDirty, setFieldsDirty] = useState(false);
  const [limitMessage, setLimitMessage] = useState<string | null>(null);

  const [deleteOpen, setDeleteOpen] = useState(false);
  const [deletePending, setDeletePending] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const fieldsLimit = entity.form_fields_limit;
  const atFieldsLimit = fieldsLimit > 0 && rows.length >= fieldsLimit;
  const hasSubmissions = (form.submissions_count ?? 0) > 0;

  function updateRow(key: string, patch: Partial<Row>) {
    setRows((prev) => prev.map((row) => (row.key === key ? { ...row, ...patch } : row)));
    setFieldsDirty(true);
  }

  function addRow() {
    setRows((prev) => [
      ...prev,
      {
        key: nextKey(),
        type: "text",
        label: "",
        help_text: "",
        is_required: false,
        optionsText: "",
      },
    ]);
    setFieldsDirty(true);
  }

  function removeRow(key: string) {
    setRows((prev) => prev.filter((row) => row.key !== key));
    setFieldsDirty(true);
  }

  function moveRow(index: number, direction: -1 | 1) {
    setRows((prev) => {
      const target = index + direction;
      if (target < 0 || target >= prev.length) return prev;
      const next = [...prev];
      [next[index], next[target]] = [next[target], next[index]];
      return next;
    });
    setFieldsDirty(true);
  }

  async function saveSettings(event: FormEvent) {
    event.preventDefault();
    setSettingsPending(true);
    setSettingsErrors({});

    const res = await fetch(`/api/entities/${entity.id}/forms/${form.id}`, {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        name: settings.name.trim(),
        description: settings.description.trim() || null,
        success_message: settings.success_message.trim() || null,
        is_active: settings.is_active,
      }),
    });
    const payload = (await res.json()) as { ok: true } | ApiErrorPayload;
    setSettingsPending(false);

    if (!payload.ok) {
      if (payload.errors) {
        setSettingsErrors(payload.errors);
        return;
      }
      toast.error(payload.message ?? "Gagal menyimpan pengaturan formulir.");
      return;
    }

    toast.success("Pengaturan formulir disimpan");
    router.refresh();
  }

  async function saveFields() {
    setFieldsPending(true);
    setFieldErrors({});
    setLimitMessage(null);

    const res = await fetch(`/api/entities/${entity.id}/forms/${form.id}/fields`, {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        fields: rows.map((row) => ({
          ...(row.id ? { id: row.id } : {}),
          type: row.type,
          label: row.label.trim(),
          help_text: row.help_text.trim() || null,
          is_required: row.is_required,
          ...(fieldTypeUsesOptions(row.type) ? { options: parseOptions(row.optionsText) } : {}),
        })),
      }),
    });
    const payload = (await res.json()) as { ok: true; data: EntityForm } | ApiErrorPayload;
    setFieldsPending(false);

    if (!payload.ok) {
      if (payload.feature) {
        setLimitMessage(payload.message ?? "Paket Anda belum mencakup isian sebanyak ini.");
        return;
      }
      if (payload.errors) {
        setFieldErrors(payload.errors);
        return;
      }
      toast.error(payload.message ?? "Gagal menyimpan susunan isian.");
      return;
    }

    setRows((payload.data.fields ?? []).map(rowFromField));
    setFieldsDirty(false);
    toast.success("Susunan isian disimpan");
    router.refresh();
  }

  async function handleDelete() {
    setDeletePending(true);
    setDeleteError(null);

    const res = await fetch(`/api/entities/${entity.id}/forms/${form.id}`, { method: "DELETE" });
    const payload = (await res.json()) as { ok: true } | ApiErrorPayload;
    setDeletePending(false);

    if (!payload.ok) {
      setDeleteError(
        payload.errors?.form?.[0] ?? payload.message ?? "Gagal menghapus formulir."
      );
      return;
    }

    toast.success("Formulir dihapus");
    router.push(`/dashboard/entitas/${entity.id}/formulir`);
  }

  // --- Tampilan baca saja ---------------------------------------------
  if (!form.can_edit) {
    return (
      <div className="flex flex-col gap-4">
        <p className="text-fc-body-sm text-fc-muted">
          Anda bisa melihat susunan formulir ini, tetapi tidak mengubahnya.
        </p>
        {rows.length === 0 ? (
          <p className="text-fc-body text-fc-muted">Formulir ini belum punya isian.</p>
        ) : (
          <ol className="flex flex-col gap-2">
            {rows.map((row) => (
              <li key={row.key} className="rounded-float border border-fc-line px-4 py-3">
                <span className="text-fc-body font-medium text-fc-ink">{row.label}</span>
                <span className="ml-2 text-fc-body-sm text-fc-muted">
                  {FIELD_TYPE_LABEL[row.type] ?? row.type}
                  {row.is_required ? ", wajib diisi" : ""}
                </span>
              </li>
            ))}
          </ol>
        )}
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-10">
      {/* --- Pengaturan --- */}
      <section aria-labelledby="pengaturan-heading">
        <h2 id="pengaturan-heading" className="text-fc-h3-card font-semibold text-fc-ink">
          Pengaturan
        </h2>
        <form onSubmit={saveSettings} noValidate className="mt-4 flex max-w-[640px] flex-col gap-4">
          <div>
            <Label htmlFor="setting-name">Nama formulir</Label>
            <Input
              id="setting-name"
              value={settings.name}
              maxLength={120}
              onChange={(e) => setSettings((s) => ({ ...s, name: e.target.value }))}
              aria-invalid={Boolean(settingsErrors.name)}
              className="mt-2"
            />
            <FieldError messages={settingsErrors.name} />
          </div>
          <div>
            <Label htmlFor="setting-description">Keterangan (opsional)</Label>
            <Textarea
              id="setting-description"
              value={settings.description}
              maxLength={1000}
              onChange={(e) => setSettings((s) => ({ ...s, description: e.target.value }))}
              aria-invalid={Boolean(settingsErrors.description)}
              className="mt-2"
            />
            <FieldError messages={settingsErrors.description} />
          </div>
          <div>
            <Label htmlFor="setting-success">Pesan setelah terkirim (opsional)</Label>
            <Textarea
              id="setting-success"
              value={settings.success_message}
              maxLength={500}
              onChange={(e) => setSettings((s) => ({ ...s, success_message: e.target.value }))}
              aria-invalid={Boolean(settingsErrors.success_message)}
              className="mt-2 min-h-16"
              placeholder="Kosongkan untuk memakai pesan bawaan."
            />
            <FieldError messages={settingsErrors.success_message} />
          </div>
          <div className="flex items-center gap-3">
            <Switch
              id="setting-active"
              checked={settings.is_active}
              onCheckedChange={(checked) => setSettings((s) => ({ ...s, is_active: checked }))}
              aria-labelledby="setting-active-label"
            />
            <div>
              <p id="setting-active-label" className="text-fc-body font-medium text-fc-ink">
                Menerima kiriman
              </p>
              <p className="text-fc-body-sm text-fc-muted">
                Kalau dimatikan, formulir hilang dari profil publik. Kiriman yang sudah masuk tetap
                tersimpan.
              </p>
            </div>
          </div>
          <Button type="submit" disabled={settingsPending} className="self-start">
            {settingsPending ? "Menyimpan..." : "Simpan pengaturan"}
          </Button>
        </form>
      </section>

      {/* --- Isian --- */}
      <section aria-labelledby="isian-heading">
        <div className="flex flex-wrap items-baseline justify-between gap-2">
          <h2 id="isian-heading" className="text-fc-h3-card font-semibold text-fc-ink">
            Isian
          </h2>
          {fieldsLimit > 0 && (
            <p className="text-fc-body-sm text-fc-muted">
              <span className="tabular-nums font-medium text-fc-ink">{rows.length}</span> dari{" "}
              <span className="tabular-nums">{fieldsLimit}</span> isian terpakai
            </p>
          )}
        </div>

        {rows.length === 0 && (
          <p className="mt-3 text-fc-body text-fc-muted">
            Formulir ini belum punya isian, jadi pengunjung belum bisa membukanya. Tambahkan
            isian pertama.
          </p>
        )}

        {limitMessage && (
          <div className="mt-4 flex flex-wrap items-center gap-3 rounded-float bg-fc-danger-bg px-4 py-3">
            <p className="text-fc-body-sm text-fc-danger-cta">{limitMessage}</p>
            <Button variant="outline" size="sm" className="min-h-11" render={<Link href="/paket" />}>
              Lihat paket
            </Button>
          </div>
        )}

        <FieldError messages={fieldErrors.fields} />

        <ol className="mt-4 flex flex-col gap-3">
          {rows.map((row, index) => {
            const err = (name: string) => fieldErrors[`fields.${index}.${name}`];
            const labelId = `field-label-${row.key}`;
            return (
              <li key={row.key} className="rounded-float border border-fc-line p-4">
                <div className="flex flex-wrap items-start gap-3">
                  <div className="min-w-0 flex-1 basis-56">
                    <Label htmlFor={labelId}>Pertanyaan</Label>
                    <Input
                      id={labelId}
                      value={row.label}
                      maxLength={150}
                      onChange={(e) => updateRow(row.key, { label: e.target.value })}
                      aria-invalid={Boolean(err("label"))}
                      className="mt-2"
                    />
                    <FieldError messages={err("label")} />
                  </div>
                  <div className="w-full sm:w-48">
                    <Label htmlFor={`field-type-${row.key}`}>Jenis isian</Label>
                    <Select
                      value={row.type}
                      onValueChange={(value) =>
                        updateRow(row.key, { type: value as FormFieldType })
                      }
                    >
                      <SelectTrigger
                        id={`field-type-${row.key}`}
                        className="mt-2 w-full"
                        aria-invalid={Boolean(err("type"))}
                      >
                        <SelectValue>{FIELD_TYPE_LABEL[row.type] ?? row.type}</SelectValue>
                      </SelectTrigger>
                      <SelectContent>
                        {FIELD_TYPE_ORDER.map((type) => (
                          <SelectItem key={type} value={type}>
                            {FIELD_TYPE_LABEL[type]}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    <FieldError messages={err("type")} />
                  </div>
                </div>

                <div className="mt-3">
                  <Label htmlFor={`field-help-${row.key}`}>Petunjuk (opsional)</Label>
                  <Input
                    id={`field-help-${row.key}`}
                    value={row.help_text}
                    maxLength={255}
                    onChange={(e) => updateRow(row.key, { help_text: e.target.value })}
                    aria-invalid={Boolean(err("help_text"))}
                    className="mt-2"
                  />
                  <FieldError messages={err("help_text")} />
                </div>

                {fieldTypeUsesOptions(row.type) && (
                  <div className="mt-3">
                    <Label htmlFor={`field-options-${row.key}`}>Pilihan (satu per baris)</Label>
                    <Textarea
                      id={`field-options-${row.key}`}
                      value={row.optionsText}
                      onChange={(e) => updateRow(row.key, { optionsText: e.target.value })}
                      aria-invalid={Boolean(err("options"))}
                      className="mt-2 min-h-24"
                      placeholder={"Pilihan pertama\nPilihan kedua"}
                    />
                    <FieldError messages={err("options")} />
                  </div>
                )}

                <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                  <div className="flex items-center gap-3">
                    <Switch
                      checked={row.is_required}
                      onCheckedChange={(checked) => updateRow(row.key, { is_required: checked })}
                      aria-label={`Wajib diisi: ${row.label || "isian ini"}`}
                    />
                    <span className="text-fc-body-sm text-fc-ink-soft">Wajib diisi</span>
                  </div>
                  <div className="flex items-center gap-1">
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      disabled={index === 0}
                      onClick={() => moveRow(index, -1)}
                      aria-label={`Naikkan isian ${index + 1}`}
                    >
                      <ArrowUpIcon />
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      disabled={index === rows.length - 1}
                      onClick={() => moveRow(index, 1)}
                      aria-label={`Turunkan isian ${index + 1}`}
                    >
                      <ArrowDownIcon />
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      onClick={() => removeRow(row.key)}
                      aria-label={`Hapus isian ${index + 1}`}
                    >
                      <Trash2Icon />
                    </Button>
                  </div>
                </div>
              </li>
            );
          })}
        </ol>

        <div className="mt-4 flex flex-wrap items-center gap-3">
          {!atFieldsLimit && fieldsLimit > 0 && (
            <Button type="button" variant="outline" onClick={addRow}>
              <PlusIcon />
              Tambah isian
            </Button>
          )}
          {atFieldsLimit && (
            <p className="text-fc-body-sm text-fc-muted">
              Batas isian paket ini sudah terpakai.{" "}
              <Link href="/paket" className="font-medium text-fc-primary hover:underline">
                Lihat paket
              </Link>
            </p>
          )}
          <Button type="button" disabled={fieldsPending || !fieldsDirty} onClick={saveFields}>
            {fieldsPending ? "Menyimpan..." : "Simpan susunan isian"}
          </Button>
        </div>
      </section>

      {/* --- Hapus --- */}
      <section aria-labelledby="hapus-heading">
        <h2 id="hapus-heading" className="text-fc-h3-card font-semibold text-fc-ink">
          Hapus formulir
        </h2>
        {hasSubmissions ? (
          <p className="mt-2 max-w-[640px] text-fc-body-sm text-fc-muted">
            Formulir yang sudah menerima kiriman tidak bisa dihapus. Matikan &quot;Menerima
            kiriman&quot; di atas supaya formulir tidak tampil lagi.
          </p>
        ) : (
          <>
            <p className="mt-2 max-w-[640px] text-fc-body-sm text-fc-muted">
              Formulir yang belum menerima kiriman bisa dihapus. Ini tidak bisa dibatalkan.
            </p>
            <Button
              type="button"
              variant="outline"
              className="mt-3"
              onClick={() => {
                setDeleteError(null);
                setDeleteOpen(true);
              }}
            >
              <Trash2Icon />
              Hapus formulir
            </Button>
          </>
        )}
      </section>

      <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
        <DialogContent className="sm:max-w-sm">
          <DialogHeader>
            <DialogTitle>Hapus formulir ini?</DialogTitle>
            <DialogDescription>
              &quot;{form.name}&quot; dan susunan isiannya akan hilang. Ini tidak bisa dibatalkan.
            </DialogDescription>
          </DialogHeader>
          {deleteError && (
            <p role="alert" className="text-fc-body-sm text-fc-danger-cta">
              {deleteError}
            </p>
          )}
          <DialogFooter>
            <Button type="button" variant="danger" disabled={deletePending} onClick={handleDelete}>
              {deletePending ? "Menghapus..." : "Hapus formulir"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
