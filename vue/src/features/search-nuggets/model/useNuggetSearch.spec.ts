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
 * Tests for useNuggetSearch (live search, paging, names, saved selection).
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { afterEach, describe, it, expect, vi } from "vitest";
import { useNuggetSearch } from "./useNuggetSearch";
import { withProviders } from "@/test/withProviders";
import {
  personDisplayName,
  resetCatalogueLabels,
  structureName,
} from "@/entities/catalogue";
import type { CatalogueEntities, Nugget, SearchResult } from "@/shared/api";

const card = (id: string, over: Partial<Nugget> = {}): Nugget =>
  ({
    nugget_id: id,
    name: id,
    resume: "",
    authors: ["p1"],
    domains: ["d1"],
    managing_structures: ["s1"],
    ...over,
  }) as Nugget;

const labels: CatalogueEntities = {
  structures: { s1: { name: "Institute", acronym: "INST" } },
  persons: { p1: { firstname: "Ada", lastname: "Lovelace", bio: "Math" } },
  domains: { d1: { label: "Aeronautics" } },
};

const answer = (
  ids: string[],
  over: Partial<SearchResult> = {}
): SearchResult => ({
  items: ids.map((id) => card(id)),
  results_count: ids.length,
  aggregations: {},
  entities: labels,
  ...over,
});

type Deferred = {
  resolve: (value: unknown) => void;
  reject: (error: unknown) => void;
};

/** A searchNuggets stub whose answers the test sends one by one. */
function deferredSearch() {
  const calls: Deferred[] = [];
  const searchNuggets = vi.fn(
    () => new Promise((resolve, reject) => calls.push({ resolve, reject }))
  );
  return { calls, searchNuggets };
}

afterEach(() => resetCatalogueLabels());

describe("useNuggetSearch", () => {
  it("asks NaaS once per search and names the cards from the answer", async () => {
    const searchNuggets = vi.fn().mockResolvedValue(answer(["n1"]));
    const { search, nuggets, searchResult, loading } = withProviders(
      { searchNuggets },
      () => useNuggetSearch()
    );

    const pending = search({ page_size: 9, fulltext: "wing" });
    expect(loading.value).toBe(true);
    const result = await pending;

    expect(searchNuggets).toHaveBeenCalledTimes(1);
    expect(searchNuggets).toHaveBeenCalledWith(
      { page_size: 9, fulltext: "wing" },
      7
    );
    expect(loading.value).toBe(false);
    expect(result).toBe(searchResult.value);
    expect(nuggets.value[0].authors_data).toEqual([
      { email: "p1", firstname: "Ada", lastname: "Lovelace", bio: "Math" },
    ]);
    expect(nuggets.value[0].domains_data).toEqual([
      { id: "d1", label: "Aeronautics" },
    ]);
    // The names are kept for the landing, the facets and the About sheet.
    expect(structureName("s1").acronym).toBe("INST");
    expect(personDisplayName("p1")).toBe("Ada Lovelace");
  });

  it("asks again for a query it has already answered", async () => {
    const searchNuggets = vi
      .fn()
      .mockResolvedValueOnce(answer(["n1"]))
      .mockResolvedValueOnce(answer(["n2"]));
    const { search, nuggets } = withProviders({ searchNuggets }, () =>
      useNuggetSearch()
    );
    await search({ page_size: 9 });
    await search({ page_size: 9 });
    expect(searchNuggets).toHaveBeenCalledTimes(2);
    expect(nuggets.value.map((n) => n.nugget_id)).toEqual(["n2"]);
  });

  it("appends the next page under the cards already shown", async () => {
    const searchNuggets = vi
      .fn()
      .mockResolvedValueOnce(answer(["n1", "n2"], { results_count: 3 }))
      .mockResolvedValueOnce(answer(["n3"], { results_count: 3, page: 1 }));
    const { search, nuggets, searchResult, loadingMore } = withProviders(
      { searchNuggets },
      () => useNuggetSearch()
    );
    await search({ page_size: 2 });
    const more = search({ page_size: 2, page: 1 }, true);
    expect(loadingMore.value).toBe(true);
    await more;
    expect(loadingMore.value).toBe(false);
    expect(nuggets.value.map((n) => n.nugget_id)).toEqual(["n1", "n2", "n3"]);
    expect(searchResult.value?.items).toBe(nuggets.value);
    expect(searchResult.value?.page).toBe(1);
  });

  it("paints an empty grid when Moodle returns a result without items", async () => {
    const searchNuggets = vi
      .fn()
      .mockResolvedValue({ results_count: 0, aggregations: {} });
    const { search, nuggets, error } = withProviders({ searchNuggets }, () =>
      useNuggetSearch()
    );
    const result = await search({ page_size: 9 });
    expect(result?.items).toEqual([]);
    expect(nuggets.value).toEqual([]);
    expect(error.value).toBeNull();
  });

  it("reports a failed search and clears the error on the next one", async () => {
    const searchNuggets = vi
      .fn()
      .mockRejectedValueOnce(new Error("NaaS down"))
      .mockResolvedValueOnce(answer(["n1"]));
    const { search, error, loading } = withProviders({ searchNuggets }, () =>
      useNuggetSearch({ initialLoading: true })
    );
    expect(loading.value).toBe(true);
    expect(await search({ page_size: 9 })).toBeNull();
    expect(error.value?.message).toBe("NaaS down");
    expect(loading.value).toBe(false);

    await search({ page_size: 9 });
    expect(error.value).toBeNull();
  });

  it("drops the answer and the error of a superseded search", async () => {
    const { calls, searchNuggets } = deferredSearch();
    const { search, nuggets, error, loading } = withProviders(
      { searchNuggets },
      () => useNuggetSearch()
    );

    const stale = search({ page_size: 9, fulltext: "old" });
    const failing = search({ page_size: 9, fulltext: "older" });
    const current = search({ page_size: 9, fulltext: "new" });
    await vi.waitFor(() => expect(calls).toHaveLength(3));
    calls[2].resolve(answer(["new"]));
    await current;
    expect(loading.value).toBe(false);

    calls[0].resolve(answer(["old"]));
    calls[1].reject(new Error("late failure"));
    expect(await stale).toBeNull();
    expect(await failing).toBeNull();
    expect(nuggets.value.map((n) => n.nugget_id)).toEqual(["new"]);
    expect(error.value).toBeNull();
  });

  it("keeps the loading state of a newer search when an older one ends", async () => {
    const { calls, searchNuggets } = deferredSearch();
    const { search, loading } = withProviders({ searchNuggets }, () =>
      useNuggetSearch()
    );
    const older = search({ page_size: 9, fulltext: "a" });
    void search({ page_size: 9, fulltext: "b" });
    await vi.waitFor(() => expect(calls).toHaveLength(2));
    calls[0].resolve(answer(["a"]));
    await older;
    expect(loading.value).toBe(true);
  });

  it("drops a page that arrives after a new query started", async () => {
    const { calls, searchNuggets } = deferredSearch();
    const { search, nuggets } = withProviders({ searchNuggets }, () =>
      useNuggetSearch()
    );
    const first = search({ page_size: 1 });
    await vi.waitFor(() => expect(calls).toHaveLength(1));
    calls[0].resolve(answer(["n1"], { results_count: 2 }));
    await first;

    const more = search({ page_size: 1, page: 1 }, true);
    const fresh = search({ page_size: 1, fulltext: "x" });
    await vi.waitFor(() => expect(calls).toHaveLength(3));
    calls[2].resolve(answer(["x1"]));
    await fresh;
    calls[1].resolve(answer(["n2"]));
    expect(await more).toBeNull();
    expect(nuggets.value.map((n) => n.nugget_id)).toEqual(["x1"]);
  });
});

