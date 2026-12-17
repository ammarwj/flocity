"use client";

import { useState, type FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { FieldError } from "@/components/ui/field-error";
import type { PublicFormField } from "@/lib/api/types";

type Value = string | string[];

/** Batas kenyamanan di input; yang menentukan tetap server. */
const MAX_LENGTH: Partial<Record<PublicFormField["type"], number>> = {
  name: 150,
  email: 254,
  phone: 32,
  text: 500,
};
type Status = "idle" | "pending" | "sent";

/**
 * Formulir publik anonim (Phase 4 Tahap 5). Daun client: state isian dan
 * kirim. Susunan isian datang dari server component induknya, jadi HTML
 * mentah sudah memuat semua label sebelum hidrasi.
 *
 * - Validasi dijawab SERVER (`noValidate` di form); pesan per isian tampil
 *   inline di bawah isiannya dengan `aria-invalid`, bukan toast.
 *   Kunci error server berbentuk `data.<id isian>`.
 * - Nilai kosong tidak dikirim. Checkbox dikirim sebagai daftar, hanya
 *   bila ada yang dipilih.
 * - Tidak ada isian unggah berkas — jenis isian adalah daftar tertutup.
 * - Balasan 404 dan 429 ditampilkan sebagai kalimat netral (route
 *   handler yang menerjemahkannya), bukan error mentah.
 * - Setelah sukses isian dikosongkan dari layar dan diganti pesan dari
 *   server (`success_message` pengelola atau bawaan).
 */
export function PublicFormView({
  entitySlug,
  entityName,
  formSlug,
  fields,
}: {
  entitySlug: string;
  entityName: string;
  formSlug: string;
  fields: PublicFormField[];
}) {
  const [values, setValues] = useState<Record<string, Value>>({});
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [formMessage, setFormMessage] = useState<string | null>(null);
  const [status, setStatus] = useState<Status>("idle");
  const [successMessage, setSuccessMessage] = useState("");

  function setValue(id: string, value: Value) {
    setValues((prev) => ({ ...prev, [id]: value }));
  }

  function toggleOption(id: string, option: string) {
    const current = (values[id] as string[] | undefined) ?? [];
    setValue(
      id,
      current.includes(option) ? current.filter((o) => o !== option) : [...current, option]
    );
  }

  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    setStatus("pending");
    setErrors({});
    setFormMessage(null);

    const data: Record<string, Value> = {};
    for (const field of fields) {
      const value = values[field.id];
      if (Array.isArray(value) ? value.length > 0 : typeof value === "string" && value.trim() !== "") {
        data[field.id] = Array.isArray(value) ? value : value.trim();
      }
    }

    const res = await fetch(
      `/api/public-forms/${encodeURIComponent(entitySlug)}/${encodeURIComponent(formSlug)}`,
      {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ data }),
      }
    );

    let payload: { ok: boolean; message?: string; errors?: Record<string, string[]> } = {
      ok: false,
    };
    try {
      payload = await res.json();
    } catch {
      // Badan bukan JSON — jatuh ke pesan generik di bawah.
    }

    if (!payload.ok) {
      setStatus("idle");
      if (payload.errors) {
        setErrors(payload.errors);
        // Kesalahan tingkat formulir (mis. semua kosong) bukan milik satu isian.
        const general = payload.errors.data?.[0];
        if (general) setFormMessage(general);
        else setFormMessage("Ada isian yang perlu diperbaiki. Periksa pesan di bawah tiap isian.");
      } else {
        setFormMessage(payload.message ?? "Formulir belum terkirim. Coba lagi sebentar lagi.");
      }
      return;
    }

    setSuccessMessage(payload.message ?? "Terima kasih, formulir Anda sudah terkirim.");
    setStatus("sent");
  }

  if (status === "sent") {
    return (
      <p role="status" className="text-fc-lead text-fc-ink">
        {successMessage}
      </p>
    );
  }

  return (
    <form onSubmit={handleSubmit} noValidate className="flex flex-col gap-5">
      <p className="text-fc-body-sm text-fc-muted">
        Isian Anda dikirim ke pengelola {entityName} dan hanya dibaca pengelola yang berwenang.
        Kolom bertanda &quot;wajib&quot; harus diisi.
      </p>

      {formMessage && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {formMessage}
        </p>
      )}

      {fields.map((field) => {
        const fieldErrors = errors[`data.${field.id}`];
        const inputId = `f-${field.id}`;
        const describedBy = field.help_text ? `${inputId}-help` : undefined;
        const required = field.is_required ? " (wajib)" : "";
        const invalid = Boolean(fieldErrors);

        const help = field.help_text && (
          <p id={`${inputId}-help`} className="mt-1.5 text-fc-body-sm text-fc-muted">
            {field.help_text}
          </p>
        );

        if (field.type === "radio" || field.type === "checkbox") {
          const isRadio = field.type === "radio";
          const selected = values[field.id];
          return (
            <fieldset key={field.id} aria-describedby={describedBy} className="min-w-0">
              <legend className="text-sm font-medium text-fc-ink">
                {field.label}
                {required}
              </legend>
              {help}
              <div className="mt-2 flex flex-col">
                {(field.options ?? []).map((option) => (
                  <label
                    key={option}
                    className="flex min-h-11 cursor-pointer items-center gap-3 text-fc-body text-fc-ink-soft"
                  >
                    <input
                      type={isRadio ? "radio" : "checkbox"}
                      name={field.id}
                      checked={
                        isRadio
                          ? selected === option
                          : Array.isArray(selected) && selected.includes(option)
                      }
                      onChange={() =>
                        isRadio ? setValue(field.id, option) : toggleOption(field.id, option)
                      }
                      aria-invalid={invalid}
                      className="size-5 shrink-0 accent-fc-primary"
                    />
                    {option}
                  </label>
                ))}
              </div>
              <FieldError messages={fieldErrors} />
            </fieldset>
          );
        }

        return (
          <div key={field.id}>
            <Label htmlFor={inputId}>
              {field.label}
              {required}
            </Label>
            {field.type === "textarea" ? (
              <Textarea
                id={inputId}
                value={(values[field.id] as string | undefined) ?? ""}
                onChange={(e) => setValue(field.id, e.target.value)}
                maxLength={2000}
                aria-invalid={invalid}
                aria-describedby={describedBy}
                className="mt-2"
              />
            ) : (
              <Input
                id={inputId}
                type={
                  field.type === "email"
                    ? "email"
                    : field.type === "phone"
                      ? "tel"
                      : field.type === "date"
                        ? "date"
                        : "text"
                }
                autoComplete={
                  field.type === "name"
                    ? "name"
                    : field.type === "email"
                      ? "email"
                      : field.type === "phone"
                        ? "tel"
                        : "off"
                }
                inputMode={field.type === "phone" ? "tel" : undefined}
                value={(values[field.id] as string | undefined) ?? ""}
                onChange={(e) => setValue(field.id, e.target.value)}
                maxLength={MAX_LENGTH[field.type]}
                aria-invalid={invalid}
                aria-describedby={describedBy}
                className="mt-2"
              />
            )}
            {help}
            <FieldError messages={fieldErrors} />
          </div>
        );
      })}

      <Button type="submit" disabled={status === "pending"} className="self-start">
        {status === "pending" ? "Mengirim..." : "Kirim formulir"}
      </Button>
    </form>
  );
}
