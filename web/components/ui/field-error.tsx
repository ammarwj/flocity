/**
 * Error validasi field — satu komponen dipakai di seluruh project
 * (CLAUDE.md "Error field inline, bukan toast"). Toast (sonner) hanya
 * untuk hasil aksi; ini untuk pesan 422 per field dari API.
 */
export function FieldError({ messages }: { messages?: string[] }) {
  if (!messages || messages.length === 0) return null;

  return (
    <p className="mt-1.5 text-fc-body-sm text-fc-danger-cta" role="alert">
      {messages[0]}
    </p>
  );
}
