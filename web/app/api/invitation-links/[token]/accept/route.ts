import { NextResponse } from "next/server";
import { isSameOrigin } from "@/lib/auth/same-origin";
import { FORBIDDEN_ORIGIN, forwardAuthed } from "@/lib/api/authed-proxy";

/**
 * POST: akun lama yang sudah masuk menerima undangan lewat tautan email.
 * Tautan milik email lain dibalas 404 oleh API.
 */
export async function POST(request: Request, props: { params: Promise<{ token: string }> }) {
  if (!isSameOrigin(request)) return FORBIDDEN_ORIGIN();

  const { token } = await props.params;
  const res = await forwardAuthed("POST", `/api/invitation-links/${encodeURIComponent(token)}/accept`, {
    failureMessage: "Gagal menerima undangan.",
  });

  if (!res.ok) return res;

  const payload = (await res.json()) as { data?: { entity_id?: string } };
  return NextResponse.json({
    ok: true,
    redirectTo: payload.data?.entity_id ? `/dashboard/entitas/${payload.data.entity_id}` : "/dashboard",
  });
}
