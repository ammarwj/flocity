"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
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

      <div className="grid gap-4 sm:grid-cols-2">
        <div>
          <Label htmlFor="province_code">Provinsi</Label>
          <Select name="province_code" value={provinceCode} onValueChange={(v) => handleProvinceChange(v ?? "")}>
            <SelectTrigger id="province_code" className="mt-2 w-full">
              <SelectValue placeholder="Pilih provinsi" />
            </SelectTrigger>
            <SelectContent>
              {provinces.map((item) => (
                <SelectItem key={item.code} value={item.code}>
                  {item.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldError messages={state.errors.province_code} />
        </div>

        <div>
          <Label htmlFor="regency_code">Kabupaten/Kota</Label>
          <Select
            name="regency_code"
            value={regencyCode}
            onValueChange={(v) => handleRegencyChange(v ?? "")}
            disabled={!provinceCode}
          >
            <SelectTrigger id="regency_code" className="mt-2 w-full">
              <SelectValue placeholder="Pilih kabupaten/kota" />
            </SelectTrigger>
            <SelectContent>
              {regencies.map((item) => (
                <SelectItem key={item.code} value={item.code}>
                  {item.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldError messages={state.errors.regency_code} />
        </div>

        <div>
          <Label htmlFor="district_code">Kecamatan</Label>
          <Select
            name="district_code"
            value={districtCode}
            onValueChange={(v) => handleDistrictChange(v ?? "")}
            disabled={!regencyCode}
          >
            <SelectTrigger id="district_code" className="mt-2 w-full">
              <SelectValue placeholder="Pilih kecamatan" />
            </SelectTrigger>
            <SelectContent>
              {districts.map((item) => (
                <SelectItem key={item.code} value={item.code}>
                  {item.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldError messages={state.errors.district_code} />
        </div>

        <div>
          <Label htmlFor="village_code">Desa/Kelurahan</Label>
          <Select
            name="village_code"
            value={villageCode}
            onValueChange={(v) => setVillageCode(v ?? "")}
            disabled={!districtCode}
          >
            <SelectTrigger id="village_code" className="mt-2 w-full">
              <SelectValue placeholder="Pilih desa/kelurahan" />
            </SelectTrigger>
            <SelectContent>
              {villages.map((item) => (
                <SelectItem key={item.code} value={item.code}>
                  {item.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldError messages={state.errors.village_code} />
        </div>
      </div>

      <Button type="submit" size="lg" disabled={pending} className="self-start">
        {pending ? "Menyimpan..." : "Simpan"}
      </Button>
    </form>
  );
}
