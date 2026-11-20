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
 * Tests for the catalogue label store.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { afterEach, describe, expect, it } from "vitest";
import { computed } from "vue";
import {
  catalogueLabelsVersion,
  domainLabel,
  mergeCatalogueLabels,
  personDisplayName,
  personName,
  resetCatalogueLabels,
  structureName,
} from "./catalogueLabels";
import type { CatalogueLabels } from "@/shared/api";

const ISAE = "06d37c13-6ffe-4c4a-a9e3-ac227652f98c";

afterEach(() => resetCatalogueLabels());

describe("catalogue labels", () => {
  it("knows nothing before an answer came", () => {
    expect(structureName(ISAE)).toEqual({ name: "", acronym: "" });
    expect(personName("p1")).toBeNull();
    expect(personDisplayName("p1")).toBe("");
    expect(domainLabel("d1")).toBe("");
  });

  it("names the structures, persons and domains of an answer", () => {
    mergeCatalogueLabels({
      structures: { [ISAE]: { name: " ISAE-SUPAERO ", acronym: "ISAE" } },
      persons: { p1: { firstname: "Ada", lastname: "Lovelace", bio: "Math" } },
      domains: { d1: "Aeronautics" },
    });
    expect(structureName(ISAE)).toEqual({
      name: "ISAE-SUPAERO",
      acronym: "ISAE",
    });
    expect(personName("p1")).toEqual({
      firstname: "Ada",
      lastname: "Lovelace",
      bio: "Math",
    });
    expect(personDisplayName("p1")).toBe("Ada Lovelace");
    expect(domainLabel("d1")).toBe("Aeronautics");
  });

  it("finds a producer or an author by a prefixed bucket key", () => {
    mergeCatalogueLabels({
      structures: { [ISAE]: { acronym: "ISAE" } },
      persons: { p1: { lastname: "Lovelace" } },
    });
    expect(structureName(`managed_by:structure:${ISAE}`).acronym).toBe("ISAE");
    expect(personDisplayName("authored_by:person:p1")).toBe("Lovelace");
  });

  it("keeps a known field when a later answer leaves it empty", () => {
    mergeCatalogueLabels({
      structures: { s1: { name: "Institute", acronym: "INST" } },
      persons: { p1: { firstname: "Ada", lastname: "Lovelace", bio: "Math" } },
      domains: { d1: "Aeronautics" },
    });
    mergeCatalogueLabels({
      structures: { s1: { name: null, acronym: "NEW" } },
      persons: { p1: { firstname: "Ada", lastname: "King" } },
      domains: { d1: "  " },
    });
    expect(structureName("s1")).toEqual({ name: "Institute", acronym: "NEW" });
    expect(personName("p1")).toEqual({
      firstname: "Ada",
      lastname: "King",
      bio: "Math",
    });
    expect(domainLabel("d1")).toBe("Aeronautics");
  });

  it("treats a person without any name as unknown", () => {
    mergeCatalogueLabels({ persons: { p1: { bio: "Only a bio" } } });
    expect(personName("p1")).toBeNull();
  });

  it("ignores missing, empty and malformed label maps", () => {
    mergeCatalogueLabels(undefined);
    mergeCatalogueLabels(null);
    mergeCatalogueLabels({
      structures: [],
      persons: { p1: "not an object", p2: null },
      domains: { d1: 12 },
    } as unknown as CatalogueLabels);
    expect(personName("p1")).toBeNull();
    expect(personName("p2")).toBeNull();
    expect(domainLabel("d1")).toBe("");
  });

  it("updates what reads it when new names arrive", () => {
    const shown = computed(() => structureName("s1").acronym);
    const version = computed(() => catalogueLabelsVersion());
    const before = version.value;
    expect(shown.value).toBe("");
    mergeCatalogueLabels({ structures: { s1: { acronym: "INST" } } });
    expect(shown.value).toBe("INST");
    expect(version.value).toBe(before + 1);
  });

  it("forgets every name on reset", () => {
    mergeCatalogueLabels({
      structures: { s1: { acronym: "INST" } },
      persons: { p1: { firstname: "Ada" } },
      domains: { d1: "Aeronautics" },
    });
    resetCatalogueLabels();
    expect(structureName("s1").acronym).toBe("");
    expect(personName("p1")).toBeNull();
    expect(domainLabel("d1")).toBe("");
  });
});
