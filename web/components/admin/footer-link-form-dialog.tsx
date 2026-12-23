"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { PencilIcon, PlusIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/field-error";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { createFooterLinkAction, updateFooterLinkAction } from "@/app/admin/tautan-footer/actions";
import { initialFooterLinkFormState } from "@/app/admin/tautan-footer/form-state";
import { FOOTER_LINK_TYPE_LABELS, isSocialType } from "@/lib/footer-links";
import type { AdminFooterLink } from "@/lib/api/admin-types";
import type { FooterLinkType } from "@/lib/api/types";

const TYPE_ORDER: FooterLinkType[] = [
  "instagram",
  "facebook",
  "tiktok",
  "youtube",
  "x",
  "threads",
  "whatsapp",
  "phone",
  "email",
  "address",
  "link",
];

/**
 * Isian `value` berganti bentuk menurut jenis: label, contoh, dan
 * keyboard ponselnya. Hanya kenyamanan; aturan sebenarnya (https, angka,
 * email) ditegakkan `StoreFooterLinkRequest` dan pesannya tampil inline.
 */
function valueField(type: FooterLinkType): {
  label: string;
  placeholder: string;
  inputType: "url" | "tel" | "email" | "text";
  hint: string;
} {
  if (isSocialType(type)) {
    return {
      label: `Alamat profil ${FOOTER_LINK_TYPE_LABELS[type]}`,
      placeholder: "https://",
      inputType: "url",
      hint: "Tampil sebagai ikon di bawah nama Flocity.",
    };
  }
  switch (type) {
    case "whatsapp":
    case "phone":
      return {
        label: type === "whatsapp" ? "Nomor WhatsApp" : "Nomor telepon",
        placeholder: "+62 812 3456 7890",
        inputType: "tel",
        hint: "Tampil di kolom Hubungi kami, bisa langsung diketuk.",
      };
    case "email":
      return {
        label: "Alamat email",
        placeholder: "halo@flocity.id",
        inputType: "email",
        hint: "Tampil di kolom Hubungi kami.",
      };
    case "address":
      return {
        label: "Alamat",
        placeholder: "Jalan, kelurahan, kota",
        inputType: "text",
        hint: "Tampil sebagai teks di kolom Hubungi kami.",
      };
    default:
      return {
        label: "Alamat tautan",
        placeholder: "https://",
        inputType: "url",
        hint: "Tampil di baris paling bawah footer, di samping Peta situs.",
      };
  }
}

export function FooterLinkFormDialog({ mode, link }: { mode: "create" | "edit"; link?: AdminFooterLink }) {
  const [open, setOpen] = useState(false);
  const [type, setType] = useState<FooterLinkType>(link?.type ?? "instagram");
  const action = mode === "create" ? createFooterLinkAction : updateFooterLinkAction.bind(null, link!.ulid);
  const [state, formAction, pending] = useActionState(action, initialFooterLinkFormState);
  const field = valueField(type);
  const labelRequired = type === "link";

  useEffect(() => {
    if (!state.success) return;
    toast.success(mode === "create" ? "Tautan ditambahkan" : "Tersimpan");
    queueMicrotask(() => setOpen(false));
  }, [state, mode]);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={
          mode === "create" ? (
            <Button variant="accent" />
          ) : (
            <Button
              variant="outline"
              size="sm"
              className="min-h-11"
              aria-label={`Ubah ${FOOTER_LINK_TYPE_LABELS[link!.type]}: ${link!.label ?? link!.value}`}
            />
          )
        }
      >
        {mode === "create" ? (
          <>
            <PlusIcon />
            Tambah tautan
          </>
        ) : (
          <PencilIcon />
        )}
      </DialogTrigger>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{mode === "create" ? "Tambah tautan" : "Ubah tautan"}</DialogTitle>
          <DialogDescription>
            Tampil di footer setiap halaman publik sebagai kanal resmi Flocity.
          </DialogDescription>
        </DialogHeader>

        <form action={formAction} className="flex flex-col gap-4">
          {state.message && (
            <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
              {state.message}
            </p>
          )}

          <div>
            <Label htmlFor="fl-type">Jenis</Label>
            <Select
              name="type"
              value={type}
              onValueChange={(value) => setType((value ?? "instagram") as FooterLinkType)}
            >
              <SelectTrigger id="fl-type" className="mt-2 w-full" aria-invalid={Boolean(state.errors.type)}>
                <SelectValue>{FOOTER_LINK_TYPE_LABELS[type]}</SelectValue>
              </SelectTrigger>
              <SelectContent>
                {TYPE_ORDER.map((item) => (
                  <SelectItem key={item} value={item}>
                    {FOOTER_LINK_TYPE_LABELS[item]}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <FieldError messages={state.errors.type} />
          </div>

          <div>
            <Label htmlFor="fl-value">{field.label}</Label>
            <Input
              id="fl-value"
              name="value"
              type={field.inputType}
              required
              maxLength={255}
              placeholder={field.placeholder}
              defaultValue={link?.value}
              className="mt-2"
              aria-invalid={Boolean(state.errors.value)}
              aria-describedby="fl-value-hint"
            />
            <p id="fl-value-hint" className="mt-1 text-fc-body-sm text-fc-muted">
              {field.hint}
            </p>
            <FieldError messages={state.errors.value} />
          </div>

          <div>
            <Label htmlFor="fl-label">{labelRequired ? "Nama tautan" : "Nama tampilan (opsional)"}</Label>
            <Input
              id="fl-label"
              name="label"
              required={labelRequired}
              maxLength={60}
              placeholder={labelRequired ? "Kebijakan privasi" : "Layanan pelanggan"}
              defaultValue={link?.label ?? ""}
              className="mt-2"
              aria-invalid={Boolean(state.errors.label)}
            />
            {!labelRequired && (
              <p className="mt-1 text-fc-body-sm text-fc-muted">
                {isSocialType(type)
                  ? "Dibacakan pembaca layar bersama nama media sosialnya."
                  : "Kalau diisi, teks ini yang tampil menggantikan isian di atas."}
              </p>
            )}
            <FieldError messages={state.errors.label} />
          </div>

          <div>
            <Label htmlFor="fl-sort-order">Urutan tampil</Label>
            <Input
              id="fl-sort-order"
              name="sort_order"
              type="number"
              min={0}
              defaultValue={link?.sort_order ?? 0}
              className="mt-2 max-w-[160px]"
              aria-invalid={Boolean(state.errors.sort_order)}
            />
            <p className="mt-1 text-fc-body-sm text-fc-muted">Angka kecil tampil lebih dulu.</p>
            <FieldError messages={state.errors.sort_order} />
          </div>

          <div className="flex min-h-11 items-center gap-2">
            <input
              id="fl-is-published"
              name="is_published"
              type="checkbox"
              defaultChecked={link?.is_published ?? true}
              className="size-5 rounded border-fc-line accent-fc-primary"
            />
            <Label htmlFor="fl-is-published">Tampilkan di footer</Label>
          </div>

          <DialogFooter className="-mx-0 -mb-0 rounded-none border-0 bg-transparent p-0">
            <Button type="submit" disabled={pending}>
              {pending ? "Menyimpan..." : "Simpan"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
