"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";

export type InvitationRow = {
  id: string;
  entityName: string;
  category: string | null;
  invitedBy: string | null;
  invitedLabel: string;
};

/**
 * Undangan pengelola yang menunggu jawaban, di atas daftar "Entitas saya".
 *
 * Terima → `router.refresh()`: entitasnya muncul di daftar di bawah,
 * karena keanggotaan baru dihitung server (`accessibleBy`), bukan
 * ditambahkan di sini. Tolak menghapus undangannya; tidak ada dialog
 * konfirmasi karena tidak ada data yang hilang (pengundang bisa mengundang
 * lagi). Error ditampilkan di baris undangan itu sendiri, bukan toast.
 */
export function InvitationList({ rows }: { rows: InvitationRow[] }) {
  const router = useRouter();
  const [hidden, setHidden] = useState<Set<string>>(new Set());
  const [pending, setPending] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});

  async function respond(id: string, action: "accept" | "decline") {
    setPending(id);
    setErrors((prev) => ({ ...prev, [id]: "" }));

    const res = await fetch(
      action === "accept" ? `/api/invitations/${id}/accept` : `/api/invitations/${id}`,
      { method: action === "accept" ? "POST" : "DELETE" }
    );

    setPending(null);

    if (!res.ok) {
      const payload = (await res.json().catch(() => ({}))) as { message?: string };
      setErrors((prev) => ({
        ...prev,
        [id]:
          res.status === 404
            ? "Undangan ini sudah tidak berlaku. Mungkin dibatalkan oleh pengundangnya."
            : (payload.message ?? "Gagal menyimpan jawaban. Coba lagi."),
      }));
      return;
    }

    setHidden((prev) => new Set(prev).add(id));
    router.refresh();
  }

  const visible = rows.filter((row) => !hidden.has(row.id));
  if (visible.length === 0) return null;

  return (
    <section aria-labelledby="undangan-heading" className="mt-6 rounded-float bg-fc-bg-hero px-5 py-4">
      <h2 id="undangan-heading" className="text-fc-body font-semibold text-fc-ink">
        {visible.length === 1 ? "Anda diundang mengelola entitas" : `${visible.length} undangan mengelola entitas`}
      </h2>
      <ul className="mt-1 divide-y divide-fc-line">
        {visible.map((row) => (
          <li key={row.id} className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 py-3">
            <div className="min-w-0 max-w-[60ch]">
              <p className="text-fc-body text-fc-ink">
                <span className="font-semibold">{row.entityName}</span>
                {row.category && <span className="text-fc-muted"> ({row.category})</span>}
              </p>
              <p className="mt-0.5 text-fc-body-sm text-fc-ink-soft">
                {row.invitedBy ? `Diundang ${row.invitedBy}` : "Diundang"} pada {row.invitedLabel}.
                Sesudah diterima, entitas ini muncul di daftar Anda sebagai operator.
              </p>
              {errors[row.id] && (
                <p role="alert" className="mt-1 text-fc-body-sm text-fc-danger-cta">
                  {errors[row.id]}
                </p>
              )}
            </div>
            <div className="flex gap-2.5">
              <Button
                variant="outline"
                disabled={pending !== null}
                onClick={() => respond(row.id, "decline")}
              >
                Tolak
              </Button>
              <Button disabled={pending !== null} onClick={() => respond(row.id, "accept")}>
                {pending === row.id ? "Menyimpan..." : "Terima"}
              </Button>
            </div>
          </li>
        ))}
      </ul>
    </section>
  );
}
