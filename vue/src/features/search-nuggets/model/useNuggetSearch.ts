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
 * Composable that drives search queries for the NuggetSearchWidget and
 * NuggetSearchFilter components.
 *
 * Every search is one live call: Moodle asks NaaS for the page of cards, the
 * facets and the names they show. The names go into the catalogue labels and
 * onto the cards. A late answer of an older query never replaces a newer one.
 *
 * @copyright  2024 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { ref } from "vue";
import { useMoodleService } from "@/shared/api";
import { useNaasConfig } from "@/shared/config";
import { withCatalogueLabels } from "@/entities/nugget";
import { mergeCatalogueLabels } from "@/entities/catalogue";
import type { Nugget, SearchOptions, SearchResult } from "@/shared/api";

/** Store the names of an answer and put them on its cards. */
function named(result: SearchResult): SearchResult {
  mergeCatalogueLabels(result?.entities);
  const items = Array.isArray(result?.items) ? result.items : [];
  return {
    ...result,
    items: items.map((item) => withCatalogueLabels(item, result.entities)),
  };
}

export function useNuggetSearch(opts: { initialLoading?: boolean } = {}) {
  const service = useMoodleService();
  const config = useNaasConfig();

  const nuggets = ref<Nugget[]>([]);
  const searchResult = ref<SearchResult | null>(null);
  const loading = ref(opts.initialLoading ?? false);
  const loadingMore = ref(false);
  const error = ref<Error | null>(null);

  // Bumped by every new query (not by "load more"): answers of older ones are dropped.
  let searchGeneration = 0;

  function paint(result: SearchResult, append: boolean): SearchResult {
    if (append) {
      nuggets.value.push(...result.items);
      searchResult.value = { ...result, items: nuggets.value };
    } else {
      nuggets.value = result.items;
      searchResult.value = result;
    }
    return searchResult.value;
  }

  async function search(
    options: SearchOptions,
    append = false
  ): Promise<SearchResult | null> {
    const generation = append ? searchGeneration : ++searchGeneration;
    try {
      if (append) {
        loadingMore.value = true;
      } else {
        loading.value = true;
      }
      error.value = null;

      const raw = await service.searchNuggets(options, config.courseId);
      if (generation !== searchGeneration) {
        return null;
      }
      return paint(named(raw), append);
    } catch (e) {
      if (generation !== searchGeneration) {
        return null;
      }
      error.value = e as Error;
      return null;
    } finally {
      if (generation === searchGeneration) {
        loading.value = false;
        loadingMore.value = false;
      }
    }
  }

  /**
   * Show an answer the widget already holds (the catalogue landing's first
   * page) as a new query, without asking NaaS again.
   */
  function show(result: SearchResult): SearchResult {
    searchGeneration++;
    loading.value = false;
    loadingMore.value = false;
    error.value = null;
    return paint(named(result), false);
  }

  /** The Nugget saved with the activity, live from NaaS, with its names. */
  async function getNuggetById(nuggetId: string): Promise<Nugget | null> {
    try {
      const raw = await service.getNugget(nuggetId, config.courseId);
      mergeCatalogueLabels(raw.entities);
      return withCatalogueLabels(raw, raw.entities);
    } catch (e) {
      error.value = e as Error;
      return null;
    }
  }

  return {
    nuggets,
    searchResult,
    loading,
    loadingMore,
    error,
    search,
    show,
    getNuggetById,
  };
}
