"use client";

import { useLinkStatus } from "next/link";

export function LoadMoreLabel() {
  const { pending } = useLinkStatus();
  return <span aria-live="polite">{pending ? "Memuat..." : "Lihat lebih"}</span>;
}
