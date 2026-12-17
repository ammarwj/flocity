import type { FormFieldType } from "@/lib/api/types";

/**
 * Nama jenis isian dalam bahasa pengelola. Daftar jenisnya TERTUTUP di
 * API (`FormField::TYPES`, divalidasi `in:` + `CHECK` database) — ini
 * hanya pemetaan label, bukan sumber kebenaran jenis apa yang sah:
 * jenis di luar peta ini jatuh ke nilai mentahnya, tidak ke error.
 */
export const FIELD_TYPE_LABEL: Record<FormFieldType, string> = {
  name: "Nama",
  email: "Email",
  phone: "Nomor telepon",
  text: "Teks singkat",
  textarea: "Teks panjang",
  radio: "Pilih satu",
  checkbox: "Pilih beberapa",
  date: "Tanggal",
};

export const FIELD_TYPE_ORDER: FormFieldType[] = [
  "name",
  "email",
  "phone",
  "text",
  "textarea",
  "radio",
  "checkbox",
  "date",
];

/** Jenis yang butuh daftar pilihan — mencerminkan `FormField::OPTION_TYPES`. */
export function fieldTypeUsesOptions(type: FormFieldType): boolean {
  return type === "radio" || type === "checkbox";
}
