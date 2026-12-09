/**
 * Panel ditampilkan saat API membalas 403 ke endpoint admin spesifik
 * (viewer adalah staf platform — lolos gerbang layout — tapi tidak punya
 * permission granular untuk modul ini, CLAUDE.md "wewenang datang dari
 * izin per-anggota"). Bukan heading tanpa isi: kartu berbingkai dengan
 * pesan yang menyebut apa yang salah (skill design-system §7 "panel
 * kosong tidak menyisakan label sendirian").
 */
export function AccessDenied({ message }: { message: string }) {
  return (
    <div className="rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
      <p className="text-fc-body text-fc-muted">{message}</p>
    </div>
  );
}
