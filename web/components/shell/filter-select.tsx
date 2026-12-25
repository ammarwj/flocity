"use client";

import { useRouter } from "next/navigation";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import type { FilterOption } from "@/components/shell/filter-bar";

/**
 * Dropdown di bilah filter: dimensi kedua, pilihan lebih dari 4, atau
 * daftar dari database. Client hanya karena `Select` butuh `onValueChange`.
 */
export function FilterSelect({
  label,
  value,
  options,
}: {
  label: string;
  value: string;
  options: FilterOption[];
}) {
  const router = useRouter();

  return (
    <Select
      value={value}
      onValueChange={(next) => {
        const target = options.find((option) => option.value === (next ?? ""));
        if (target) router.push(target.href, { scroll: false });
      }}
      items={options.map((option) => ({ value: option.value, label: option.label }))}
    >
      <SelectTrigger
        aria-label={label}
        className="w-full text-fc-body-sm font-medium text-fc-ink-soft data-placeholder:text-fc-ink-soft sm:w-60"
      >
        <SelectValue placeholder={options[0]?.label} />
      </SelectTrigger>
      <SelectContent>
        {options.map((option) => (
          <SelectItem key={option.value} value={option.value}>
            {option.label}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}
