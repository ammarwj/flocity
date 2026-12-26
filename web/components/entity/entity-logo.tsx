import Image from "next/image";
import type { PublicEntity } from "@/lib/api/types";
import { cn } from "@/lib/cn";
import { textColorForTint, tintOrDefault } from "@/lib/tint-contrast";

/** Logo entitas; tanpa logo, huruf pertama namanya di atas tint kategori. */
export function EntityLogo({
  entity,
  className,
}: {
  entity: Pick<PublicEntity, "name" | "logo" | "category">;
  /** Ukuran, radius, bingkai, dan ukuran huruf monogramnya. */
  className: string;
}) {
  if (entity.logo) {
    return (
      <div className={cn("relative shrink-0 overflow-hidden bg-fc-surface", className)}>
        <Image src={entity.logo.url} alt={`Logo ${entity.name}`} fill sizes="112px" className="object-cover" />
      </div>
    );
  }
  return (
    <div
      aria-hidden
      className={cn("grid shrink-0 place-items-center font-extrabold", className)}
      style={{ backgroundColor: tintOrDefault(entity.category.tint), color: textColorForTint(entity.category.tint) }}
    >
      {entity.name.trim().charAt(0).toUpperCase()}
    </div>
  );
}
