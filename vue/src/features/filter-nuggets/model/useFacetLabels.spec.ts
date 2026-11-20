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
 * Tests for the facet labels, read from the catalogue labels.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { afterEach, describe, it, expect } from "vitest";
import { useFacetLabels } from "./useFacetLabels";
import { withProviders } from "@/test/withProviders";
import {
  mergeCatalogueLabels,
  resetCatalogueLabels,
} from "@/entities/catalogue";

const naasConfig = {
  courseId: 7,
  labels: {
    unknown_author: "Unknown author",
    unknown_producer: "Unknown producer",
    metadata: { beginner: "Beginner" },
  },
};

const ISAE = "06d37c13-6ffe-4c4a-a9e3-ac227652f98c";
const hash = (n: number) => n.toString(16).padStart(32, "0");

function setup() {
  return withProviders({}, () => useFacetLabels(), naasConfig);
}

afterEach(() => resetCatalogueLabels());

describe("useFacetLabels", () => {
  it("uses lang strings for plain facets, the raw key otherwise", () => {
    const { localLabel, titleFor } = setup();
    expect(localLabel("level", "beginner")).toBe("Beginner");
    expect(localLabel("level", "expert")).toBe("expert");
    expect(titleFor("level", "beginner")).toBe("");
    // Entity facets never fall back to lang strings.
    expect(localLabel("related_domains", "beginner")).toBe("beginner");
  });

  it("names producers, authors and domains from the catalogue labels", () => {
    mergeCatalogueLabels({
      structures: {
        [ISAE]: { name: "ISAE-SUPAERO", acronym: "ISAE" },
        enac: { name: "ENAC", acronym: "" },
      },
      persons: { [hash(1)]: { firstname: "Ada", lastname: "Lovelace" } },
      domains: { "01.02": "Aerospace" },
    });
    const { localLabel, titleFor } = setup();
    expect(localLabel("producers", `managed_by:structure:${ISAE}`)).toBe(
      "ISAE"
    );
    expect(titleFor("producers", ISAE)).toBe("ISAE-SUPAERO");
    expect(localLabel("producers", "enac")).toBe("ENAC");
    expect(titleFor("producers", "enac")).toBe("");
    expect(localLabel("authors", `authored_by:person:${hash(1)}`)).toBe(
      "ADA LOVELACE"
    );
    expect(titleFor("authors", hash(1))).toBe("");
    expect(localLabel("related_domains", "01.02")).toBe("Aerospace");
  });

  it("gives unknown authors and producers a readable fallback", () => {
    mergeCatalogueLabels({
      structures: { [ISAE]: { acronym: ISAE } },
    });
    const { localLabel, titleFor } = setup();
    expect(localLabel("authors", hash(2))).toBe("Unknown author");
    expect(localLabel("producers", "other")).toBe("Unknown producer");
    // A label that is still the raw key is no name.
    expect(localLabel("producers", ISAE)).toBe("Unknown producer");
    expect(titleFor("producers", "other")).toBe("");
    // An unknown domain keeps its code, shown as "…" until named.
    expect(localLabel("related_domains", "09")).toBe("09");
  });
});
