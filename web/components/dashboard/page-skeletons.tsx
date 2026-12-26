import { Bar, Card, Fields, Heading, Pulse, Rows } from "@/components/shell/skeleton";

/**
 * Kerangka muat halaman entitas di dashboard. Dipasang sebagai `fallback`
 * `<Suspense>` di tiap halaman; kepala halaman TIDAK ikut di sini karena
 * isinya statis dan bisa langsung tampil.
 *
 * Susunan kolom tiap kerangka mengikuti halaman aslinya supaya tata letak
 * tidak melompat saat datanya datang.
 */

/** Satu kartu berisi daftar: katalog, artikel, halaman, iklan, isian dan kiriman formulir. */
export function ListSkeleton({ thumb = false }: { thumb?: boolean }) {
  return (
    <Pulse>
      <Card>
        <Heading />
        <Rows count={4} thumb={thumb} />
      </Card>
    </Pulse>
  );
}

/** Ringkasan. Satu-satunya yang membawa kepala: judulnya nama entitas, jadi belum diketahui. */
export function OverviewSkeleton() {
  return (
    <div className="fc-page">
      <Pulse className="mt-0">
        <div className="flex h-11 items-center">
          <Bar className="h-8 w-72 max-w-full bg-fc-line" />
        </div>
        <Bar className="mt-3 w-40 bg-fc-line" />
        <div className="mt-7 grid items-start gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
          <div className="flex flex-col gap-5">
            <div className="rounded-panel bg-fc-bg-hero p-7 max-[900px]:p-6">
              <Bar className="h-6 w-20 bg-fc-line" />
              <Bar className="mt-5 h-4 w-4/5 bg-fc-line" />
              <Bar className="mt-6 w-1/2 bg-fc-line" />
            </div>
            <Card>
              <Heading />
              <Rows count={4} />
            </Card>
          </div>
          <Card>
            <Heading />
            <div className="mt-6 flex flex-col gap-4">
              <Bar />
              <Bar className="w-4/5" />
              <Bar className="w-3/5" />
            </div>
          </Card>
        </div>
      </Pulse>
    </div>
  );
}

export function ProfileSkeleton() {
  return (
    <Pulse className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,440px)]">
      <div className="flex flex-col gap-5">
        <Card>
          <Heading />
          <Fields count={4} className="mt-6" />
        </Card>
        <Card>
          <Heading />
          <div className="mt-6 h-32 rounded-float bg-fc-bg-hero" />
        </Card>
      </div>
      <Card>
        <Heading />
        <div className="mt-6 size-24 rounded-icon bg-fc-tint-default" />
        <div className="mt-6 h-36 rounded-float bg-fc-tint-default" />
      </Card>
    </Pulse>
  );
}

export function LocationSkeleton() {
  return (
    <Pulse>
      <Card>
        <Fields count={4} className="gap-4 sm:grid-cols-2 xl:grid-cols-4" />
        <Fields count={2} className="mt-5" />
        <Bar className="mt-6 h-11 w-36 bg-fc-line" />
      </Card>
    </Pulse>
  );
}

export function ContactSkeleton() {
  return (
    <Pulse>
      <Card>
        <div className="flex flex-col gap-4">
          {[0, 1, 2].map((row) => (
            <Fields
              key={row}
              count={3}
              className="gap-3 rounded-float border border-fc-line p-4 lg:grid-cols-[200px_minmax(0,1.4fr)_minmax(0,1fr)]"
            />
          ))}
        </div>
      </Card>
      <Card className="mt-5">
        <Heading />
        <Rows count={3} />
      </Card>
    </Pulse>
  );
}

export function GallerySkeleton() {
  return (
    <Pulse>
      <Card>
        <Heading />
        <div className="mt-6 grid grid-cols-[repeat(auto-fill,minmax(220px,1fr))] gap-4">
          {Array.from({ length: 8 }, (_, i) => (
            <div key={i} className="aspect-[4/3] rounded-float bg-fc-tint-default" />
          ))}
        </div>
      </Card>
    </Pulse>
  );
}

export function FormsSkeleton() {
  return (
    <Pulse className="flex flex-col gap-5">
      <Card>
        <Heading />
        <Bar className="mt-6 h-11 w-36" />
      </Card>
      <Card>
        <Heading />
        <Rows count={3} />
      </Card>
    </Pulse>
  );
}

