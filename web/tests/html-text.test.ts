import { describe, expect, it } from "vitest";
import { htmlToText } from "@/lib/html-text";

describe("htmlToText", () => {
  it("memisah blok dengan spasi, tetapi tidak memecah kata yang ditebalkan sebagian", () => {
    expect(htmlToText("<h2>Fasilitas</h2><ul><li><p>Par<strong>kir</strong></p></li><li><p>Musala</p></li></ul>")).toBe(
      "Fasilitas Parkir Musala"
    );
  });

  it("mengembalikan entitas sekali saja", () => {
    expect(htmlToText("<p>Jahit &amp; bordir &lt;cepat&gt; &amp;lt;</p>")).toBe("Jahit & bordir <cepat> &lt;");
  });
});
