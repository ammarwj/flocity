"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import { SearchableSelect } from "@/components/ui/combobox";
import type { District, EntityLocationAuthed, Province, Regency, Village } from "@/lib/api/types";
import {
  getDistrictsClient,
  getRegenciesClient,
  getVillagesClient,
} from "@/lib/api/regions-client";
import {
  updateLocationAction,
  type UpdateLocationState,
} from "@/app/dashboard/entitas/[ulid]/lokasi/actions";

const initialState: UpdateLocationState = { errors: {}, message: null, success: false };

/**
 * Wilayah berjenjang: tiap pilihan memicu fetch anak berikutnya
 * (province → regency → district → village). `provinces` awal datang
 * dari server component pemanggil (`getProvinces()`, "use cache"); tiga
 * level di bawahnya di-fetch client-side lewat `lib/api/regions-client.ts`
 * karena bergantung pada pilihan user, bukan diketahui saat render server.
 *
 * Peta/geolocation TIDAK dipasang di sini (CLAUDE.md "Peta & geolocation
 * ditunda ke Phase 3") — hanya pilihan wilayah + alamat teks.
 *
 * Keempat level bisa diketik untuk dicari (`SearchableSelect`). Nilai
 * dikirim ke server action lewat `<input type="hidden">` eksplisit, bukan
 * input combobox-nya: input itu berisi LABEL yang tampil ("Kota Kupang"),
 * sedangkan action membaca KODE (`regency_code`).
 */
export function EditLocationForm({
  ulid,
  location,
  provinces,
}: {
  ulid: string;
  location: EntityLocationAuthed;
  provinces: Province[];
}) {
  const action = updateLocationAction.bind(null, ulid);
  const [state, formAction, pending] = useActionState(action, initialState);

  const [mapsUrl, setMapsUrl] = useState(location.maps_url ?? "");
  const [provinceCode, setProvinceCode] = useState(location.province?.code ?? "");
  const [regencyCode, setRegencyCode] = useState(location.regency?.code ?? "");
  const [districtCode, setDistrictCode] = useState(location.district?.code ?? "");
  const [villageCode, setVillageCode] = useState(location.village?.code ?? "");

  const [regencies, setRegencies] = useState<Regency[]>([]);
  const [districts, setDistricts] = useState<District[]>([]);
  const [villages, setVillages] = useState<Village[]>([]);

  useEffect(() => {
    if (state.success) toast.success("Tersimpan");
  }, [state.success]);

  // Muat anak awal dari lokasi tersimpan (kalau ada) supaya dropdown
  // regency/district/village yang sudah terisi tetap menampilkan opsinya,
  // bukan kosong sampai user mengubah pilihan di atasnya.
  useEffect(() => {
    if (location.province?.code) {
      getRegenciesClient(location.province.code).then(setRegencies).catch(() => setRegencies([]));
    }
    if (location.regency?.code) {
      getDistrictsClient(location.regency.code).then(setDistricts).catch(() => setDistricts([]));
    }
    if (location.district?.code) {
      getVillagesClient(location.district.code).then(setVillages).catch(() => setVillages([]));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  async function handleProvinceChange(value: string) {
    setProvinceCode(value);
    setRegencyCode("");
    setDistrictCode("");
    setVillageCode("");
    setDistricts([]);
    setVillages([]);
    setRegencies(value ? await getRegenciesClient(value) : []);
  }

  async function handleRegencyChange(value: string) {
    setRegencyCode(value);
    setDistrictCode("");
    setVillageCode("");
    setVillages([]);
    setDistricts(value ? await getDistrictsClient(value) : []);
  }

  async function handleDistrictChange(value: string) {
    setDistrictCode(value);
    setVillageCode("");
    setVillages(value ? await getVillagesClient(value) : []);
  }

  const toOptions = (items: { code: string; name: string }[]) =>
    items.map((item) => ({ value: item.code, label: item.name }));

  return (
    <form action={formAction} className="flex flex-col gap-5">
      {state.message && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {state.message}
        </p>
      )}

      <div>
        <Label htmlFor="address">Alamat</Label>
        <Textarea
          id="address"
          name="address"
          maxLength={1000}
          defaultValue={location.address ?? ""}
          className="mt-2"
          placeholder="Nama jalan, nomor, RT/RW."
        />
        <FieldError messages={state.errors.address} />
      </div>

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div>
          <Label htmlFor="province_code">Provinsi</Label>
          <input type="hidden" name="province_code" value={provinceCode} />
          <SearchableSelect
            id="province_code"
            placeholder="Pilih provinsi"
            options={toOptions(provinces)}
            value={provinceCode}
            onValueChange={(v) => void handleProvinceChange(v)}
            aria-invalid={Boolean(state.errors.province_code?.length)}
            className="mt-2 w-full"
          />
          <FieldError messages={state.errors.province_code} />
        </div>

        <div>
          <Label htmlFor="regency_code">Kabupaten/Kota</Label>
          <input type="hidden" name="regency_code" value={regencyCode} />
          <SearchableSelect
            id="regency_code"
            placeholder={!provinceCode ? "Pilih provinsi dulu" : "Pilih kabupaten/kota"}
            options={toOptions(regencies)}
            value={regencyCode}
            onValueChange={(v) => void handleRegencyChange(v)}
            disabled={!provinceCode}
            aria-invalid={Boolean(state.errors.regency_code?.length)}
            className="mt-2 w-full"
          />
          <FieldError messages={state.errors.regency_code} />
        </div>

        <div>
          <Label htmlFor="district_code">Kecamatan</Label>
          <input type="hidden" name="district_code" value={districtCode} />
          <SearchableSelect
            id="district_code"
            placeholder={!regencyCode ? "Pilih kabupaten/kota dulu" : "Pilih kecamatan"}
            options={toOptions(districts)}
            value={districtCode}
            onValueChange={(v) => void handleDistrictChange(v)}
            disabled={!regencyCode}
            aria-invalid={Boolean(state.errors.district_code?.length)}
            className="mt-2 w-full"
          />
          <FieldError messages={state.errors.district_code} />
        </div>

        <div>
          <Label htmlFor="village_code">Desa/Kelurahan</Label>
          <input type="hidden" name="village_code" value={villageCode} />
          <SearchableSelect
            id="village_code"
            placeholder={!districtCode ? "Pilih kecamatan dulu" : "Pilih desa/kelurahan"}
            options={toOptions(villages)}
            value={villageCode}
            onValueChange={setVillageCode}
            disabled={!districtCode}
            aria-invalid={Boolean(state.errors.village_code?.length)}
            className="mt-2 w-full"
          />
          <FieldError messages={state.errors.village_code} />
        </div>
      </div>

      <div>
        <Label htmlFor="maps_url">Tautan Google Maps (opsional)</Label>
        <Input
          id="maps_url"
          name="maps_url"
          inputMode="url"
          autoComplete="off"
          value={mapsUrl}
          onChange={(event) => setMapsUrl(event.target.value)}
          placeholder="https://maps.app.goo.gl/..."
          aria-describedby="maps_url_hint"
          aria-invalid={Boolean(state.errors.maps_url?.length)}
          className="mt-2 w-full"
        />
        <p id="maps_url_hint" className="mt-2 max-w-[70ch] text-fc-body-sm text-fc-muted">
          Dibuka saat pengunjung menekan Petunjuk arah. Kalau kosong, lokasinya dicari dari alamat.
        </p>
        <FieldError messages={state.errors.maps_url} />
      </div>

      <Button type="submit" size="lg" disabled={pending} className="self-start">
        {pending ? "Menyimpan..." : "Simpan"}
      </Button>
    </form>
  );
}
