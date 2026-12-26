"use client";

import Script from "next/script";

declare global {
  interface Window {
    snap?: {
      pay: (
        token: string,
        options: {
          onSuccess: (result: unknown) => void;
          onPending: (result: unknown) => void;
          onError: (result: unknown) => void;
          onClose: () => void;
        }
      ) => void;
    };
  }
}

const snapUrl = process.env.NEXT_PUBLIC_MIDTRANS_SNAP_URL;
const clientKey = process.env.NEXT_PUBLIC_MIDTRANS_CLIENT_KEY;

/** Memuat `snap.js`. Tanpa env, `onReady` tidak pernah dipanggil dan tombolnya tetap mati. */
export function SnapScript({ onReady }: { onReady: () => void }) {
  if (!snapUrl || !clientKey) return null;
  return (
    <Script src={snapUrl} data-client-key={clientKey} onReady={onReady} strategy="afterInteractive" />
  );
}
