"use client";

import { useRef, useState, type FormEvent } from "react";
import Link from "next/link";
import { Check } from "lucide-react";
import { cn } from "@/lib/cn";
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
  profileHref,
}: {
  entitySlug: string;
  entityName: string;
  formSlug: string;
  fields: PublicFormField[];
  profileHref: string;
}) {
  const [values, setValues] = useState<Record<string, Value>>({});
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [formMessage, setFormMessage] = useState<string | null>(null);
  const [status, setStatus] = useState<Status>("idle");
  const [successMessage, setSuccessMessage] = useState("");
  const formRef = useRef<HTMLFormElement>(null);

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
        // Tombol kirim ada di bawah; pesannya di atas. Pindahkan fokus ke
        // isian pertama yang salah supaya orang tidak mengira tidak terjadi apa-apa.
        requestAnimationFrame(() => {
          formRef.current
            ?.querySelector<HTMLElement>('[aria-invalid="true"]')
            ?.focus();
        });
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
      <div role="status" className="flex flex-col items-start gap-4 py-4">
        <span className="grid size-12 place-items-center rounded-icon bg-fc-ok-bg text-fc-ok-ink">
          <Check className="size-6" aria-hidden />
        </span>
        <div>
          <h2 className="text-[28px] font-bold tracking-[-0.8px] text-fc-ink">Formulir terkirim</h2>
          <p className="mt-2 max-w-[52ch] text-fc-lead text-fc-ink-soft">{successMessage}</p>
        </div>
        <Button variant="outline" render={<Link href={profileHref} />}>
          Kembali ke profil {entityName}
        </Button>
      </div>
    );
  }

  return (
    <form ref={formRef} onSubmit={handleSubmit} noValidate className="flex flex-col gap-7 max-[900px]:gap-6">

      {formMessage && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {formMessage}
        </p>
      )}

      {fields.map((field) => {
        const fieldErrors = errors[`data.${field.id}`];
        const inputId = `f-${field.id}`;
        const describedBy = field.help_text ? `${inputId}-help` : undefined;
        const required = field.is_required ? <RequiredMark /> : null;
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
              <legend className="flex items-baseline gap-2 text-fc-body font-semibold text-fc-ink">
                {field.label}
                {required}
              </legend>
              {help}
              {/*
                Pilihan sebagai ubin yang bisa diketuk, bukan bulatan 16px
                bawaan browser: di ponsel seluruh ubin adalah target
                sentuhnya. Input aslinya tetap ada (keyboard, pembaca
                layar), hanya disembunyikan secara visual.
              */}
              <div className="mt-3 grid grid-cols-[repeat(auto-fit,minmax(140px,1fr))] gap-2.5">
                {(field.options ?? []).map((option) => (
                  <label
                    key={option}
                    className={cn(
                      "relative flex min-h-12 cursor-pointer items-center gap-3 rounded-float border border-fc-line bg-fc-surface px-4 py-2.5 text-fc-body text-fc-ink-soft transition-colors duration-200 hover:border-fc-step has-checked:border-fc-primary has-checked:bg-fc-tint-default has-checked:text-fc-ink has-focus-visible:outline-3 has-focus-visible:outline-offset-3 has-focus-visible:outline-fc-primary",
                      invalid && "border-fc-danger-cta/60"
                    )}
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
                      className="peer sr-only"
                    />
                    <span
                      aria-hidden
                      className={cn(
                        "grid size-5 shrink-0 place-items-center border-2 border-fc-step bg-fc-surface text-white transition-colors duration-200 peer-checked:border-fc-primary peer-checked:bg-fc-primary [&>*]:opacity-0 peer-checked:[&>*]:opacity-100",
                        isRadio ? "rounded-full" : "rounded-[6px]"
                      )}
                    >
                      {isRadio ? (
                        <span className="size-2 rounded-full bg-white" />
                      ) : (
                        <Check className="size-3.5" strokeWidth={3} />
                      )}
                    </span>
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
            <Label htmlFor={inputId} className="items-baseline text-fc-body font-semibold leading-normal text-fc-ink">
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

      <div className="flex flex-col gap-3 border-t border-fc-line pt-6">
        <Button type="submit" size="lg" disabled={status === "pending"} className="self-start max-[900px]:self-stretch">
          {status === "pending" ? "Mengirim..." : "Kirim formulir"}
        </Button>
        <p className="text-fc-body-sm text-fc-muted">
          Isian Anda hanya dibaca pengelola {entityName} yang berwenang dan tidak tampil di profil publik.
        </p>
      </div>
    </form>
  );
}

/** "wajib" kecil di samping label — terbaca, tapi tidak bersaing dengan labelnya. */
function RequiredMark() {
  return <span className="text-fc-body-sm font-normal text-fc-muted">wajib</span>;
}
