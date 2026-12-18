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
 * What the search widget asks NaaS for: typed text, facet filters, the
 * catalogue landing versus the results, and infinite-scroll paging.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { computed, nextTick, ref } from "vue";
import type { Ref } from "vue";
import { debounce } from "@/shared/lib";
import { SEARCH_FIRST_PAGE, withSearchPage } from "../lib/searchPaging";
import type {
  AggregationResult,
  Nugget,
  SearchOptions,
  SearchResult,
} from "@/shared/api";

/** Cards per page, and per skeleton grid. */
export const SEARCH_PAGE_SIZE = 9;
/** Pause in typing, in milliseconds, before the text is searched. */
export const TYPING_DEBOUNCE_MS = 500;

export interface SearchWidgetQueryOptions {
  /** useNuggetSearch().search */
  search: (
    options: SearchOptions,
    append?: boolean
  ) => Promise<SearchResult | null>;
  nuggets: Ref<Nugget[]>;
  loading: Ref<boolean>;
  loadingMore: Ref<boolean>;
  /** useNuggetSearch().error: nothing loads by itself while it is shown. */
  error: Ref<Error | null>;
  /**
   * The catalogue landing's facets, as its own load returned them. Only read:
   * the filter panel shows them until a query brings its own.
   */
  facetAggregations: Ref<Record<string, AggregationResult>>;
  /** Whether the end of the list is still in reach after a page loaded. */
  sentinelIsNear: () => boolean;
  /**
   * Show the catalogue landing's answer, which is the first page of All
   * Nuggets, instead of sending the same search again. Returns null when
   * there is no such answer (or it was already shown once).
   */
  showLandingResult?: () => SearchResult | null;
}

/** The query of the first page of All Nuggets, which the catalogue landing also runs. */
export function allNuggetsSearch(): SearchOptions {
  return withSearchPage(
    { page_size: SEARCH_PAGE_SIZE, fulltext: "" },
    SEARCH_FIRST_PAGE
  );
}

/** A producer card (or "All Nuggets") picked on the catalogue landing. */
export interface BrowsePick {
  facet: string;
  value: string;
  caption: string;
}

type CatalogueTab = "producers" | "all";

/**
 * Whether more pages remain after an answer, by NaaS's own count of pages:
 * its count of results can exceed what it delivers, and Moodle's licence
 * filter can empty a page in the middle. Null when the answer has no paging.
 */
function pagesRemain(result: SearchResult): boolean | null {
  if (typeof result.page === "number" && typeof result.pages === "number") {
    return result.page + 1 < result.pages;
  }
  return null;
}

/**
 * The last page an answer covers. Under a licence filter Moodle completes a
 * page with the following ones: the next page to ask for comes after them.
 */
function lastPageOf(result: SearchResult, asked: number): number {
  return typeof result.page === "number" && result.page > asked
    ? result.page
    : asked;
}

