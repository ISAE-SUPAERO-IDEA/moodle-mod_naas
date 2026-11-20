// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * The names of the catalogue: one store, fed by every search and Nugget answer.
 *
 * NaaS sends with each answer the names of the producers, authors and domains
 * it shows (`labels`). They are merged here, so the landing, the facet panel
 * and the About sheet read them synchronously, without asking Moodle again.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { reactive, ref } from "vue";
import { normalizePersonKey, normalizeStructureKey } from "@/shared/lib";
import type { CatalogueLabels } from "@/shared/api";

/** Name and acronym of a structure ("" when NaaS has none). */
export type StructureName = {
  name: string;
  acronym: string;
};

/** First and last name of a person, and the biography when NaaS sent it. */
export type PersonName = {
  firstname: string;
  lastname: string;
  bio: string;
};

const store = reactive({
  structures: {} as Record<string, StructureName>,
  persons: {} as Record<string, PersonName>,
  domains: {} as Record<string, string>,
});

/** Bumped by every merge, so a view built from the names can rebuild. */
const version = ref(0);

function text(value: unknown): string {
  return typeof value === "string" ? value.trim() : "";
}

/** The entries of a map NaaS sent (PHP turns an empty one into a list). */
function entries(value: unknown): [string, unknown][] {
  if (!value || typeof value !== "object" || Array.isArray(value)) {
    return [];
  }
  return Object.entries(value as Record<string, unknown>);
}

function field(entry: unknown, name: string): string {
  return entry && typeof entry === "object"
    ? text((entry as Record<string, unknown>)[name])
    : "";
}

/** The fields of an entry, each one falling back on the value already known. */
function mergeFields<T extends Record<string, string>>(
  entry: unknown,
  known: T | undefined,
  names: (keyof T & string)[]
): T {
  const merged: Record<string, string> = {};
  for (const name of names) {
    merged[name] = field(entry, name) || known?.[name] || "";
  }
  return merged as T;
}

/**
 * Add the names of an answer to the store.
 *
 * A field the answer leaves empty keeps the value already known: a facet
 * entry carries no biography, the same author on a card does.
 */
export function mergeCatalogueLabels(
  labels: CatalogueLabels | null | undefined
): void {
  for (const [id, entry] of entries(labels?.structures)) {
    store.structures[id] = mergeFields(entry, store.structures[id], [
      "name",
      "acronym",
    ]);
  }
  for (const [key, entry] of entries(labels?.persons)) {
    store.persons[key] = mergeFields(entry, store.persons[key], [
      "firstname",
      "lastname",
      "bio",
    ]);
  }
  for (const [code, label] of entries(labels?.domains)) {
    const value = text(label);
    if (value) {
      store.domains[code] = value;
    }
  }
  version.value++;
}

/** Changes whenever names are merged: watch it to rebuild a view of them. */
export function catalogueLabelsVersion(): number {
  return version.value;
}

/** Name and acronym of a structure; empty strings when it is unknown. */
export function structureName(key: string): StructureName {
  const found =
    store.structures[key] ?? store.structures[normalizeStructureKey(key)];
  return { name: found?.name ?? "", acronym: found?.acronym ?? "" };
}

/** Names of a person, or null when NaaS named no such person. */
export function personName(key: string): PersonName | null {
  const found = store.persons[key] ?? store.persons[normalizePersonKey(key)];
  return found && (found.firstname || found.lastname) ? { ...found } : null;
}

/** "Firstname Lastname" of a person; "" when it is unknown. */
export function personDisplayName(key: string): string {
  const person = personName(key);
  return person ? `${person.firstname} ${person.lastname}`.trim() : "";
}

/** Label of a domain code; "" when it is unknown. */
export function domainLabel(code: string): string {
  return store.domains[code] ?? "";
}

/** Forget every name (tests). */
export function resetCatalogueLabels(): void {
  for (const map of [store.structures, store.persons, store.domains]) {
    for (const key of Object.keys(map)) {
      delete map[key];
    }
  }
}
