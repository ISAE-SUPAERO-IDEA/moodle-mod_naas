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
 * Put the names NaaS sent with an answer on a Nugget: its authors and domains.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type {
  CatalogueEntities,
  Domain,
  DomainLabel,
  Nugget,
  Person,
  PersonLabel,
} from "@/shared/api";

function text(value: unknown): string {
  return typeof value === "string" ? value.trim() : "";
}

/** The entry of a label map, when the map is one (PHP sends [] for an empty map). */
function entry<T>(map: Record<string, T> | undefined, key: string): T | null {
  if (!map || typeof map !== "object" || Array.isArray(map)) {
    return null;
  }
  return Object.prototype.hasOwnProperty.call(map, key) ? map[key] : null;
}

function person(key: string, labels: CatalogueEntities): Person | null {
  const found = entry<PersonLabel>(labels.persons, key);
  if (!found || typeof found !== "object") {
    return null;
  }
  const firstname = text(found.firstname);
  const lastname = text(found.lastname);
  if (!firstname && !lastname) {
    return null;
  }
  return { email: key, firstname, lastname, bio: text(found.bio) };
}

function domain(key: string, labels: CatalogueEntities): Domain | null {
  const found = entry<DomainLabel>(labels.domains, key);
  const label = found && typeof found === "object" ? text(found.label) : "";
  return label ? { id: key, label } : null;
}

/**
 * Fill authors_data and domains_data from the labels of an answer.
 *
 * A key the labels do not name is left out, so a card never shows a hash
 * where a name should be.
 *
 * @param nugget A card of a search, or the Nugget of get_nugget / view_nugget
 * @param labels The labels of the same answer
 * @returns A copy of the Nugget
 */
export function withCatalogueLabels(
  nugget: Nugget,
  labels: CatalogueEntities | null | undefined
): Nugget {
  const known = labels ?? {};
  return {
    ...nugget,
    authors_data: (nugget.authors ?? [])
      .map((key) => person(key, known))
      .filter((found): found is Person => found !== null),
    domains_data: (nugget.domains ?? [])
      .map((key) => domain(key, known))
      .filter((found): found is Domain => found !== null),
  };
}