export function AnalyticsSkeleton() {
  return (
    <Pulse className="flex flex-col gap-5">
      <Card>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <Bar className="h-4 w-56 bg-fc-line" />
          <Bar className="h-11 w-60" />
        </div>
        <Bar className="mt-4 max-w-[640px]" />
      </Card>
      <div className="grid gap-5 md:grid-cols-[1.4fr_1fr]">
        <Card>
          <Bar className="w-32" />
          <Bar className="mt-4 h-8 w-28 bg-fc-line" />
          <Bar className="mt-4 w-4/5" />
        </Card>
        <div className="rounded-float bg-fc-bg-hero p-6">
          <Bar className="w-40 bg-fc-line" />
          <Bar className="mt-4 h-8 w-28 bg-fc-line" />
          <Bar className="mt-4 w-4/5 bg-fc-line" />
        </div>
      </div>
      <Card>
        <Bar className="h-4 w-40 bg-fc-line" />
        <div className="mt-5 h-56 rounded-float bg-fc-bg-hero" />
      </Card>
    </Pulse>
  );
}

export function QrSkeleton() {
  return (
    <Pulse className="grid items-start gap-5 lg:grid-cols-[minmax(0,340px)_minmax(0,1fr)]">
      <div className="flex flex-col items-center gap-5 rounded-card bg-fc-surface p-8 shadow-fc-card">
        <div className="aspect-square w-60 max-w-full rounded-float bg-fc-tint-default" />
        <Bar className="h-11 w-40 bg-fc-line" />
      </div>
      <Card>
        <Heading />
        <Bar className="mt-6 max-w-[70ch]" />
        <Bar className="mt-3 w-2/5" />
      </Card>
    </Pulse>
  );
}

export function BusinessCardSkeleton() {
  return (
    <Pulse className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_440px]">
      <Card>
        <Heading />
        <div className="mt-6 grid grid-cols-2 gap-3 md:grid-cols-4">
          {[0, 1, 2, 3].map((item) => (
            <div key={item} className="aspect-[90/55] rounded-dot bg-fc-tint-default" />
          ))}
        </div>
        <Fields count={3} className="mt-6" />
      </Card>
      <Card>
        <div className="aspect-[90/55] rounded-float bg-fc-tint-default" />
        <Bar className="mt-5 h-11 bg-fc-line" />
      </Card>
    </Pulse>
  );
}

export function MembersSkeleton() {
  return (
    <Pulse className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,400px)]">
      <Card className="xl:order-2">
        <Heading />
        <Fields count={2} className="mt-6" />
      </Card>
      <Card className="xl:order-1">
        <Bar className="h-4 w-32 bg-fc-line" />
        <Rows count={3} />
      </Card>
    </Pulse>
  );
}

export function SubscriptionSkeleton() {
  return (
    <Pulse>
      <div className="grid gap-5 md:grid-cols-[1.3fr_1fr]">
        <Card>
          <Heading />
          <Bar className="mt-6 h-8 w-40 bg-fc-line" />
          <Bar className="mt-6 h-11 w-36" />
        </Card>
        <Card>
          <Bar className="h-4 w-48 bg-fc-line" />
          <Bar className="mt-5 w-4/5" />
          <Bar className="mt-4 w-3/5" />
        </Card>
      </div>
      <Card className="mt-7">
        <Heading />
        <div className="mt-6 h-24 rounded-float bg-fc-bg-hero" />
      </Card>
    </Pulse>
  );
}

export function InvoiceTableSkeleton() {
  return (
    <Pulse className="overflow-hidden rounded-card bg-fc-surface shadow-fc-card">
      {Array.from({ length: 5 }, (_, row) => (
        <div key={row} className="flex h-15 items-center gap-6 border-b border-fc-line px-4 last:border-b-0">
          <Bar className="flex-1 bg-fc-line" />
          <Bar className="flex-1" />
          <Bar className="flex-1" />
          <Bar className="flex-1 max-md:hidden" />
          <Bar className="flex-1 max-md:hidden" />
        </div>
      ))}
    </Pulse>
  );
}

/** Transaksi satu tugas (detail tagihan, checkout, status pembayaran): kolom 640px. */
export function TransactionSkeleton() {
  return (
    <Pulse>
      <Card className="max-w-[640px]">
        <Heading />
        <div className="mt-6 flex flex-col gap-5">
          {[0, 1, 2, 3].map((row) => (
            <div key={row} className="flex justify-between gap-4 border-b border-fc-line pb-4 last:border-b-0">
              <Bar className="w-28" />
              <Bar className="w-32 bg-fc-line" />
            </div>
          ))}
        </div>
        <Bar className="mt-6 h-11 w-44 bg-fc-line" />
      </Card>
    </Pulse>
  );
}
