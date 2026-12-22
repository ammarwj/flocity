"use client";

import { useActionState, useEffect } from "react";
import { toast } from "sonner";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/field-error";
import { savePaymentSettingsAction } from "@/app/admin/pengaturan/actions";
import { initialPaymentSettingsFormState } from "@/app/admin/pengaturan/form-state";
import type { AdminPaymentSettings } from "@/lib/api/admin";

/**
 * Form finish URL Snap. Field kosong = ikut bawaan, dan `placeholder`-nya
 * MENYEBUT bawaan itu, supaya field kosong terbaca sebagai nilai yang
 * diwarisi, bukan "tidak ada finish URL".
 *
 * Validasi sesungguhnya (domain Flocity, https, placeholder yang dikenal)
 * milik server; pesannya tampil inline lewat `FieldError`. Baris "Sedang
 * dipakai" membaca `effective_finish_url` dari server, bukan disusun di
 * sini.
 */
export function PaymentSettingsForm({ settings }: { settings: AdminPaymentSettings }) {
  const [state, formAction, pending] = useActionState(
    savePaymentSettingsAction,
    initialPaymentSettingsFormState
  );
  const overridden = settings.finish_url !== null;

  useEffect(() => {
    if (state.success) toast.success("Pengaturan pembayaran tersimpan");
  }, [state]);

  return (
    <form
      // Menyemai ulang `defaultValue` sesudah simpan/kembalikan bawaan.
      key={settings.finish_url ?? ""}
      action={formAction}
      className="flex flex-col gap-5 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5"
    >
      {state.message && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {state.message}
        </p>
      )}

      <div>
        <div className="flex flex-wrap items-center gap-2">
          <Label htmlFor="finish-url">Finish URL</Label>
          <Badge variant={overridden ? "ok" : "outline"}>{overridden ? "Diubah" : "Bawaan"}</Badge>
        </div>
        <Input
          id="finish-url"
          name="finish_url"
          type="text"
          inputMode="url"
          maxLength={500}
          defaultValue={settings.finish_url ?? ""}
          placeholder={settings.default_finish_url}
          className="mt-2 font-mono text-fc-body-sm"
          aria-invalid={Boolean(state.errors.finish_url)}
          aria-describedby="finish-url-hint"
        />
        <FieldError messages={state.errors.finish_url} />
        <p id="finish-url-hint" className="mt-2 text-fc-body-sm text-fc-muted">
          Kosongkan untuk memakai bawaan. Placeholder yang tersedia:{" "}
          {settings.placeholders.map((p, i) => (
            <span key={p}>
              {i > 0 && ", "}
              <code className="font-mono text-fc-ink">{p}</code>
            </span>
          ))}
          . Alamatnya harus di domain {settings.allowed_hosts.join(", ")}.
        </p>
      </div>

      <div className="rounded-float border border-fc-line px-4 py-3">
        <p className="text-fc-body-sm text-fc-muted">Sedang dipakai</p>
        <p className="mt-1 break-all font-mono text-fc-body-sm text-fc-ink">{settings.effective_finish_url}</p>
      </div>

      <p className="text-fc-body-sm text-fc-muted">
        Halaman bawaan menampilkan status tagihan langsung dari server. Kalau diarahkan ke halaman lain, pastikan
        halaman itu memakai <code className="font-mono text-fc-ink">{"{invoice}"}</code> supaya pembeli tetap
        melihat status pembayarannya.
      </p>

      <div className="flex flex-wrap gap-3">
        <Button type="submit" variant="accent" disabled={pending}>
          {pending ? "Menyimpan..." : "Simpan"}
        </Button>
        {overridden && (
          <Button type="submit" name="intent" value="reset" variant="outline" disabled={pending}>
            Kembalikan ke bawaan
          </Button>
        )}
      </div>
    </form>
  );
}
