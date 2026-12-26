import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { InviteMemberForm } from "@/components/dashboard/invite-member-form";
import { MemberList } from "@/components/dashboard/member-list";
import { getEntity, listEntityMembers } from "@/lib/api/entities";
import { getCurrentUser } from "@/lib/api/auth";
import { MembersSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Anggota Entitas" };

/**
 * `getEntity` dipanggil dua kali sengaja TIDAK terjadi di sini — nama
 * entitas untuk judul juga butuh data yang baca cookie (`apiFetchAuthed`),
 * jadi seluruh isi halaman (judul + tab + daftar) ditaruh dalam satu
 * komponen `<Suspense>` (Next.js 16 cacheComponents, pola sama dengan
 * `app/direktori/page.tsx` — akses runtime wajib di dalam boundary).
 */
export default function EntityMembersPage(
  props: PageProps<"/dashboard/entitas/[ulid]/anggota">
) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Anggota"
        description="Orang yang ikut mengelola entitas ini, dan izin masing-masing."
      />
      <Suspense fallback={<MembersSkeleton />}>
        <EntityMembersContent params={props.params} />
      </Suspense>
    </div>
  );
}

async function EntityMembersContent({
  params,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/anggota">, "params">) {
  const { ulid } = await params;
  const [entity, members, currentUser] = await Promise.all([
    getEntity(ulid),
    listEntityMembers(ulid),
    getCurrentUser(),
  ]);

  const currentMember = members.find((member) => member.user?.id === currentUser.id);
  const isCurrentUserOwner = currentMember?.is_owner ?? false;

  return (
    <>
      {/*
        Daftar pengelola di kolom utama (yang dibaca setiap kali), formulir
        undang di kolom samping (yang dipakai sesekali). Di bawah 1280px
        keduanya bertumpuk dengan formulir undang tetap di atas.
      */}
      <div
        className={
          entity.can_manage_members
            ? "mt-7 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,400px)]"
            : "mt-7"
        }
      >
        {entity.can_manage_members && (
          <div className="rounded-card bg-fc-surface p-6 shadow-fc-card xl:order-2">
            <h2 className="text-fc-h3-card font-semibold text-fc-ink">Undang pengelola</h2>
            <p className="mt-1 text-fc-body-sm text-fc-muted">
              Kami kirim tautan undangan ke email ini. Belum punya akun Flocity? Akunnya
              dibuatkan, dan ia tinggal membuat kata sandi dari tautan itu.
            </p>
            <div className="mt-4">
              <InviteMemberForm ulid={entity.id} />
            </div>
          </div>
        )}

        <div className="rounded-card bg-fc-surface p-6 shadow-fc-card xl:order-1">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Pengelola</h2>
          <div className="mt-4">
            <MemberList
              ulid={entity.id}
              members={members}
              canManageMembers={entity.can_manage_members}
              isCurrentUserOwner={isCurrentUserOwner}
            />
          </div>
        </div>
      </div>
    </>
  );
}
