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
 * Tests for withCatalogueLabels.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { describe, expect, it } from "vitest";
import { withCatalogueLabels } from "./nuggetLabels";
import { makeNugget } from "@/test/widgetFixtures";
import type { CatalogueEntities } from "@/shared/api";

const raw = makeNugget({
  authors: ["p1", "p2", "p3"],
  authors_data: undefined,
  domains: ["d1", "d2"],
  domains_data: undefined,
});

describe("withCatalogueLabels", () => {
  it("names the authors and domains of a Nugget", () => {
    const named = withCatalogueLabels(raw, {
      persons: {
        p1: { firstname: "Ada", lastname: "Lovelace", bio: "<p>Math</p>" },
        p2: { firstname: "Alan", lastname: " Turing " },
      },
      domains: { d1: { label: "Aeronautics" }, d2: { label: "Space" } },
    });
    expect(named.authors_data).toEqual([
      {
        email: "p1",
        firstname: "Ada",
        lastname: "Lovelace",
        bio: "<p>Math</p>",
      },
      { email: "p2", firstname: "Alan", lastname: "Turing", bio: "" },
    ]);
    expect(named.domains_data).toEqual([
      { id: "d1", label: "Aeronautics" },
      { id: "d2", label: "Space" },
    ]);
    expect(named.name).toBe(raw.name);
    expect(raw.authors_data).toBeUndefined();
  });

  it("leaves out the keys the labels do not name", () => {
    const named = withCatalogueLabels(raw, {
      persons: { p1: { firstname: "", lastname: null }, p2: null },
      domains: { d1: { label: "" }, d2: 3 },
    } as unknown as CatalogueEntities);
    expect(named.authors_data).toEqual([]);
    expect(named.domains_data).toEqual([]);
  });

  it("gives empty lists without labels, or for a Nugget without keys", () => {
    expect(withCatalogueLabels(raw, undefined)).toMatchObject({
      authors_data: [],
      domains_data: [],
    });
    const bare = { ...raw } as Partial<typeof raw>;
    delete bare.authors;
    delete bare.domains;
    expect(
      withCatalogueLabels(
        bare as typeof raw,
        {
          persons: [],
          domains: [],
        } as unknown as CatalogueEntities
      )
    ).toMatchObject({ authors_data: [], domains_data: [] });
  });

  it("does not read inherited properties as names", () => {
    const named = withCatalogueLabels(
      makeNugget({ authors: ["toString"], domains: ["constructor"] }),
      { persons: {}, domains: {} }
    );
    expect(named.authors_data).toEqual([]);
    expect(named.domains_data).toEqual([]);
  });
});
