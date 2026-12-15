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
 * Tests for useSearchWidgetQuery: text, filters, landing and paging.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { afterEach, describe, expect, it, vi } from "vitest";
import { ref } from "vue";
import {
  SEARCH_PAGE_SIZE,
  TYPING_DEBOUNCE_MS,
  allNuggetsSearch,
  useSearchWidgetQuery,
} from "./useSearchWidgetQuery";
import { makeNugget, makeSearchResult } from "@/test/widgetFixtures";
import type {
  AggregationResult,
  Nugget,
  SearchOptions,
  SearchResult,
} from "@/shared/api";

const aircraft = makeNugget();
const orbital = makeNugget({ nugget_id: "n-orbital" });
const composite = makeNugget({ nugget_id: "n-composite" });
const levels: Record<string, AggregationResult> = {
  level: { buckets: [{ key: "beginner", docCount: 1 }] },
} as unknown as Record<string, AggregationResult>;

/**
 * A query wired to a fake search that appends pages like useNuggetSearch:
 * an Error in the list is a failed request, which sets the error.
 */
function setup(
  results: Array<SearchResult | Error | null> = [],
  near = false,
  landing: Pick<
    Parameters<typeof useSearchWidgetQuery>[0],
    "showLandingResult"
  > = {}
) {
  const nuggets = ref<Nugget[]>([]);
  const loading = ref(false);
  const loadingMore = ref(false);
  const error = ref<Error | null>(null);
  const facetAggregations = ref<Record<string, AggregationResult>>({});
  const sentinelIsNear = vi.fn(() => near);
  const search = vi.fn(async (_options: SearchOptions, append?: boolean) => {
    error.value = null;
    const result = results.length > 1 ? results.shift()! : (results[0] ?? null);
    if (result instanceof Error) {
      error.value = result;
      return null;
    }
    if (result) {
      nuggets.value = append
        ? [...nuggets.value, ...(result.items ?? [])]
        : (result.items ?? []);
    }
    return result;
  });
  const query = useSearchWidgetQuery({
    search,
    nuggets,
    loading,
    loadingMore,
    error,
    facetAggregations,
    sentinelIsNear,
    ...landing,
  });
  return {
    query,
    search,
    nuggets,
    loading,
    loadingMore,
    error,
    facetAggregations,
    sentinelIsNear,
  };
}

/** A search answer the test releases by hand. */
function deferred<T>() {
  let resolve: (value: T) => void = () => {};
  const promise = new Promise<T>((r) => (resolve = r));
  return { promise, resolve };
}

function lastOptions(search: ReturnType<typeof setup>["search"]) {
  return search.mock.lastCall?.[0];
}

const flush = () => new Promise((r) => setTimeout(r, 0));

afterEach(() => {
  vi.useRealTimers();
});

