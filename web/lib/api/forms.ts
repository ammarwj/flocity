import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type {
  ApiCollection,
  ApiResource,
  EntityForm,
  FormSubmissionDetail,
  FormSubmissionRow,
} from "@/lib/api/types";

/**
 * Pembaca dashboard formulir (Phase 4 Tahap 5, cerminan
 * `EntityFormController::index` dan `FormSubmissionController`). Mutasi
 * lewat Route Handler `app/api/entities/[ulid]/forms/**`.
 *
 * `listFormSubmissions` hanya mengembalikan `id` + `submitted_at` — API
 * memang tidak mengirim isi kiriman di daftar (data pribadi warga), dan
 * halaman daftar tidak boleh "melengkapinya" dengan mengambil detail
 * satu per satu.
 */
export async function listForms(ulid: string): Promise<EntityForm[]> {
  const res = await apiFetchAuthed<ApiResource<EntityForm[]>>(`/api/entities/${ulid}/forms`);
  return res.data;
}

export async function getForm(ulid: string, formUlid: string): Promise<EntityForm | null> {
  const forms = await listForms(ulid);
  return forms.find((form) => form.id === formUlid) ?? null;
}

export async function listFormSubmissions(
  ulid: string,
  formUlid: string,
  page: number
): Promise<ApiCollection<FormSubmissionRow>> {
  const qs = page > 1 ? `?page=${page}` : "";
  return apiFetchAuthed<ApiCollection<FormSubmissionRow>>(
    `/api/entities/${ulid}/forms/${formUlid}/submissions${qs}`
  );
}

export async function getFormSubmission(ulid: string): Promise<FormSubmissionDetail> {
  const res = await apiFetchAuthed<ApiResource<FormSubmissionDetail>>(`/api/submissions/${ulid}`);
  return res.data;
}
