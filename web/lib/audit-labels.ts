/**
 * Label audit log dalam bahasa pembaca, bukan kode internal. Kodenya tetap
 * ditampilkan kecil di bawah label (berguna saat mencocokkan dengan log
 * server), dan aksi yang belum ada di daftar ini jatuh ke kodenya apa
 * adanya: daftar yang tertinggal dari API membuat label hilang, bukan
 * membuat baris hilang.
 */
const ACTION_LABELS: Record<string, string> = {
  "auth.login": "Masuk",
  "auth.logout": "Keluar",
  "auth.password_reset": "Atur ulang kata sandi",
  "auth.email_changed": "Ganti alamat email",
  "auth.impersonation.started": "Mulai masuk sebagai pengguna",
  "auth.impersonation.stopped": "Kembali dari masuk sebagai pengguna",
  "user.status.changed": "Ubah status akun",
  "user.platform_role.changed": "Ubah peran platform",
  "permission.platform.clear": "Hapus izin khusus platform",
  "permission.entity.clear": "Hapus izin khusus entitas",
  "entity.published": "Publikasikan entitas",
  "entity.unpublished": "Batalkan publikasi entitas",
  "entity.status.changed": "Ubah status entitas",
  "entity.member.invited": "Undang pengelola",
  "entity.member.removed": "Keluarkan pengelola",
  "verification.decided": "Putuskan verifikasi",
  "entity_article.published": "Terbitkan artikel",
  "entity_article.unpublished": "Tarik artikel",
  "entity_form.created": "Buat formulir",
  "entity_form.updated": "Ubah formulir",
  "entity_form.fields_updated": "Ubah isian formulir",
  "entity_form.deleted": "Hapus formulir",
  "form_submission.deleted": "Hapus kiriman formulir",
  "form_submission.exported": "Ekspor kiriman formulir",
  "plan.created": "Buat paket",
  "plan.updated": "Ubah paket",
  "plan.features.synced": "Ubah fitur paket",
  "feature.created": "Buat fitur",
  "feature.updated": "Ubah fitur",
  "invoice.issued": "Terbitkan tagihan",
  "invoice.payment_method_changed": "Ganti metode bayar",
  "invoice.settled_by_discount": "Lunas dengan kode diskon, tanpa pembayaran",
  "discount_code.created": "Buat kode diskon",
  "discount_code.updated": "Ubah kode diskon",
  "payment.pending": "Midtrans: menunggu pembayaran",
  "payment.paid": "Midtrans: pembayaran lunas",
  "payment.failed": "Midtrans: pembayaran gagal",
  "payment.expired": "Midtrans: pembayaran kedaluwarsa",
  "payment.refunded": "Midtrans: dana dikembalikan",
  "subscription.activated": "Aktifkan langganan",
  "subscription.entered_grace": "Langganan masuk masa tenggang",
  "subscription.expired": "Langganan berakhir",
  "subscription.expiring_notified": "Kirim pengingat langganan",
  "subscription.downgrade_scheduled": "Jadwalkan turun paket",
  "subscription.downgrade_cancelled": "Batalkan turun paket",
  "subscription.scheduled_downgrade_applied": "Terapkan turun paket",
  "subscription.downgrade_rejected_anomaly": "Tolak turun paket (anomali)",
  "public_service.created": "Tambah layanan publik",
  "public_service.updated": "Ubah layanan publik",
  "public_service.deleted": "Hapus layanan publik",
  "public_service.verified": "Verifikasi layanan publik",
  "public_service.published": "Publikasikan layanan publik",
  "public_service.unpublished": "Batalkan publikasi layanan publik",
  "advertiser.created": "Tambah pengiklan",
  "advertiser.updated": "Ubah pengiklan",
  "advertiser.deleted": "Hapus pengiklan",
  "advertisement.created": "Tambah iklan",
  "advertisement.updated": "Ubah iklan",
  "advertisement.image_replaced": "Ganti gambar iklan",
  "advertisement.deleted": "Hapus iklan",
};

const SUBJECT_LABELS: Record<string, string> = {
  user: "Akun",
  users: "Akun",
  entity: "Entitas",
  entity_member: "Pengelola",
  entity_verification: "Verifikasi",
  entity_article: "Artikel",
  entity_form: "Formulir",
  form_submission: "Kiriman formulir",
  plan: "Paket",
  feature: "Fitur",
  invoice: "Tagihan",
  public_service: "Layanan publik",
  public_service_report: "Laporan warga",
  advertiser: "Pengiklan",
  advertisement: "Iklan",
};

export function auditActionLabel(action: string): string | null {
  if (ACTION_LABELS[action]) return ACTION_LABELS[action];
  // `payment.<status_midtrans>` ditulis dinamis oleh handler webhook.
  if (action.startsWith("payment.")) return `Pembayaran: ${action.slice("payment.".length)}`;
  return null;
}

export function auditSubjectLabel(subject: string): string {
  return SUBJECT_LABELS[subject] ?? subject;
}
