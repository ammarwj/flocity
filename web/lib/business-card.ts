/** Bentuk `GET/POST/DELETE /api/entities/{ulid}/business-card` (docs/api-contract.md). */

export type CardDesign = "terang" | "blok" | "nusantara" | "custom";

export type CardTextKey = "name" | "role" | "business" | "phone" | "email" | "website" | "address";
export type CardFieldKey = CardTextKey | "logo" | "qr";

/** Letak dan ukuran dalam satuan 0,1 mm; hanya dipakai desain `custom`. */
export type CardField = { text: string | null; show: boolean; x: number; y: number; size: number };
export type CardFields = Record<CardFieldKey, CardField>;

export type BusinessCard = {
  saved: boolean;
  design: CardDesign;
  text_color: string;
  fields: CardFields;
  image_url: string | null;
  logo_url: string | null;
  slug: string;
};

export type CardFieldLimit = { max_length: number | null; min_size: number; max_size: number };

export type BusinessCardResponse = {
  data: BusinessCard;
  meta: { enabled: boolean; fields: Record<CardFieldKey, CardFieldLimit> };
};

/** Kartu 90 x 55 mm. */
export const CARD_WIDTH = 900;
export const CARD_HEIGHT = 550;

export const CARD_FIELDS: { key: CardFieldKey; label: string }[] = [
  { key: "name", label: "Nama" },
  { key: "role", label: "Jabatan" },
  { key: "business", label: "Nama usaha atau lembaga" },
  { key: "phone", label: "Telepon atau WhatsApp" },
  { key: "email", label: "Email" },
  { key: "website", label: "Situs web" },
  { key: "address", label: "Alamat" },
  { key: "logo", label: "Logo" },
  { key: "qr", label: "QR Code profil" },
];

export const CARD_DESIGNS: { key: CardDesign; label: string }[] = [
  { key: "terang", label: "Terang" },
  { key: "blok", label: "Blok biru" },
  { key: "nusantara", label: "Nusantara" },
  { key: "custom", label: "Desain sendiri" },
];

/** Badan multipart untuk disimpan. Teks tidak dikirim untuk logo dan QR. */
export function cardFormData(
  card: Pick<BusinessCard, "design" | "text_color" | "fields">,
  image: File | null
): FormData {
  const body = new FormData();
  body.set("design", card.design);
  body.set("text_color", card.text_color);
  for (const { key } of CARD_FIELDS) {
    const field = card.fields[key];
    if (key !== "logo" && key !== "qr") body.set(`fields[${key}][text]`, field.text ?? "");
    body.set(`fields[${key}][show]`, field.show ? "1" : "0");
    body.set(`fields[${key}][x]`, String(Math.round(field.x)));
    body.set(`fields[${key}][y]`, String(Math.round(field.y)));
    body.set(`fields[${key}][size]`, String(Math.round(field.size)));
  }
  if (image) body.set("image", image);
  return body;
}
