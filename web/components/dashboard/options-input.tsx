"use client";

import { useRef, useState, type ClipboardEvent, type KeyboardEvent } from "react";
import { XIcon } from "lucide-react";

/** Cerminan batas `SyncFieldsRequest`; API tetap yang memutuskan. */
const MAX_OPTIONS = 20;
const MAX_LENGTH = 100;

/**
 * Daftar pilihan sebagai label-label: ketik, Enter, dan silang untuk
 * menghapus. Teks yang belum di-Enter ikut masuk saat kotaknya ditinggalkan,
 * supaya pilihan terakhir tidak hilang saat pemilik langsung menekan
 * "Simpan". Tempel beberapa baris sekaligus menjadi beberapa pilihan.
 */
export function OptionsInput({
  id,
  value,
  onChange,
  invalid,
}: {
  id: string;
  value: string[];
  onChange: (options: string[]) => void;
  invalid?: boolean;
}) {
  const input = useRef<HTMLInputElement>(null);
  const [draft, setDraft] = useState("");
  const [notice, setNotice] = useState<string | null>(null);
  const full = value.length >= MAX_OPTIONS;

  function add(raw: string[]) {
    const next = [...value];
    let message: string | null = null;
    for (const entry of raw) {
      const option = entry.trim().slice(0, MAX_LENGTH);
      if (option === "") continue;
      if (next.includes(option)) message = `"${option}" sudah ada.`;
      else if (next.length >= MAX_OPTIONS) message = `Pilihan maksimal ${MAX_OPTIONS}.`;
      else next.push(option);
    }
    setDraft("");
    setNotice(message);
    if (next.length !== value.length) onChange(next);
  }

  function remove(option: string) {
    onChange(value.filter((other) => other !== option));
    setNotice(null);
    input.current?.focus();
  }

  function handleKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key === "Enter" && !event.nativeEvent.isComposing) {
      event.preventDefault();
      add([draft]);
    } else if (event.key === "Backspace" && draft === "" && value.length > 0) {
      event.preventDefault();
      remove(value[value.length - 1]);
    }
  }

  function handlePaste(event: ClipboardEvent<HTMLInputElement>) {
    const lines = event.clipboardData.getData("text").split(/\r?\n/);
    if (lines.length < 2) return;
    event.preventDefault();
    add([draft, ...lines]);
  }

  return (
    <>
      <div
        aria-invalid={invalid}
        className="mt-2 flex flex-wrap items-center gap-2 rounded-panel border border-fc-line bg-fc-surface p-2 focus-within:border-fc-primary aria-invalid:border-fc-danger-cta"
      >
        {value.length > 0 && (
          <ul className="contents">
            {value.map((option) => (
              <li
                key={option}
                className="flex min-h-11 max-w-full items-center rounded-pill bg-fc-bg-hero pl-4 text-fc-body-sm font-medium text-fc-ink"
              >
                <span className="min-w-0 [overflow-wrap:anywhere]">{option}</span>
                <button
                  type="button"
                  onClick={() => remove(option)}
                  aria-label={`Hapus pilihan ${option}`}
                  className="flex size-11 shrink-0 items-center justify-center rounded-pill text-fc-muted transition-colors hover:text-fc-danger-cta"
                >
                  <XIcon aria-hidden className="size-4" />
                </button>
              </li>
            ))}
          </ul>
        )}
        <input
          ref={input}
          id={id}
          value={draft}
          maxLength={MAX_LENGTH}
          disabled={full}
          enterKeyHint="enter"
          autoComplete="off"
          aria-describedby={`${id}-hint`}
          placeholder={full ? "" : value.length === 0 ? "Ketik pilihan pertama" : "Tambah pilihan"}
          onChange={(event) => {
            setDraft(event.target.value);
            setNotice(null);
          }}
          onKeyDown={handleKeyDown}
          onPaste={handlePaste}
          onBlur={() => draft.trim() !== "" && add([draft])}
          className="min-h-11 min-w-40 flex-1 bg-transparent px-3 text-base text-fc-ink outline-none placeholder:text-fc-muted focus-visible:outline-none"
        />
      </div>
      <p id={`${id}-hint`} aria-live="polite" className="mt-2 text-fc-body-sm text-fc-muted">
        {notice ??
          (full
            ? `Sudah ${MAX_OPTIONS} pilihan, batas terbanyak. Hapus satu untuk menggantinya.`
            : "Tekan Enter setelah tiap pilihan. Minimal dua.")}
      </p>
    </>
  );
}
