"use client";

import { useId, useState, type FormEvent } from "react";
import { FlagIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { FieldError } from "@/components/ui/field-error";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { ISSUE_TYPES } from "@/lib/public-service-report-format";

const MESSAGE_MAX_LENGTH = 1000;

type Status = "idle" | "pending" | "sent" | "rate_limited";

/**
 * Laporan warga "data ini salah" — anonim, tanpa login
 * (docs/phase3-progress.md Tahap 6). Satu-satunya bagian client di
 * `/layanan/[slug]`, dipasang sebagai `<details>` TERTUTUP di bawah
 * seluruh info layanan (skill design-system §5 memakai pola yang sama
 * untuk FAQ) — keputusan tata letak yang DISENGAJA, bukan default:
 * halaman ini sering dibuka orang yang sedang perlu menelepon SEKARANG,
 * jadi tombol telepon di hero TIDAK boleh berbagi perhatian dengan
 * formulir laporan. Laporan adalah jalan keluar sekunder, ditemukan
 * kalau dicari, bukan ajakan yang bersaing dengan nomor telepon.
 *
 * `message` dibatasi `maxLength` di INPUT-nya (bukan hanya pesan error
 * sesudah ditolak) — batas 1000 karakter server tetap yang menentukan,
 * ini hanya memberi tahu lebih awal supaya ketikan panjang tidak
 * terbuang (instruksi tugas).
 */
export function ReportIssueForm({ slug }: { slug: string }) {
  const [status, setStatus] = useState<Status>("idle");
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [formMessage, setFormMessage] = useState<string | null>(null);
  const [messageLength, setMessageLength] = useState(0);
  const headingId = useId();

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setStatus("pending");
    setFieldErrors({});
    setFormMessage(null);

    const form = new FormData(event.currentTarget);
    const body = {
      issue_type: String(form.get("issue_type") ?? ""),
      message: String(form.get("message") ?? ""),
      reporter_name: String(form.get("reporter_name") ?? "").trim() || null,
      reporter_contact: String(form.get("reporter_contact") ?? "").trim() || null,
    };

    const res = await fetch(`/api/public-services/${slug}/reports`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    });
    const payload = await res.json();

    if (!payload.ok) {
      if (res.status === 429) {
        setStatus("rate_limited");
        setFormMessage(payload.message);
        return;
      }
      setStatus("idle");
      setFieldErrors(payload.errors ?? {});
      if (!payload.errors) setFormMessage(payload.message ?? "Gagal mengirim laporan. Coba lagi.");
      return;
    }

    setStatus("sent");
  }

  return (
    <details className="group rounded-float border border-fc-line bg-fc-surface px-5 py-4 open:pb-6">
      <summary className="flex min-h-11 cursor-pointer list-none items-center gap-2 text-fc-body font-medium text-fc-ink-soft marker:content-none">
        <FlagIcon aria-hidden="true" className="size-4 text-fc-muted" />
        Nomor atau data lain di halaman ini salah? Laporkan.
      </summary>

      <div className="mt-4 border-t border-fc-line pt-4">
        {status === "sent" ? (
          <p role="status" className="text-fc-body text-fc-ink-soft">
            Laporan Anda telah diterima. Admin Flocity akan memeriksanya. Data pada halaman ini
            belum berubah, dan hanya berubah kalau admin memutuskan untuk memperbaikinya.
          </p>
        ) : status === "rate_limited" ? (
          <p role="status" className="rounded-float bg-fc-bg px-4 py-3 text-fc-body-sm text-fc-ink-soft">
            {formMessage}
          </p>
        ) : (
          <form onSubmit={handleSubmit} className="flex flex-col gap-4">
            <p id={headingId} className="text-fc-body-sm text-fc-muted">
              Laporan ini dibaca admin untuk diperiksa. Mengirim laporan tidak langsung mengubah
              data layanan.
            </p>

            {formMessage && (
              <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
                {formMessage}
              </p>
            )}

            <div>
              <Label htmlFor="issue_type">Jenis masalah</Label>
              <Select name="issue_type" required items={ISSUE_TYPES}>
                <SelectTrigger
                  id="issue_type"
                  className="mt-2 w-full"
                  aria-invalid={Boolean(fieldErrors.issue_type)}
                >
                  <SelectValue placeholder="Pilih jenis masalah" />
                </SelectTrigger>
                <SelectContent>
                  {ISSUE_TYPES.map((item) => (
                    <SelectItem key={item.value} value={item.value}>
                      {item.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <FieldError messages={fieldErrors.issue_type} />
            </div>

            <div>
              <div className="flex items-baseline justify-between gap-2">
                <Label htmlFor="message">Keterangan</Label>
                <span
                  className={
                    messageLength >= MESSAGE_MAX_LENGTH
                      ? "text-fc-body-sm text-fc-danger-cta"
                      : "text-fc-body-sm text-fc-muted"
                  }
                >
                  {messageLength}/{MESSAGE_MAX_LENGTH}
                </span>
              </div>
              <Textarea
                id="message"
                name="message"
                required
                rows={3}
                maxLength={MESSAGE_MAX_LENGTH}
                onChange={(event) => setMessageLength(event.currentTarget.value.length)}
                placeholder="Jelaskan apa yang salah dan, kalau tahu, informasi yang benar."
                className="mt-2"
                aria-invalid={Boolean(fieldErrors.message)}
              />
              <FieldError messages={fieldErrors.message} />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <Label htmlFor="reporter_name">Nama (opsional)</Label>
                <Input
                  id="reporter_name"
                  name="reporter_name"
                  maxLength={100}
                  className="mt-2"
                  aria-invalid={Boolean(fieldErrors.reporter_name)}
                />
                <FieldError messages={fieldErrors.reporter_name} />
              </div>
              <div>
                <Label htmlFor="reporter_contact">Kontak balasan (opsional)</Label>
                <Input
                  id="reporter_contact"
                  name="reporter_contact"
                  maxLength={100}
                  placeholder="Nomor WhatsApp atau email"
                  className="mt-2"
                  aria-invalid={Boolean(fieldErrors.reporter_contact)}
                />
                <FieldError messages={fieldErrors.reporter_contact} />
              </div>
            </div>
            <p className="text-fc-body-sm text-fc-muted">
              Keduanya boleh dikosongkan. Laporan tetap diproses tanpa identitas. Diminta hanya
              untuk admin menghubungi Anda balik kalau perlu klarifikasi.
            </p>

            <Button type="submit" disabled={status === "pending"} className="self-start">
              {status === "pending" ? "Mengirim..." : "Kirim laporan"}
            </Button>
          </form>
        )}
      </div>
    </details>
  );
}
