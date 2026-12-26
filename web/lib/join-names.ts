/** "Advance dan Premium", "Basic, Advance, dan Premium". */
export function joinNames(names: string[]): string {
  return new Intl.ListFormat("id-ID", { type: "conjunction" }).format(names);
}