describe("useSearchWidgetQuery", () => {
  it("starts on the landing with the first page of All Nuggets", () => {
    const { query } = setup();
    expect(query.showingBrowse.value).toBe(true);
    expect(query.activeFilterCount.value).toBe(0);
    expect(query.searchOptions.value).toEqual({
      page_size: SEARCH_PAGE_SIZE,
      fulltext: "",
    });
    expect(allNuggetsSearch()).toEqual(query.searchOptions.value);
  });

  it("searches typed text once typing pauses, leaving the landing", async () => {
    vi.useFakeTimers();
    const { query, search } = setup([makeSearchResult([aircraft])]);
    expect(query.searchPending.value).toBe(false);
    query.typed.value = "wing";
    query.onInput();
    expect(query.showingBrowse.value).toBe(false);
    // Until typing pauses, the cards on screen answer another text.
    expect(query.searchPending.value).toBe(true);
    await vi.advanceTimersByTimeAsync(TYPING_DEBOUNCE_MS);
    expect(query.searchPending.value).toBe(false);
    expect(lastOptions(search)).toEqual({ page_size: 9, fulltext: "wing" });
  });

  it("returns to the landing when the typed text is erased", async () => {
    vi.useFakeTimers();
    const { query, search } = setup([
      makeSearchResult([aircraft], { results_count: 5, aggregations: levels }),
    ]);
    query.typed.value = "wing";
    query.onInput();
    await vi.advanceTimersByTimeAsync(TYPING_DEBOUNCE_MS);
    expect(query.hasMore.value).toBe(true);

    // Erased with the keyboard: the landing shows at once, without a search.
    query.typed.value = "";
    query.onInput();
    expect(query.showingBrowse.value).toBe(true);
    await vi.advanceTimersByTimeAsync(TYPING_DEBOUNCE_MS);
    expect(query.showingBrowse.value).toBe(true);
    expect(query.searchPending.value).toBe(false);
    expect(query.hasMore.value).toBe(false);
    expect(query.filterAggregations.value).toEqual({});
    expect(search).toHaveBeenCalledTimes(1);

    // The same with the clear button, and with nothing but spaces left.
    query.typed.value = "wing";
    query.onInput();
    await vi.advanceTimersByTimeAsync(TYPING_DEBOUNCE_MS);
    query.onClearSearch();
    expect(query.showingBrowse.value).toBe(true);
    query.typed.value = "wing";
    query.onInput();
    await vi.advanceTimersByTimeAsync(TYPING_DEBOUNCE_MS);
    query.typed.value = "  ";
    query.onInput();
    await vi.advanceTimersByTimeAsync(TYPING_DEBOUNCE_MS);
    expect(query.showingBrowse.value).toBe(true);
    expect(search).toHaveBeenCalledTimes(3);
  });

  it("keeps a filter's results when the text is erased, then returns to the landing", async () => {
    vi.useFakeTimers();
    const { query, search } = setup([makeSearchResult([aircraft])]);
    query.onBrowseSelect({ facet: "producers", value: "isae", caption: "I" });
    query.typed.value = "wing";
    query.onInput();
    await vi.advanceTimersByTimeAsync(TYPING_DEBOUNCE_MS);
    expect(lastOptions(search)).toEqual({
      page_size: 9,
      fulltext: "wing",
      producers: ["isae"],
    });

    query.onClearSearch();
    expect(query.showingBrowse.value).toBe(false);
    expect(lastOptions(search)).toEqual({
      page_size: 9,
      fulltext: "",
      producers: ["isae"],
    });
    query.removeFilter("producers", "isae");
    expect(query.showingBrowse.value).toBe(true);
    expect(search).toHaveBeenCalledTimes(3);
  });

  it("stays in All Nuggets when its text and filters are cleared", async () => {
    vi.useFakeTimers();
    const { query, search } = setup([makeSearchResult([aircraft])]);
    query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    query.typed.value = "wing";
    query.onInput();
    await vi.advanceTimersByTimeAsync(TYPING_DEBOUNCE_MS);
    query.typed.value = "";
    query.onInput();
    await vi.advanceTimersByTimeAsync(TYPING_DEBOUNCE_MS);
    expect(query.showingBrowse.value).toBe(false);
    expect(lastOptions(search)).toEqual({ page_size: 9, fulltext: "" });

    query.onFilters({ level: ["beginner"] });
    query.clearAllFilters();
    expect(query.showingBrowse.value).toBe(false);
    expect(lastOptions(search)).toEqual({ page_size: 9, fulltext: "" });
    expect(search).toHaveBeenCalledTimes(5);
  });

  it("stays on the landing when only spaces are typed", async () => {
    vi.useFakeTimers();
    const { query, search } = setup();
    query.typed.value = "  ";
    query.onInput();
    await vi.advanceTimersByTimeAsync(TYPING_DEBOUNCE_MS);
    expect(query.showingBrowse.value).toBe(true);
    expect(search).not.toHaveBeenCalled();
  });

  it("clears the text, searching only when the results are shown", async () => {
    const { query, search } = setup([makeSearchResult([aircraft])]);
    query.typed.value = "wing";
    query.onClearSearch();
    expect(query.typed.value).toBe("");
    expect(search).not.toHaveBeenCalled();

    query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    query.onClearSearch();
    expect(search).toHaveBeenCalledTimes(2);
  });

  it("applies panel filters, merging their captions", () => {
    const { query, search } = setup();
    query.onFilters({ language: ["fr"] }, { fr: "French" });
    query.onFilters({ level: ["beginner"] }, { beginner: "Beginner" });
    expect(query.bucketCaptions.value).toEqual({
      fr: "French",
      beginner: "Beginner",
    });
    expect(query.activeFilterCount.value).toBe(1);
    expect(query.showingBrowse.value).toBe(false);
    expect(lastOptions(search)).toEqual({
      page_size: 9,
      fulltext: "",
      level: ["beginner"],
    });

    // No captions, no filters: back to the landing, without a search.
    query.onFilters({});
    expect(query.bucketCaptions.value).toEqual({
      fr: "French",
      beginner: "Beginner",
    });
    expect(query.showingBrowse.value).toBe(true);
    expect(search).toHaveBeenCalledTimes(2);
  });

  it("removes one value of a filter, then the whole filter", () => {
    const { query, search } = setup();
    query.onFilters({ level: ["beginner", "advanced"], language: ["fr"] });
    query.removeFilter("level", "beginner");
    expect(query.filters.value).toEqual({
      level: ["advanced"],
      language: ["fr"],
    });
    query.removeFilter("level", "advanced");
    expect(query.filters.value).toEqual({ language: ["fr"] });
    query.removeFilter("producers", "absent");
    expect(query.filters.value).toEqual({ language: ["fr"] });
    expect(search).toHaveBeenCalledTimes(4);
  });

  it("clears all filters back to the landing", () => {
    const { query, search } = setup();
    query.onBrowseSelect({
      facet: "producers",
      value: "isae",
      caption: "ISAE",
    });
    expect(query.bucketCaptions.value).toEqual({ isae: "ISAE" });
    query.clearAllFilters();
    expect(query.filters.value).toEqual({});
    expect(query.bucketCaptions.value).toEqual({});
    expect(query.showingBrowse.value).toBe(true);
    expect(search).toHaveBeenCalledTimes(1);
  });

  it("opens a producer or everything from the landing, and goes back", () => {
    const { query, search } = setup();
    query.onBrowseSelect({ facet: "producers", value: "isae", caption: "I" });
    expect(lastOptions(search)).toEqual({
      page_size: 9,
      fulltext: "",
      producers: ["isae"],
    });
    query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    expect(query.filters.value).toEqual({});
    expect(query.showingBrowse.value).toBe(false);

    query.typed.value = "wing";
    query.backToBrowse();
    expect(query.typed.value).toBe("");
    expect(query.showingBrowse.value).toBe(true);
  });

  it("gives the filter panel the facets of queries sent without a facet filter", async () => {
    const landingFacets = {
      producers: { buckets: [] },
    } as unknown as Record<string, AggregationResult>;
    const narrowed = makeSearchResult([aircraft], {
      aggregations: { type: { buckets: [] } } as unknown as Record<
        string,
        AggregationResult
      >,
    });
    const withAggs = makeSearchResult([aircraft], { aggregations: levels });
    const { query, facetAggregations } = setup([withAggs, narrowed]);
    facetAggregations.value = landingFacets;
    // On the landing, and before any answer, the panel shows the landing's facets.
    expect(query.filterAggregations.value).toEqual(landingFacets);

    query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    await flush();
    expect(query.filterAggregations.value).toEqual(levels);
    // The landing's own facets are never written by a query.
    expect(facetAggregations.value).toEqual(landingFacets);

    // A filtered query keeps the facets of the unfiltered one.
    query.onFilters({ level: ["beginner"] });
    await flush();
    expect(query.filterAggregations.value).toEqual(levels);

    // An answer without facets keeps what the panel shows.
    const noAggs = setup([
      makeSearchResult([aircraft]),
      { items: [aircraft], results_count: 1 } as SearchResult,
    ]);
    noAggs.query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    await flush();
    await noAggs.query.doSearch();
    expect(noAggs.query.filterAggregations.value).toEqual({});
  });

  it("decides 'no facet filter' from the request sent, not from the filters at the answer", async () => {
    const ctx = setup();
    ctx.query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    await flush();
    const sentUnfiltered = deferred<SearchResult>();
    ctx.search.mockReturnValueOnce(sentUnfiltered.promise);
    const pending = ctx.query.doSearch();
    // The filters change in between, without a new query.
    ctx.query.filters.value = { level: ["beginner"] };
    sentUnfiltered.resolve(
      makeSearchResult([aircraft], { aggregations: levels })
    );
    await pending;
    expect(ctx.query.filterAggregations.value).toEqual(levels);

    const sentFiltered = deferred<SearchResult>();
    ctx.search.mockReturnValueOnce(sentFiltered.promise);
    const second = ctx.query.doSearch();
    ctx.query.filters.value = {};
    ctx.query.typed.value = "wing";
    sentFiltered.resolve(makeSearchResult([aircraft], { aggregations: {} }));
    await second;
    expect(ctx.query.filterAggregations.value).toEqual(levels);
  });

  it("drops an answer that arrives after the teacher went back to the landing", async () => {
    const { query, search, facetAggregations } = setup();
    facetAggregations.value = levels;
    query.typed.value = "wing";
    const late = deferred<SearchResult>();
    search.mockReturnValueOnce(late.promise);
    const pending = query.doSearch();
    query.backToBrowse();
    late.resolve(
      makeSearchResult([aircraft], {
        results_count: 5,
        aggregations: { type: { buckets: [] } } as unknown as Record<
          string,
          AggregationResult
        >,
      })
    );
    expect(await pending).toBe(false);
    expect(query.hasMore.value).toBe(false);
    expect(query.filterAggregations.value).toEqual(levels);

    // A producer opened next shows the landing's facets in the panel.
    search.mockResolvedValueOnce(makeSearchResult([orbital]));
    query.onBrowseSelect({ facet: "producers", value: "isae", caption: "I" });
    await flush();
    expect(query.filterAggregations.value).toEqual(levels);
    expect(search).toHaveBeenCalledTimes(2);
  });

  it("drops an answer that arrives after the last filter returned to the landing", async () => {
    const { query, search } = setup();
    const late = deferred<SearchResult>();
    search.mockReturnValueOnce(late.promise);
    query.onBrowseSelect({ facet: "producers", value: "isae", caption: "I" });
    query.removeFilter("producers", "isae");
    expect(query.showingBrowse.value).toBe(true);
    late.resolve(
      makeSearchResult([aircraft], { results_count: 5, aggregations: levels })
    );
    await flush();
    expect(query.hasMore.value).toBe(false);
    expect(query.filterAggregations.value).toEqual({});
  });

  it("works out whether more pages exist", async () => {
    const { query } = setup([
      { results_count: 3 } as SearchResult,
      makeSearchResult([aircraft], { results_count: 1 }),
    ]);
    await query.doSearch();
    expect(query.hasMore.value).toBe(true);
    await query.doSearch();
    expect(query.hasMore.value).toBe(false);

    // NaaS paging wins over its count of results, which can exceed what it delivers.
    const paged = setup([
      makeSearchResult([aircraft], { results_count: 87, page: 14, pages: 15 }),
      makeSearchResult([aircraft], { results_count: 1, page: 0, pages: 2 }),
    ]);
    await paged.query.doSearch();
    expect(paged.query.hasMore.value).toBe(false);
    await paged.query.doSearch();
    expect(paged.query.hasMore.value).toBe(true);

    // A failed new query leaves nothing of the previous one to page through.
    const failed = setup([new Error("down")]);
    failed.query.hasMore.value = true;
    await failed.query.doSearch();
    expect(failed.query.hasMore.value).toBe(false);
  });

  it("shows the current query again from its first page (Replace)", async () => {
    const third = makeNugget({ nugget_id: "n3" });
    const { query, search, nuggets } = setup([
      makeSearchResult([aircraft], { page: 0, pages: 3 }),
      makeSearchResult([orbital], { page: 1, pages: 3 }),
      makeSearchResult([third], { page: 2, pages: 3 }),
      makeSearchResult([aircraft], { page: 0, pages: 3 }),
    ]);
    query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    await flush();
    await query.loadMore();
    await query.loadMore();
    expect(nuggets.value).toEqual([aircraft, orbital, third]);
    expect(query.searchOptions.value.page).toBe(2);

    query.refreshResults();
    await flush();
    expect(lastOptions(search)).toEqual({ page_size: 9, fulltext: "" });
    expect(search.mock.lastCall?.[1]).toBe(false);
    expect(nuggets.value).toEqual([aircraft]);
    expect(query.searchOptions.value.page).toBeUndefined();
    expect(query.hasMore.value).toBe(true);
  });

  describe("Retry", () => {
    it("loads a failed page again and appends it, without skipping one", async () => {
      const { query, search, nuggets, error } = setup([
        makeSearchResult([aircraft], { page: 0, pages: 3 }),
        new Error("down"),
        makeSearchResult([orbital], { page: 1, pages: 3 }),
      ]);
      query.onBrowseSelect({ facet: "all", value: "", caption: "" });
      await flush();
      await query.loadMore();
      expect(error.value?.message).toBe("down");
      // The page number moves on only when the page arrived.
      expect(query.searchOptions.value.page).toBeUndefined();
      expect(query.hasMore.value).toBe(true);
      expect(nuggets.value).toEqual([aircraft]);

      // Nothing loads by itself while the error shows.
      await query.loadMore();
      expect(search).toHaveBeenCalledTimes(2);

      query.retry();
      await flush();
      expect(lastOptions(search)).toEqual({
        page_size: 9,
        fulltext: "",
        page: 1,
      });
      expect(search.mock.lastCall?.[1]).toBe(true);
      expect(nuggets.value).toEqual([aircraft, orbital]);
      expect(query.searchOptions.value.page).toBe(1);
    });

    it("runs a failed new query again from its first page, never mixing two queries", async () => {
      const { query, search, nuggets } = setup([
        makeSearchResult([aircraft], { page: 0, pages: 3 }),
        makeSearchResult([orbital], { page: 1, pages: 3 }),
        new Error("down"),
        makeSearchResult([composite], { page: 0, pages: 2 }),
      ]);
      query.onBrowseSelect({ facet: "all", value: "", caption: "" });
      await flush();
      await query.loadMore();
      query.onFilters({ level: ["beginner"] });
      await flush();
      expect(nuggets.value).toEqual([]);
      expect(query.hasMore.value).toBe(false);
      await query.loadMore();
      expect(search).toHaveBeenCalledTimes(3);

      query.retry();
      await flush();
      expect(lastOptions(search)).toEqual({
        page_size: 9,
        fulltext: "",
        level: ["beginner"],
      });
      expect(search.mock.lastCall?.[1]).toBe(false);
      expect(nuggets.value).toEqual([composite]);
    });

    it("searches again on the landing, where no page can follow", async () => {
      const { query, search } = setup([
        makeSearchResult([aircraft], { page: 0, pages: 3 }),
        new Error("down"),
        makeSearchResult([aircraft]),
      ]);
      query.onBrowseSelect({ facet: "all", value: "", caption: "" });
      await flush();
      await query.loadMore();
      query.backToBrowse();
      query.retry();
      await flush();
      expect(search).toHaveBeenCalledTimes(3);
      expect(search.mock.lastCall?.[1]).toBe(false);
    });
  });

  describe("loadMore", () => {
    async function onResults(results: SearchResult[], near = false) {
      const ctx = setup(results, near);
      ctx.query.onBrowseSelect({ facet: "all", value: "", caption: "" });
      await flush();
      return ctx;
    }

    it("appends the next page and stops at the last one", async () => {
      const ctx = await onResults([
        makeSearchResult([aircraft], { results_count: 2 }),
        makeSearchResult([orbital], { results_count: 2 }),
      ]);
      expect(ctx.query.hasMore.value).toBe(true);
      await ctx.query.loadMore();
      expect(lastOptions(ctx.search)).toEqual({
        page_size: 9,
        fulltext: "",
        page: 1,
      });
      expect(ctx.search.mock.lastCall?.[1]).toBe(true);
      expect(ctx.nuggets.value).toEqual([aircraft, orbital]);
      expect(ctx.query.hasMore.value).toBe(false);
      // Not near: no chained page. Nothing more: no call at all.
      await ctx.query.loadMore();
      expect(ctx.search).toHaveBeenCalledTimes(2);
    });

    it("keeps loading while the end of the list stays in view", async () => {
      const ctx = await onResults(
        [
          makeSearchResult([aircraft], { results_count: 3 }),
          makeSearchResult([orbital], { results_count: 3 }),
          makeSearchResult([makeNugget({ nugget_id: "n3" })], {
            results_count: 3,
          }),
        ],
        true
      );
      await ctx.query.loadMore();
      await flush();
      expect(ctx.search).toHaveBeenCalledTimes(3);
      expect(ctx.nuggets.value).toHaveLength(3);
      expect(ctx.sentinelIsNear).toHaveBeenCalled();
    });

    it("ends the list when a page without NaaS paging brought nothing new", async () => {
      const ctx = await onResults(
        [
          makeSearchResult([aircraft], { results_count: 5 }),
          makeSearchResult([], { results_count: 5 }),
        ],
        true
      );
      await ctx.query.loadMore();
      await flush();
      expect(ctx.search).toHaveBeenCalledTimes(2);
      expect(ctx.sentinelIsNear).not.toHaveBeenCalled();
      // It cannot loop: the next sentinel event sends nothing.
      expect(ctx.query.hasMore.value).toBe(false);
      await ctx.query.loadMore();
      expect(ctx.search).toHaveBeenCalledTimes(2);
    });

    it("goes past a page the licence filter emptied, up to the last page NaaS counted", async () => {
      const third = makeNugget({ nugget_id: "n3" });
      const ctx = await onResults(
        [
          makeSearchResult([aircraft], { results_count: 9, page: 0, pages: 4 }),
          makeSearchResult([], { results_count: 9, page: 1, pages: 4 }),
          makeSearchResult([orbital], { results_count: 9, page: 2, pages: 4 }),
          makeSearchResult([third], { results_count: 9, page: 3, pages: 4 }),
        ],
        true
      );
      await ctx.query.loadMore();
      await flush();
      await flush();
      expect(ctx.search.mock.calls.map((call) => call[0].page)).toEqual([
        undefined,
        1,
        2,
        3,
      ]);
      expect(ctx.nuggets.value).toEqual([aircraft, orbital, third]);
      expect(ctx.query.hasMore.value).toBe(false);
      await ctx.query.loadMore();
      expect(ctx.search).toHaveBeenCalledTimes(4);
    });

    it("goes on after the last page Moodle read to complete a page under a licence filter", async () => {
      const ctx = await onResults([
        // Asked for the first page; Moodle read up to page 3 to fill it.
        makeSearchResult([aircraft], { results_count: 9, page: 3, pages: 6 }),
        makeSearchResult([orbital], { results_count: 9, page: 5, pages: 6 }),
      ]);
      expect(ctx.query.searchOptions.value.page).toBe(3);
      expect(ctx.query.hasMore.value).toBe(true);
      await ctx.query.loadMore();
      expect(ctx.search.mock.calls.map((call) => call[0].page)).toEqual([
        undefined,
        4,
      ]);
      expect(ctx.nuggets.value).toEqual([aircraft, orbital]);
      expect(ctx.query.hasMore.value).toBe(false);
    });

    it("stops at the last page although NaaS announced more results than it delivers", async () => {
      const ctx = await onResults(
        [
          makeSearchResult([aircraft], {
            results_count: 87,
            page: 0,
            pages: 2,
          }),
          makeSearchResult([], { results_count: 87, page: 1, pages: 2 }),
        ],
        true
      );
      await ctx.query.loadMore();
      await flush();
      expect(ctx.search).toHaveBeenCalledTimes(2);
      expect(ctx.query.hasMore.value).toBe(false);
    });

    it("drops a page that arrives after the teacher went back to the landing", async () => {
      const ctx = await onResults([
        makeSearchResult([aircraft], { page: 0, pages: 3 }),
      ]);
      const late = deferred<SearchResult>();
      ctx.search.mockReturnValueOnce(late.promise);
      const pending = ctx.query.loadMore();
      ctx.query.backToBrowse();
      late.resolve(makeSearchResult([orbital], { page: 1, pages: 3 }));
      await pending;
      expect(ctx.query.hasMore.value).toBe(false);
      expect(ctx.query.searchOptions.value.page).toBeUndefined();
    });

    it("waits while a load runs, and never runs on the landing", async () => {
      const ctx = await onResults([
        makeSearchResult([aircraft], { results_count: 9 }),
      ]);
      ctx.loading.value = true;
      await ctx.query.loadMore();
      ctx.loading.value = false;
      ctx.loadingMore.value = true;
      await ctx.query.loadMore();
      ctx.loadingMore.value = false;
      expect(ctx.search).toHaveBeenCalledTimes(1);

      // Two calls in a row: the second one waits for the first.
      const first = ctx.query.loadMore();
      await ctx.query.loadMore();
      await first;
      expect(ctx.search).toHaveBeenCalledTimes(2);

      ctx.query.backToBrowse();
      await ctx.query.loadMore();
      expect(ctx.search).toHaveBeenCalledTimes(2);
    });

    it("releases the guard when the search throws", async () => {
      const ctx = await onResults([
        makeSearchResult([aircraft], { results_count: 9 }),
      ]);
      ctx.search.mockRejectedValueOnce(new Error("down"));
      await expect(ctx.query.loadMore()).rejects.toThrow("down");
      await ctx.query.loadMore();
      expect(ctx.search).toHaveBeenCalledTimes(3);
    });
  });
});

