"use client";

import { useRef, useState, type PointerEvent } from "react";

export type VisitsChartPoint = {
  /** Sudah diformat server ("5 Des 2026"). */
  dateLabel: string;
  /** Singkat untuk sumbu ("5 Des"). */
  shortLabel: string;
  views: number;
  /** Hari berjalan: agregasi baru dihitung dini hari berikutnya. */
  incomplete: boolean;
};

/** Pembulatan ke atas ke angka bulat yang enak dibaca di sumbu (1, 2, 4, 10, 20, 40 ...). */
function niceTop(max: number): number {
  if (max <= 4) return 4;
  const magnitude = 10 ** Math.floor(Math.log10(max));
  for (const step of [1, 2, 4, 10]) {
    if (max <= step * magnitude) return step * magnitude;
  }
  return 10 * magnitude;
}

/**
 * Grafik kunjungan per hari (Phase 4 Tahap 6). Satu seri, satu warna
 * (`primary`), batang tipis berujung membulat 4px di atas garis dasar —
 * tanpa legenda karena seri tunggal. Hover/sentuh menampilkan nilai hari
 * itu lewat SATU area peka (seluruh plot), bukan puluhan target kecil;
 * tabel di bawahnya (dirender halaman) adalah jalan baca untuk keyboard
 * dan pembaca layar, jadi grafik ini `role="img"` dengan ringkasan.
 *
 * Nol tetap dicetak "0" di tooltip dan sumbu. Hari berjalan digambar
 * lebih pucat dan diberi catatan, karena angkanya belum dihitung — bukan
 * karena tidak ada kunjungan.
 */
export function VisitsChart({
  points,
  summary,
}: {
  points: VisitsChartPoint[];
  summary: string;
}) {
  const plotRef = useRef<HTMLDivElement>(null);
  const [active, setActive] = useState<number | null>(null);

  const max = Math.max(0, ...points.map((p) => p.views));
  const top = niceTop(max);
  const ticks = [top, top / 2, 0];

  function handleMove(event: PointerEvent<HTMLDivElement>) {
    const rect = plotRef.current?.getBoundingClientRect();
    if (!rect || rect.width === 0) return;
    const ratio = (event.clientX - rect.left) / rect.width;
    const index = Math.min(points.length - 1, Math.max(0, Math.floor(ratio * points.length)));
    setActive(index);
  }

  const activePoint = active !== null ? points[active] : null;
  const activeLeft = active !== null ? ((active + 0.5) / points.length) * 100 : 0;

  return (
    <div className="flex gap-3">
      <div
        aria-hidden="true"
        className="flex h-48 w-9 shrink-0 flex-col justify-between text-right text-fc-body-sm tabular-nums text-fc-muted"
      >
        {ticks.map((tick) => (
          <span key={tick} className="leading-none">
            {tick}
          </span>
        ))}
      </div>

      <div className="min-w-0 flex-1">
        <div
          ref={plotRef}
          role="img"
          aria-label={summary}
          onPointerMove={handleMove}
          onPointerDown={handleMove}
          onPointerLeave={() => setActive(null)}
          className="relative h-48 touch-pan-y"
        >
          {/* Garis kisi: tipis, recessive. */}
          {[0, 50, 100].map((pos) => (
            <div
              key={pos}
              aria-hidden="true"
              className="absolute inset-x-0 border-t border-fc-line"
              style={{ top: `${pos}%` }}
            />
          ))}

          <div className="absolute inset-0 flex items-end gap-px">
            {points.map((point, index) => (
              <div
                key={index}
                className={`min-w-px flex-1 rounded-t-[4px] ${
                  point.incomplete ? "bg-fc-primary/35" : "bg-fc-primary"
                } ${active === index ? "opacity-80" : ""}`}
                style={{ height: `${(point.views / top) * 100}%` }}
              />
            ))}
          </div>

          {activePoint && (
            <div
              className="pointer-events-none absolute z-10 -translate-x-1/2 rounded-float bg-fc-surface px-3 py-2 shadow-fc-float"
              style={{
                left: `clamp(70px, ${activeLeft}%, calc(100% - 70px))`,
                bottom: `calc(${(activePoint.views / top) * 100}% + 8px)`,
              }}
            >
              <p className="whitespace-nowrap text-fc-body-sm text-fc-muted">
                {activePoint.dateLabel}
              </p>
              <p className="whitespace-nowrap text-fc-body font-semibold tabular-nums text-fc-ink">
                {activePoint.views} kunjungan
              </p>
              {activePoint.incomplete && (
                <p className="whitespace-nowrap text-fc-body-sm text-fc-muted">
                  Hari ini, belum terhitung lengkap
                </p>
              )}
            </div>
          )}
        </div>

        <div
          aria-hidden="true"
          className="mt-2 flex justify-between text-fc-body-sm text-fc-muted"
        >
          <span>{points[0]?.shortLabel}</span>
          {points.length > 2 && <span>{points[Math.floor((points.length - 1) / 2)].shortLabel}</span>}
          <span>{points[points.length - 1]?.shortLabel}</span>
        </div>
      </div>
    </div>
  );
}
