"use client";

import Image from "next/image";
import { motion, useReducedMotion } from "motion/react";
import {
  mapPopTransition,
  mapPopVariants,
  pinPingTransition,
  pinPingVariants,
} from "@/lib/motion";
import { tempFloatingEntities, tempMapPins } from "@/lib/temp-landing-data";

/**
 * Peta hero. Backdrop kepulauan (161KB) adalah file statis di
 * `public/map-indonesia.svg` — bukan inline, supaya tidak membengkakkan
 * bundle komponen (lihat tugas: "peta SVG besar, taruh sebagai file
 * terpisah di public/, jangan inline di komponen").
 *
 * Overlay (rute putus-putus + pin berdenyut) kecil, jadi tetap inline SVG
 * supaya bisa dianimasikan Motion dan berbagi `viewBox` yang sama dengan
 * backdrop.
 *
 * Satu-satunya animasi yang terus berjalan: halo pin ("ping" — skill
 * design-system §6). Backdrop sendiri hanya "pop" sekali saat muncul.
 */
export function HeroMap() {
  const shouldReduceMotion = useReducedMotion();

  return (
    <div className="relative mx-auto mt-4 max-w-[1120px] pb-14">
      <motion.div
        className="relative"
        initial={shouldReduceMotion ? "visible" : "hidden"}
        animate="visible"
        variants={mapPopVariants}
        transition={mapPopTransition}
      >
        <Image
          src="/map-indonesia.svg"
          alt="Peta kepulauan Indonesia dengan titik entitas"
          width={1600}
          height={613}
          priority
          unoptimized
          className="block w-full"
        />

        <svg
          viewBox="0 0 1600 613"
          className="absolute inset-0 h-full w-full"
          role="presentation"
          aria-hidden="true"
        >
          <path
            d="M140 97Q330 40 500 219Q860 70 1218 238"
            fill="none"
            stroke="#F0A500"
            strokeOpacity={0.75}
            strokeWidth={3}
            strokeDasharray="2 12"
            strokeLinecap="round"
          />
          <path
            d="M416 429Q700 600 984 565"
            fill="none"
            stroke="#F0A500"
            strokeOpacity={0.75}
            strokeWidth={3}
            strokeDasharray="2 12"
            strokeLinecap="round"
          />
          <g fill="#F0A500">
            {tempMapPins.map((pin, index) => (
              <g key={`${pin.cx}-${pin.cy}`}>
                <motion.circle
                  cx={pin.cx}
                  cy={pin.cy}
                  r={26}
                  fill="#F0A500"
                  fillOpacity={0.25}
                  stroke="none"
                  style={{ transformBox: "fill-box", transformOrigin: "center" }}
                  initial={shouldReduceMotion ? undefined : "animate"}
                  animate={shouldReduceMotion ? undefined : "animate"}
                  variants={shouldReduceMotion ? undefined : pinPingVariants}
                  transition={
                    shouldReduceMotion ? undefined : pinPingTransition(index)
                  }
                />
                <circle
                  cx={pin.cx}
                  cy={pin.cy}
                  r={10}
                  stroke="#fff"
                  strokeWidth={4}
                />
              </g>
            ))}
          </g>
        </svg>
      </motion.div>

      {/* Kartu lokasi mengapung — disembunyikan di ≤900px (skill §4: baris pill
          yang wrap jadi tangga di layar sempit berlaku juga ke kartu ini). */}
      <div className="pointer-events-none absolute inset-0 hidden md:block">
        {tempFloatingEntities.map((entity, index) => (
          <FloatingEntityCard key={entity.name} entity={entity} index={index} />
        ))}
      </div>
    </div>
  );
}

function FloatingEntityCard({
  entity,
  index,
}: {
  entity: (typeof tempFloatingEntities)[number];
  index: number;
}) {
  const shouldReduceMotion = useReducedMotion();

  return (
    <motion.div
      className="absolute z-[2] flex items-center gap-2.5 rounded-float bg-white/92 px-4 py-3 text-fc-body-sm shadow-fc-float"
      style={entity.position}
      initial={shouldReduceMotion ? "visible" : "hidden"}
      animate="visible"
      variants={{
        hidden: { opacity: 0, y: 16 },
        visible: { opacity: 1, y: 0 },
      }}
      transition={{ duration: 0.7, delay: 0.85 + index * 0.14, ease: [0.22, 0.7, 0.2, 1] }}
    >
      <span
        aria-hidden="true"
        className="block size-9 shrink-0 rounded-dot"
        style={{ backgroundColor: entity.dotColor }}
      />
      <span>
        <b className="block font-semibold text-fc-ink">{entity.name}</b>
        <span className="text-fc-body-sm text-fc-muted">{entity.place}</span>
      </span>
    </motion.div>
  );
}
