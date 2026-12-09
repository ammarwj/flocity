import type { Metadata } from "next";
import { Suspense } from "react";
import { EntitySubNav } from "@/components/dashboard/entity-sub-nav";
import { InviteMemberForm } from "@/components/dashboard/invite-member-form";
import { MemberList } from "@/components/dashboard/member-list";
import { getEntity, listEntityMembers } from "@/lib/api/entities";
import { getCurrentUser } from "@/lib/api/auth";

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
    <Suspense fallback={null}>
      <EntityMembersContent params={props.params} />
    </Suspense>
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
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        {entity.name}
      </h1>
      <div className="mt-6">
        <EntitySubNav ulid={entity.id} active="anggota" />
      </div>

      <div className="mt-7 flex max-w-[800px] flex-col gap-6">
        {entity.can_manage_members && (
          <div className="rounded-card bg-fc-surface p-6 shadow-fc-card">
            <h2 className="text-fc-h3-card font-semibold text-fc-ink">Undang Pengelola</h2>
            <p className="mt-1 text-fc-body-sm text-fc-muted">
              Pengguna harus sudah memiliki akun Flo City.
            </p>
            <div className="mt-4">
              <InviteMemberForm ulid={entity.id} />
            </div>
          </div>
        )}

        <div className="rounded-card bg-fc-surface p-6 shadow-fc-card">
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
    </div>
  );
}