export function useSearchWidgetQuery(options: SearchWidgetQueryOptions) {
  const { search, nuggets, loading, loadingMore, error, facetAggregations } =
    options;

  const typed = ref("");
  const debouncedTyped = ref("");
  const filters = ref<Record<string, string[]>>({});
  const bucketCaptions = ref<Record<string, string>>({});
  /** "all" only while the teacher is in All Nuggets, opened from the landing. */
  const catalogueTab = ref<CatalogueTab>("producers");
  /**
   * The last page of the current query that arrived. Under a licence filter
   * Moodle reads on past the page asked, and its answer says how far.
   */
  const page = ref(SEARCH_FIRST_PAGE);
  const hasMore = ref(false);
  /** Facets of the current query's last unfiltered answer; null on the landing. */
  const queryAggregations = ref<Record<string, AggregationResult> | null>(null);

  /** Bumped by every new query and by every return to the landing. */
  let queryTicket = 0;
  /** Whether the last request sent was "load more" (what Retry repeats). */
  let lastRequestAppended = false;

  const activeFilterCount = computed(() =>
    Object.values(filters.value).reduce((sum, arr) => sum + arr.length, 0)
  );

  /**
   * The landing shows until the teacher types, filters or opens "All", and
   * again once the text and the filters are cleared: only All Nuggets, opened
   * from the landing, lists Nuggets without text or filter.
   */
  const showingBrowse = computed(
    () =>
      catalogueTab.value === "producers" &&
      Object.keys(filters.value).length === 0 &&
      !typed.value.trim()
  );

  /**
   * The text in the field is not searched yet (typing has not paused): the
   * cards on screen answer another text, so the list shows as loading.
   */
  const searchPending = computed(() => typed.value !== debouncedTyped.value);

  /**
   * What the filter panel offers: the facets of the current query, or the
   * landing's own when the landing shows or no unfiltered answer came yet.
   */
  const filterAggregations = computed(() =>
    showingBrowse.value || queryAggregations.value === null
      ? facetAggregations.value
      : queryAggregations.value
  );

  function optionsFor(pageNumber: number): SearchOptions {
    return withSearchPage(
      {
        page_size: SEARCH_PAGE_SIZE,
        fulltext: debouncedTyped.value,
        ...filters.value,
      },
      pageNumber
    );
  }

  const searchOptions = computed<SearchOptions>(() => optionsFor(page.value));

  /**
   * Take in the answer to the current query: its facets when the request was
   * sent without a facet filter, the last page it covers, and whether more
   * pages remain. Returns whether the next page should follow while the end
   * of the list is in view.
   */
  function applyResult(
    result: SearchResult,
    sentUnfiltered: boolean,
    append: boolean,
    loadedBefore: number
  ): boolean {
    if (!append && sentUnfiltered && result.aggregations) {
      queryAggregations.value = result.aggregations;
    }
    page.value = lastPageOf(result, page.value);
    const paged = pagesRemain(result);
    if (paged !== null) {
      hasMore.value = paged;
      return paged;
    }
    const loaded = append ? nuggets.value.length : (result.items?.length ?? 0);
    // Without paging, a page that brought nothing new ends the list.
    hasMore.value =
      loaded < result.results_count && (!append || loaded > loadedBefore);
    return hasMore.value;
  }

  /**
   * Send the current query: its first page, or with append the page after
   * the last one that arrived. The page number moves on only when the page
   * arrives. Returns whether the next page should follow.
   */
  async function doSearch(append = false): Promise<boolean> {
    if (!append) {
      queryTicket += 1;
    }
    const ticket = queryTicket;
    const target = append ? page.value + 1 : SEARCH_FIRST_PAGE;
    const sentUnfiltered = Object.keys(filters.value).length === 0;
    const loadedBefore = append ? nuggets.value.length : 0;
    lastRequestAppended = append;
    const result = await search(optionsFor(target), append);
    if (ticket !== queryTicket) {
      // The teacher went back to the landing, or a newer query was sent.
      return false;
    }
    if (!result) {
      if (!append) {
        // A failed new query: its cards are not the previous query's, and
        // there is nothing to page through.
        nuggets.value = [];
        page.value = SEARCH_FIRST_PAGE;
        hasMore.value = false;
      }
      return false;
    }
    page.value = target;
    return applyResult(result, sentUnfiltered, append, loadedBefore);
  }

  let loadMoreInFlight = false;

  /** Append the next page; keep going while the sentinel stays in view. */
  async function loadNextPage(): Promise<void> {
    if (
      loadMoreInFlight ||
      !hasMore.value ||
      loading.value ||
      loadingMore.value ||
      showingBrowse.value
    ) {
      return;
    }
    loadMoreInFlight = true;
    let keepGoing: boolean;
    try {
      keepGoing = await doSearch(true);
    } finally {
      loadMoreInFlight = false;
    }
    await nextTick();
    if (keepGoing && options.sentinelIsNear()) {
      void loadMore();
    }
  }

  /** The sentinel came near: the next page, unless an error is shown (Retry). */
  async function loadMore(): Promise<void> {
    if (error.value) {
      return;
    }
    await loadNextPage();
  }

  /**
   * Retry of the search error: a failed "load more" loads that same page
   * again and appends it; a failed new query runs again from its first page.
   */
  function retry(): void {
    if (lastRequestAppended && !showingBrowse.value) {
      void loadNextPage();
      return;
    }
    void doSearch();
  }

  /** Back on the landing: answers still on their way no longer count. */
  function leaveResults(): void {
    queryTicket += 1;
    queryAggregations.value = null;
    page.value = SEARCH_FIRST_PAGE;
    hasMore.value = false;
  }

  /**
   * Fetch cards, from the first page, only when the grid is what the teacher
   * is looking at. Clearing the text and the last filter returns to the
   * catalogue landing, which needs no list.
   */
  function refreshResults(): void {
    if (showingBrowse.value) {
      leaveResults();
      return;
    }
    void doSearch();
  }

  function onClearSearch(): void {
    typed.value = "";
    debouncedTyped.value = "";
    page.value = SEARCH_FIRST_PAGE;
    refreshResults();
  }

  const onInput = debounce(() => {
    debouncedTyped.value = typed.value;
    page.value = SEARCH_FIRST_PAGE;
    refreshResults();
  }, TYPING_DEBOUNCE_MS);

  function onFilters(
    newFilters: Record<string, string[]>,
    captions?: Record<string, string>
  ): void {
    filters.value = newFilters;
    if (captions) {
      bucketCaptions.value = { ...bucketCaptions.value, ...captions };
    }
    page.value = SEARCH_FIRST_PAGE;
    refreshResults();
  }

  function removeFilter(key: string, value: string): void {
    const current = filters.value[key] ?? [];
    const updated = current.filter((v) => v !== value);
    if (updated.length) {
      filters.value = { ...filters.value, [key]: updated };
    } else {
      const { [key]: _, ...rest } = filters.value;
      filters.value = rest;
    }
    page.value = SEARCH_FIRST_PAGE;
    refreshResults();
  }

  function clearAllFilters(): void {
    filters.value = {};
    bucketCaptions.value = {};
    page.value = SEARCH_FIRST_PAGE;
    refreshResults();
  }

  function onBrowseSelect(pick: BrowsePick): void {
    page.value = SEARCH_FIRST_PAGE;
    if (pick.facet === "all") {
      catalogueTab.value = "all";
      filters.value = {};
      bucketCaptions.value = {};
      // The landing already asked NaaS for exactly this page.
      const landing = options.showLandingResult?.();
      if (landing) {
        queryTicket += 1;
        lastRequestAppended = false;
        applyResult(landing, true, false, 0);
        return;
      }
    } else {
      catalogueTab.value = "producers";
      filters.value = { [pick.facet]: [pick.value] };
      bucketCaptions.value = { [pick.value]: pick.caption };
    }
    void doSearch();
  }

  function backToBrowse(): void {
    catalogueTab.value = "producers";
    typed.value = "";
    debouncedTyped.value = "";
    filters.value = {};
    bucketCaptions.value = {};
    leaveResults();
  }

  return {
    typed,
    filters,
    bucketCaptions,
    activeFilterCount,
    showingBrowse,
    searchPending,
    filterAggregations,
    searchOptions,
    hasMore,
    doSearch,
    loadMore,
    retry,
    refreshResults,
    onClearSearch,
    onInput,
    onFilters,
    removeFilter,
    clearAllFilters,
    onBrowseSelect,
    backToBrowse,
  };
}
