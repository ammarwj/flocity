/**
 * Nama metode pembayaran Midtrans (`payment_type`) dalam bahasa pembeli.
 * Sama dengan daftar di `api/app/Http/Controllers/Api/InvoiceController.php`
 * (PDF invoice); kode yang tidak dikenal ditampilkan apa adanya, supaya
 * metode baru dari Midtrans tetap terbaca alih-alih hilang.
 */
const PAYMENT_TYPE_LABELS: Record<string, string> = {
  bank_transfer: "Transfer bank (VA)",
  echannel: "Mandiri Bill Payment",
  permata: "Transfer bank (VA)",
  qris: "QRIS",
  gopay: "GoPay",
  shopeepay: "ShopeePay",
  credit_card: "Kartu kredit",
};

export function paymentTypeLabel(type: string | null | undefined): string {
  if (!type) return "-";
  return PAYMENT_TYPE_LABELS[type] ?? type;
}

/**
 * `fraud_status` Midtrans. `accept` adalah keadaan normal dan tidak perlu
 * menarik perhatian; `deny`/`challenge` perlu dilihat staf.
 */
export function fraudStatusLabel(status: string | null | undefined): string | null {
  if (!status) return null;
  if (status === "accept") return "Aman";
  if (status === "challenge") return "Perlu ditinjau";
  if (status === "deny") return "Ditolak sistem antipenipuan";
  return status;
}
