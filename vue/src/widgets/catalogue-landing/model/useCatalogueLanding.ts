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
 * Catalogue landing state: one live search for the whole catalogue.
 *
 * The landing asks NaaS once for the first page of All Nuggets. Its facets
 * give the producer cards and the filter panel, its count the All Nuggets
 * card, and its labels the names. Opening All Nuggets then shows that same
 * answer instead of asking again. When NaaS cannot be reached the landing
 * says so and offers a retry: there is no copy of the catalogue to fall back on.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { ref } from "vue";
import { errorMessage } from "@/shared/api";
import { mergeCatalogueLabels } from "@/entities/catalogue";
import type {
  AggregationResult,
  INaasApiService,
  SearchOptions,
  SearchResult,
} from "@/shared/api";

export interface CatalogueLandingOptions {
  service: Pick<INaasApiService, "searchNuggets">;
  courseId: number;
  /** The search of the first page of All Nuggets. */
  searchOptions: SearchOptions;
}

export function useCatalogueLanding(options: CatalogueLandingOptions) {
  const { service, courseId, searchOptions } = options;

  const facetAggregations = ref<Record<string, AggregationResult>>({});
  const catalogueResultsCount = ref(0);
  /** The landing search is on its way: the producer cards show skeletons. */
  const catalogueLoading = ref(true);
  /** Set when NaaS could not be reached: the landing shows an error instead. */
  const catalogueError = ref<Error | null>(null);

  /** The landing's answer until All Nuggets shows it. */
  let unshown: SearchResult | null = null;
  let load = 0;

  function showLanding(result: SearchResult | null): void {
    mergeCatalogueLabels(result?.entities);
    facetAggregations.value = result?.aggregations ?? {};
    catalogueResultsCount.value = Number(result?.results_count ?? 0);
    unshown = result;
  }

  /** Ask NaaS for the catalogue (on mount, and on Retry). */
  async function loadCatalogue(): Promise<void> {
    const ticket = ++load;
    catalogueLoading.value = true;
    catalogueError.value = null;
    unshown = null;
    try {
      const result = await service.searchNuggets(searchOptions, courseId);
      if (ticket === load) {
        showLanding(result);
      }
    } catch (e) {
      if (ticket !== load) {
        return;
      }
      catalogueError.value =
        e instanceof Error ? e : new Error(errorMessage(e));
    } finally {
      if (ticket === load) {
        catalogueLoading.value = false;
      }
    }
  }

  /** The landing's answer, once: All Nuggets shows it without a new search. */
  function takeLandingResult(): SearchResult | null {
    const result = unshown;
    unshown = null;
    return result;
  }

  return {
    facetAggregations,
    catalogueResultsCount,
    catalogueLoading,
    catalogueError,
    loadCatalogue,
    takeLandingResult,
  };
}
