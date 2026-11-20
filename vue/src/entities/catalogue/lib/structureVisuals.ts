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
 * Display name and images of a producer card.
 *
 * The name comes from the catalogue labels; the logo and the banner are the
 * structure's own pictures, which Moodle serves from its id (media.php).
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type { MediaRouter } from "@/shared/api";
import { isOpaqueEntityKey, normalizeStructureKey } from "@/shared/lib";
import type { StructureName } from "../model/catalogueLabels";

export interface StructureVisuals {
  name: string;
  acronym: string;
  logoUrl: string;
  imageUrl: string;
  hasCover: boolean;
}

/**
 * Widths asked from NaaS for producer cards (about twice their largest display
 * size, for high-density screens). Original banners can weigh more than 10 MB.
 */
export const STRUCTURE_BANNER_WIDTH = 640;
export const STRUCTURE_LOGO_WIDTH = 480;

/** Same rule as media.php: any other id would only produce a broken image. */
const SERVABLE_ID = /^[A-Za-z0-9_-]{1,128}$/;

/**
 * Display name and images of a structure.
 *
 * @param key Structure id, as a producers bucket or a Nugget carries it
 * @param names Its name and acronym from the catalogue labels
 * @param media Routes image URLs through Moodle (media.php). Without it no
 *   image is built (unit tests).
 */
export function structureVisuals(
  key: string,
  names: StructureName,
  media?: MediaRouter
): StructureVisuals {
  const id = normalizeStructureKey(key);
  const servable = !!media && SERVABLE_ID.test(id);
  const logoUrl = servable
    ? media.structure(id, "thumbnail", STRUCTURE_LOGO_WIDTH)
    : "";
  const imageUrl = servable
    ? media.structure(id, "banner", STRUCTURE_BANNER_WIDTH)
    : "";
  // A readable key (not a hash or a UUID) is better than no name at all.
  const fallbackLabel = id && !isOpaqueEntityKey(id) ? key : "";
  return {
    name: names.name || names.acronym || fallbackLabel,
    acronym: names.acronym,
    logoUrl,
    imageUrl,
    hasCover: !!imageUrl,
  };
}
