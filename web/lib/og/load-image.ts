import "server-only";
import sharp from "sharp";

const MAX_SOURCE_BYTES = 10 * 1024 * 1024;

/** Hanya dari host R2 yang dikonfigurasi. `null` = gagal, pemanggil yang memutuskan akibatnya. */
export async function loadImage(url: string, width: number, height: number): Promise<string | null> {
  try {
    const { protocol, hostname } = new URL(url);
    if (protocol !== "https:" || hostname !== process.env.NEXT_PUBLIC_R2_HOSTNAME) return null;

    const response = await fetch(url, { redirect: "error", signal: AbortSignal.timeout(5000) });
    if (!response.ok || Number(response.headers.get("content-length") ?? 0) > MAX_SOURCE_BYTES) return null;

    // `flatten`: JPEG tidak punya transparansi, logo tembus pandang jadi berlatar putih.
    const resized = await sharp(Buffer.from(await response.arrayBuffer()))
      .resize(width, height, { fit: "cover" })
      .flatten({ background: "#FFFFFF" })
      .png()
      .toBuffer();
    return `data:image/png;base64,${resized.toString("base64")}`;
  } catch (error) {
    console.error("Gambar gagal diambil", String(error));
    return null;
  }
}
