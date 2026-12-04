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
 * Tests for the structure and person key helpers.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { describe, expect, it } from "vitest";
import { isOpaqueEntityKey, isRawEntityLabel } from "./entityKeys";

describe("entity keys", () => {
  it("recognises a hash as an opaque key", () => {
    const key =
      "a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2";
    expect(isOpaqueEntityKey(key)).toBe(true);
  });

  it("recognises a structure UUID as an opaque key, not a slug", () => {
    expect(isOpaqueEntityKey("06d37c13-6ffe-4c4a-a9e3-ac227652f98c")).toBe(
      true
    );
    expect(isOpaqueEntityKey("isae-supaero")).toBe(false);
  });
});

describe("isRawEntityLabel", () => {
  it("treats a blank caption, the key itself or a hash as raw", () => {
    expect(isRawEntityLabel("  ")).toBe(true);
    expect(isRawEntityLabel("isae", "isae")).toBe(true);
    expect(isRawEntityLabel("0123456789abcdef0123")).toBe(true);
    expect(isRawEntityLabel("ISAE", "isae-supaero")).toBe(false);
  });
});
