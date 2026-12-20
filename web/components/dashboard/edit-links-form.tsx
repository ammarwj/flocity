"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { PlusIcon, Trash2Icon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Button } from "@/components/ui/button";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import type { EntityLinkAuthed, EntityLinkType } from "@/lib/api/types";
import { updateLinksAction, type UpdateLinksState } from "@/app/dashboard/entitas/[ulid]/kontak/actions";

const initialState: UpdateLinksState = { errors: {}, message: null, success: false };

const LINK_TYPES: { value: EntityLinkType; label: string }[] = [
  { value: "phone", label: "Telepon" },
  { value: "whatsapp", label: "WhatsApp" },
  { value: "email", label: "Email" },
  { value: "website", label: "Situs web" },
  { value: "instagram", label: "Instagram" },
  { value: "facebook", label: "Facebook" },
  { value: "tiktok", label: "TikTok" },
  { value: "youtube", label: "YouTube" },
  { value: "x", label: "X" },
];

type Row = { key: number; type: EntityLinkType; value: string; label: string };

/**
 * Baris kontak dinamis — tambah/hapus/ubah, submit mengirim ULANG
 * seluruh daftar (replace penuh, kontrak §6: array kosong `[]` valid dan
 * menghapus semua). `key` lokal (bukan index array) dipakai sebagai React
 * key supaya menghapus baris di tengah tidak menggeser identitas input
 * baris lain.
 */
export function EditLinksForm({ ulid, links }: { ulid: string; links: EntityLinkAuthed[] }) {
  const action = updateLinksAction.bind(null, ulid);
  const [state, formAction, pending] = useActionState(action, initialState);

  const [rows, setRows] = useState<Row[]>(
    links.length > 0
      ? links.map((link, index) => ({ key: index, type: link.type, value: link.value, label: link.label ?? "" }))
      : [{ key: 0, type: "whatsapp", value: "", label: "" }]
  );
  const [nextKey, setNextKey] = useState(rows.length);

  useEffect(() => {
    if (state.success) toast.success("Tersimpan");
  }, [state.success]);

  function addRow() {
    setRows((prev) => [...prev, { key: nextKey, type: "whatsapp", value: "", label: "" }]);
    setNextKey((key) => key + 1);
  }

  function removeRow(key: number) {
    setRows((prev) => prev.filter((row) => row.key !== key));
  }

  function updateRow(key: number, field: "type" | "value" | "label", fieldValue: string) {
    setRows((prev) =>
      prev.map((row) => (row.key === key ? { ...row, [field]: fieldValue } : row))
    );
  }

  return (
    <form action={formAction} className="flex flex-col gap-5">
      {state.message && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {state.message}
        </p>
      )}

      <div className="flex flex-col gap-4">
        {rows.map((row, index) => (
          <div
            key={row.key}
            className="flex flex-wrap items-end gap-3 rounded-float border border-fc-line p-4 lg:grid lg:grid-cols-[200px_minmax(0,1.4fr)_minmax(0,1fr)_auto]"
          >
            <div className="basis-40">
              <Label htmlFor={`type-${row.key}`}>Jenis</Label>
              <Select
                value={row.type}
                items={LINK_TYPES}
                onValueChange={(value) => updateRow(row.key, "type", value ?? "whatsapp")}
              >
                <SelectTrigger id={`type-${row.key}`} className="mt-2 w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {LINK_TYPES.map((item) => (
                    <SelectItem key={item.value} value={item.value}>
                      {item.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <input type="hidden" name="type" value={row.type} />
            </div>

            <div className="flex-1 basis-56">
              <Label htmlFor={`value-${row.key}`}>Nilai</Label>
              <Input
                id={`value-${row.key}`}
                name="value"
                value={row.value}
                onChange={(event) => updateRow(row.key, "value", event.target.value)}
                placeholder={valuePlaceholder(row.type)}
                className="mt-2"
                aria-invalid={Boolean(state.errors[`links.${index}.value`])}
              />
            </div>

            <div className="basis-40">
              <Label htmlFor={`label-${row.key}`}>Label (opsional)</Label>
              <Input
                id={`label-${row.key}`}
                name="label"
                value={row.label}
                onChange={(event) => updateRow(row.key, "label", event.target.value)}
                className="mt-2"
              />
            </div>

            <Button
              type="button"
              variant="ghost"
              size="icon"
              aria-label="Hapus baris kontak ini"
              onClick={() => removeRow(row.key)}
            >
              <Trash2Icon />
            </Button>
          </div>
        ))}
      </div>

      <Button type="button" variant="outline" onClick={addRow} className="self-start">
        <PlusIcon />
        Tambah kontak
      </Button>

      <Button type="submit" size="lg" disabled={pending} className="self-start">
        {pending ? "Menyimpan..." : "Simpan"}
      </Button>
    </form>
  );
}

function valuePlaceholder(type: EntityLinkType): string {
  switch (type) {
    case "phone":
    case "whatsapp":
      return "08123456789";
    case "email":
      return "nama@contoh.id";
    case "website":
      return "https://contoh.id";
    default:
      return "https://...";
  }
}
