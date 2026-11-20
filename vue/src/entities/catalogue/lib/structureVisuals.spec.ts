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
 * Tests for structureVisuals.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { describe, expect, it } from "vitest";
import { structureVisuals } from "./structureVisuals";
import { createMediaRouter } from "@/shared/api";

const MEDIA = "https://moodle.test/mod/naas/media.php";
const media = createMediaRouter("https://moodle.test/", 7);
const KEY = "06d37c13-6ffe-4c4a-a9e3-ac227652f98c";

describe("structureVisuals", () => {
  it("names the card from the labels and builds its images from the id", () => {
    expect(
      structureVisuals(KEY, { name: "ISAE-SUPAERO", acronym: "ISAE" }, media)
    ).toEqual({
      name: "ISAE-SUPAERO",
      acronym: "ISAE",
      logoUrl: `${MEDIA}?course=7&structure=${KEY}&variant=thumbnail&w=480`,
      imageUrl: `${MEDIA}?course=7&structure=${KEY}&variant=banner&w=640`,
      hasCover: true,
    });
  });

  it("strips a relationship prefix from the key for the images", () => {
    expect(
      structureVisuals(
        `managed_by:structure:${KEY}`,
        { name: "", acronym: "ISAE" },
        media
      )
    ).toMatchObject({
      name: "ISAE",
      logoUrl: `${MEDIA}?course=7&structure=${KEY}&variant=thumbnail&w=480`,
    });
  });

  it("does not treat a hash or UUID as the producer title", () => {
    expect(structureVisuals(KEY, { name: "", acronym: "" })).toEqual({
      name: "",
      acronym: "",
      logoUrl: "",
      imageUrl: "",
      hasCover: false,
    });
  });

  it("falls back to a readable key when NaaS sends no name", () => {
    expect(structureVisuals("isae", { name: "", acronym: "" }, media)).toEqual({
      name: "isae",
      acronym: "",
      logoUrl: `${MEDIA}?course=7&structure=isae&variant=thumbnail&w=480`,
      imageUrl: `${MEDIA}?course=7&structure=isae&variant=banner&w=640`,
      hasCover: true,
    });
  });

  it("builds no image for an id media.php would refuse", () => {
    expect(
      structureVisuals("bad id/../x", { name: "Bad", acronym: "" }, media)
    ).toMatchObject({ logoUrl: "", imageUrl: "", hasCover: false });
  });
});
