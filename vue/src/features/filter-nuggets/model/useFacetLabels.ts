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
 * Labels of the facet filter panel.
 *
 * Domain, producer and author buckets are keyed by entity ids. Their names
 * come from the catalogue labels NaaS sent with the same answer; an author or
 * a producer NaaS cannot name gets a readable fallback.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { useNaasConfig } from "@/shared/config";
import {
  domainLabel,
  personDisplayName,
  structureName,
} from "@/entities/catalogue";
import { facetNeedsNetworkLabels } from "../lib/searchAggregations";
import type { FacetLabelLookup } from "../lib/facetColumns";
import { isRawEntityLabel } from "@/shared/lib";

/** Name of an entity bucket from the catalogue labels; "" when unknown. */
function entityLabel(aggName: string, key: string): string {
  if (aggName === "producers") {
    const names = structureName(key);
    return names.acronym || names.name;
  }
  if (aggName === "authors") {
    return personDisplayName(key).toUpperCase();
  }
  return domainLabel(key);
}

export function useFacetLabels(): FacetLabelLookup {
  const config = useNaasConfig();

  /** Readable label for authors / producers NaaS cannot name. */
  function fallbackFor(aggName: string): string {
    if (aggName === "authors") return config.labels.unknown_author;
    if (aggName === "producers") return config.labels.unknown_producer;
    return "";
  }

  function localLabel(aggName: string, key: string): string {
    if (!facetNeedsNetworkLabels(aggName)) {
      return config.labels.metadata[key] ?? key;
    }
    const label = entityLabel(aggName, key);
    if (label && !isRawEntityLabel(label, key)) {
      return label;
    }
    return fallbackFor(aggName) || key;
  }

  /** A producer's full name, as the tooltip of its acronym. */
  function titleFor(aggName: string, key: string): string {
    if (aggName !== "producers") {
      return "";
    }
    const { name } = structureName(key);
    return name && name !== localLabel(aggName, key) ? name : "";
  }

  return { localLabel, titleFor };
}
