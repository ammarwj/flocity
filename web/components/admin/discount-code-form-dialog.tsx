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
import { createDiscountCodeAction, updateDiscountCodeAction } from "@/app/admin/diskon/actions";
import { initialDiscountCodeFormState } from "@/app/admin/diskon/form-state";
import { toWibInput } from "@/lib/ads-format";
import { DISCOUNT_PERIOD_OPTIONS, DISCOUNT_TYPE_OPTIONS } from "@/lib/discount-format";
import type { AdminDiscountCode, DiscountType } from "@/lib/api/admin-types";

/**
 * Buat dan ubah kode diskon di satu dialog (pola `FaqFormDialog`).
 *
 * Kode tidak bisa diubah sesudah dibuat: ia sudah dibagikan ke pembeli,
 * jadi isiannya hanya ada saat membuat. Semua batas (persen <= 100, kode
 * unik, rentang tanggal) diputuskan API dan pesannya tampil inline.
 * Jadwal ditulis dalam WIB, dicetak di labelnya.
 */
export function DiscountCodeFormDialog({
  mode,
  code,
  plans,
}: {
  mode: "create" | "edit";
  code?: AdminDiscountCode;
  plans: { id: string; name: string }[];
}) {
  const [open, setOpen] = useState(false);
  const action = mode === "create" ? createDiscountCodeAction : updateDiscountCodeAction.bind(null, code!.id);
  const [state, formAction, pending] = useActionState(action, initialDiscountCodeFormState);
  const [type, setType] = useState<DiscountType>(code?.type ?? "percent");
  const [period, setPeriod] = useState<string>(code?.billing_period ?? "all");
  const selectedPlans = new Set(code?.plans.map((plan) => plan.id) ?? []);

  useEffect(() => {
    if (!state.success) return;
    toast.success(mode === "create" ? "Kode diskon dibuat" : "Tersimpan");
    queueMicrotask(() => setOpen(false));
  }, [state, mode]);

  const planErrors = Object.entries(state.errors)
    .filter(([key]) => key === "plans" || key.startsWith("plans."))
    .flatMap(([, messages]) => messages);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger
        render={
          mode === "create" ? (
            <Button variant="accent" />
          ) : (
            <Button variant="outline" size="sm" className="min-h-11" aria-label={`Ubah kode ${code?.code}`} />
          )
        }
      >
        {mode === "create" ? (
          <>
            <PlusIcon />
            Buat kode diskon
          </>
        ) : (
          <>
            <PencilIcon />
            Ubah
          </>
        )}
      </DialogTrigger>
      <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>{mode === "create" ? "Buat kode diskon" : `Ubah kode ${code?.code}`}</DialogTitle>
          <DialogDescription>
            Potongan dihitung dari harga normal paket. Tagihan yang jadi Rp0 langsung mengaktifkan paket tanpa
            pembayaran.
          </DialogDescription>
        </DialogHeader>

        <form action={formAction} className="flex flex-col gap-5">
          {state.message && (
            <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
              {state.message}
            </p>
          )}

          {mode === "create" && (
            <div>
              <Label htmlFor="dc-code">Kode</Label>
              <Input
                id="dc-code"
                name="code"
                required
                maxLength={32}
                autoComplete="off"
                spellCheck={false}
                className="mt-2 max-w-[260px] uppercase"
                aria-invalid={Boolean(state.errors.code)}
              />
              <p className="mt-1 text-fc-body-sm text-fc-muted">
                Huruf, angka, dan tanda hubung. Tidak bisa diubah sesudah dibuat.
              </p>
              <FieldError messages={state.errors.code} />
            </div>
          )}

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="dc-type">Jenis potongan</Label>
              <Select name="type" value={type} onValueChange={(value) => setType((value ?? "percent") as DiscountType)}>
                <SelectTrigger id="dc-type" className="mt-2 w-full" aria-invalid={Boolean(state.errors.type)}>
                  <SelectValue>{DISCOUNT_TYPE_OPTIONS.find((item) => item.value === type)?.label}</SelectValue>
                </SelectTrigger>
                <SelectContent>
                  {DISCOUNT_TYPE_OPTIONS.map((item) => (
                    <SelectItem key={item.value} value={item.value}>
                      {item.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <FieldError messages={state.errors.type} />
            </div>
            <div>
              <Label htmlFor="dc-value">{type === "percent" ? "Potongan (%)" : "Potongan (Rp)"}</Label>
              <Input
                id="dc-value"
                name="value"
                type="number"
                inputMode="numeric"
                required
                min={1}
                max={type === "percent" ? 100 : undefined}
                defaultValue={code?.value}
                className="mt-2"
                aria-invalid={Boolean(state.errors.value)}
              />
              <FieldError messages={state.errors.value} />
            </div>
          </div>

          <fieldset>
            <legend className="text-fc-body-sm font-medium text-fc-ink">Berlaku untuk paket</legend>
            <p className="mt-1 text-fc-body-sm text-fc-muted">Tidak dicentang sama sekali berarti semua paket berbayar.</p>
            <div className="mt-1 flex flex-wrap gap-x-6">
              {plans.map((plan) => (
                <label
                  key={plan.id}
                  className="inline-flex min-h-11 cursor-pointer items-center gap-2 text-fc-body text-fc-ink"
                >
                  <input
                    type="checkbox"
                    name="plans"
                    value={plan.id}
                    defaultChecked={selectedPlans.has(plan.id)}
                    className="size-5 rounded border-fc-line accent-fc-primary"
                  />
                  {plan.name}
                </label>
              ))}
            </div>
            <FieldError messages={planErrors.length > 0 ? planErrors : undefined} />
          </fieldset>

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="dc-period">Periode</Label>
              <Select name="billing_period" value={period} onValueChange={(value) => setPeriod(value ?? "all")}>
                <SelectTrigger id="dc-period" className="mt-2 w-full">
                  <SelectValue>{DISCOUNT_PERIOD_OPTIONS.find((item) => item.value === period)?.label}</SelectValue>
                </SelectTrigger>
                <SelectContent>
                  {DISCOUNT_PERIOD_OPTIONS.map((item) => (
                    <SelectItem key={item.value} value={item.value}>
                      {item.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <FieldError messages={state.errors.billing_period} />
            </div>
            <div>
              <Label htmlFor="dc-max">Kuota entitas</Label>
              <Input
                id="dc-max"
                name="max_redemptions"
                type="number"
                inputMode="numeric"
                min={1}
                defaultValue={code?.max_redemptions ?? undefined}
                className="mt-2"
                aria-invalid={Boolean(state.errors.max_redemptions)}
              />
              <p className="mt-1 text-fc-body-sm text-fc-muted">Kosong berarti tanpa batas. Satu entitas memakai sekali.</p>
              <FieldError messages={state.errors.max_redemptions} />
            </div>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="dc-starts">Mulai berlaku (WIB)</Label>
              <Input
                id="dc-starts"
                name="starts_at"
                type="datetime-local"
                defaultValue={code?.starts_at ? toWibInput(code.starts_at) : undefined}
                className="mt-2"
                aria-invalid={Boolean(state.errors.starts_at)}
              />
              <FieldError messages={state.errors.starts_at} />
            </div>
            <div>
              <Label htmlFor="dc-ends">Berakhir (WIB)</Label>
              <Input
                id="dc-ends"
                name="ends_at"
                type="datetime-local"
                defaultValue={code?.ends_at ? toWibInput(code.ends_at) : undefined}
                className="mt-2"
                aria-invalid={Boolean(state.errors.ends_at)}
              />
              <FieldError messages={state.errors.ends_at} />
            </div>
          </div>

          <div>
            <Label htmlFor="dc-description">Catatan internal</Label>
            <Input
              id="dc-description"
              name="description"
              maxLength={255}
              defaultValue={code?.description ?? undefined}
              placeholder="Mis. promo pameran UMKM Kupang"
              className="mt-2"
              aria-invalid={Boolean(state.errors.description)}
            />
            <FieldError messages={state.errors.description} />
          </div>

          <div className="flex min-h-11 items-center gap-2">
            <input
              id="dc-active"
              name="is_active"
              type="checkbox"
              defaultChecked={code?.is_active ?? true}
              className="size-5 rounded border-fc-line accent-fc-primary"
            />
            <Label htmlFor="dc-active">Aktif, bisa dipakai pembeli</Label>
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
