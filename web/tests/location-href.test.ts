import { describe, expect, it } from "vitest";
import { locationHref } from "@/lib/entity-links";

const location = { address: "Jl. Merdeka 1", province: "NTT", regency: "Kota Kupang", district: null, village: null };

describe("Petunjuk arah", () => {
  it("memakai tautan pemilik kalau diisi, kalau tidak mencari dari alamat", () => {
    const maps_url = "https://maps.app.goo.gl/AbC123";
    const search = "https://www.google.com/maps/search/?api=1&query=Jl.%20Merdeka%201%2C%20Kota%20Kupang%2C%20NTT";
    expect(locationHref({ ...location, maps_url })).toBe(maps_url);
    expect(locationHref({ ...location, address: null, maps_url })).toBe(maps_url);
    expect(locationHref({ ...location, maps_url: null })).toBe(search);
    expect(locationHref(location)).toBe(search);
  });

  it("tidak ada tujuan tanpa tautan dan alamat", () => {
    expect(locationHref({ ...location, address: null })).toBeNull();
    expect(locationHref(null)).toBeNull();
  });
});
