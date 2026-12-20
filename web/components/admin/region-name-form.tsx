"use client";

import { useActionState, useEffect } from "react";
import { toast } from "sonner";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { updateRegionNameAction } from "@/app/admin/wilayah/actions";
// Nilai awal dari modul BIASA, bukan berkas `"use server"` — lihat
// `form-state.ts` untuk alasannya.
import { initialRegionFormState } from "@/app/admin/wilayah/form-state";

const LEVEL_LABEL: Record<string, string> = {
  provinces: "Provinsi",
  regencies: "Kabupaten/Kota",
  districts: "Kecamatan",
  villages: "Desa/Kelurahan",
};

/**
 * Ubah nama wilayah by code. Tidak ada pencarian/daftar di sini — API
 * admin wilayah hanya punya `PUT /regions/{level}/{code}`, tidak ada
 * endpoint untuk menelusuri kode (lihat docblock actions.ts). Operator
 * perlu tahu kode wilayahnya dulu (dari endpoint publik berjenjang
 * `/api/regions/...` atau dari sumber data wilayah lain).
 */
export function RegionNameForm() {
  const [state, formAction, pending] = useActionState(
    updateRegionNameAction,
    initialRegionFormState
  );

  useEffect(() => {
    if (state.result) toast.success("Nama wilayah diubah");
  }, [state.result]);

  return (
    <form
      action={formAction}
      className="flex flex-col gap-5 lg:grid lg:grid-cols-[220px_200px_minmax(0,1fr)_auto] lg:items-start"
    >
      {/* Satu baris di layar lebar (jenjang → kode → nama → simpan), urutan yang
          sama dengan cara operator membacanya. Pesan hasil merentang penuh. */}
      {state.message && (
        <p role="alert" className="lg:col-span-full rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {state.message}
        </p>
      )}

      {state.result && (
        <p className="lg:col-span-full rounded-float bg-fc-ok-bg px-4 py-3 text-fc-body-sm text-fc-ok-ink">
          {state.result.code} diubah menjadi &ldquo;{state.result.name}&rdquo;.
        </p>
      )}

      <div>
        <Label htmlFor="level">Jenjang wilayah</Label>
        <Select
          name="level"
          defaultValue="provinces"
          items={Object.entries(LEVEL_LABEL).map(([value, label]) => ({ value, label }))}
        >
          <SelectTrigger id="level" className="mt-2 w-full">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {Object.entries(LEVEL_LABEL).map(([value, label]) => (
              <SelectItem key={value} value={value}>
                {label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div>
        <Label htmlFor="code">Kode wilayah</Label>
        <Input
          id="code"
          name="code"
          required
          placeholder="Contoh: 53"
          className="mt-2"
          aria-invalid={Boolean(state.errors.code)}
        />
        <FieldError messages={state.errors.code} />
      </div>

      <div>
        <Label htmlFor="name">Nama baru</Label>
        <Input
          id="name"
          name="name"
          required
          className="mt-2"
          aria-invalid={Boolean(state.errors.name)}
        />
        <FieldError messages={state.errors.name} />
      </div>

      <Button type="submit" disabled={pending} className="self-start lg:mt-7">
        {pending ? "Menyimpan..." : "Simpan"}
      </Button>
    </form>
  );
}