describe("All Nuggets after the catalogue landing", () => {
  const landingAnswer = makeSearchResult([aircraft], {
    results_count: 30,
    aggregations: levels,
  });

  function withLanding(answer: SearchResult | null = landingAnswer) {
    let unused = answer;
    const showLandingResult = vi.fn(() => {
      const taken = unused;
      unused = null;
      if (taken) {
        ctx.nuggets.value = taken.items;
      }
      return taken;
    });
    const ctx = setup([makeSearchResult([orbital])], false, {
      showLandingResult,
    });
    return { ...ctx, showLandingResult };
  }

  it("shows the landing's answer without searching again", () => {
    const { query, search, nuggets, facetAggregations } = withLanding();
    query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    expect(search).not.toHaveBeenCalled();
    expect(nuggets.value).toEqual([aircraft]);
    expect(query.filterAggregations.value).toEqual(levels);
    expect(facetAggregations.value).toEqual({});
    expect(query.hasMore.value).toBe(true);
    expect(query.showingBrowse.value).toBe(false);
  });

  it("goes on after the last page the landing's answer covers", async () => {
    const { query, search } = withLanding(
      makeSearchResult([aircraft], { results_count: 9, page: 2, pages: 4 })
    );
    query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    await query.loadMore();
    expect(search).toHaveBeenCalledTimes(1);
    expect(lastOptions(search)?.page).toBe(3);
  });

  it("searches live the next time, and when the landing has no answer", async () => {
    const { query, search, nuggets } = withLanding();
    query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    query.backToBrowse();
    query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    await flush();
    expect(search).toHaveBeenCalledTimes(1);
    expect(nuggets.value).toEqual([orbital]);

    const failed = withLanding(null);
    failed.query.onBrowseSelect({ facet: "all", value: "", caption: "" });
    expect(failed.search).toHaveBeenCalledTimes(1);
  });

  it("never uses it for a producer", () => {
    const { query, search, showLandingResult } = withLanding();
    query.onBrowseSelect({ facet: "producers", value: "isae", caption: "I" });
    expect(search).toHaveBeenCalledTimes(1);
    expect(showLandingResult).not.toHaveBeenCalled();
  });
});