describe("show", () => {
  it("shows an answer the widget holds, without asking NaaS", async () => {
    const searchNuggets = vi.fn();
    const { show, nuggets, searchResult, loading, error } = withProviders(
      { searchNuggets },
      () => useNuggetSearch({ initialLoading: true })
    );
    error.value = new Error("old");
    const shown = show(answer(["n1"], { results_count: 12 }));
    expect(searchNuggets).not.toHaveBeenCalled();
    expect(shown).toBe(searchResult.value);
    expect(shown.results_count).toBe(12);
    expect(nuggets.value[0].domains_data).toEqual([
      { id: "d1", label: "Aeronautics" },
    ]);
    expect(loading.value).toBe(false);
    expect(error.value).toBeNull();
  });

  it("is not replaced by the late answer of an older search", async () => {
    const { calls, searchNuggets } = deferredSearch();
    const { search, show, nuggets } = withProviders({ searchNuggets }, () =>
      useNuggetSearch()
    );
    const older = search({ page_size: 9, producers: ["s1"] });
    show(answer(["landing"]));
    await vi.waitFor(() => expect(calls).toHaveLength(1));
    calls[0].resolve(answer(["producer"]));
    expect(await older).toBeNull();
    expect(nuggets.value.map((n) => n.nugget_id)).toEqual(["landing"]);
  });
});

describe("getNuggetById", () => {
  it("asks NaaS for the Nugget and names its authors and domains", async () => {
    const getNugget = vi
      .fn()
      .mockResolvedValue({ ...card("n1"), entities: labels } as Nugget);
    const { getNuggetById } = withProviders({ getNugget }, () =>
      useNuggetSearch()
    );
    const found = await getNuggetById("n1");
    expect(getNugget).toHaveBeenCalledWith("n1", 7);
    expect(found?.authors_data?.[0].firstname).toBe("Ada");
    expect(found?.domains_data).toEqual([{ id: "d1", label: "Aeronautics" }]);
    expect(structureName("s1").name).toBe("Institute");
  });

  it("reports the error when Moodle cannot answer", async () => {
    const getNugget = vi.fn().mockRejectedValue(new Error("not found"));
    const { getNuggetById, error } = withProviders({ getNugget }, () =>
      useNuggetSearch()
    );
    expect(await getNuggetById("gone")).toBeNull();
    expect(error.value?.message).toBe("not found");
  });
});
