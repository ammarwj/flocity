"use client";

import dynamic from "next/dynamic";

/** Pustaka editornya besar, jadi baru diunduh saat dialognya dibuka. */
export const RichTextEditor = dynamic(
  () => import("@/components/dashboard/rich-text-editor").then((mod) => mod.RichTextEditor),
  {
    ssr: false,
    loading: () => <div className="mt-2 h-64 animate-pulse rounded-float bg-fc-bg-hero motion-reduce:animate-none" />,
  }
);
