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
 * Helpers on the keys NaaS uses for structures and persons.
 *
 * The catalogue names a producer by its structure id (a UUID or a slug) and an
 * author by an encrypted email (a hash). These helpers tell such a key from a
 * name a person can read.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const OPAQUE_KEY =
  /^(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32,64})$/i;

export function isOpaqueEntityKey(value: string): boolean {
  const text = value.trim();
  return OPAQUE_KEY.test(text) || /^[0-9a-f]{16,}$/i.test(text);
}

/** True when a facet caption is still the raw aggregation key, not a name. */
export function isRawEntityLabel(value: string, originalKey = ""): boolean {
  const text = value.trim();
  if (!text) {
    return true;
  }
  if (originalKey && text === originalKey) {
    return true;
  }
  return isOpaqueEntityKey(text);
}
