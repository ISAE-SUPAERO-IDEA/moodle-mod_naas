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
 * Tests for useCatalogueLanding: one live search feeds the landing.
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { afterEach, describe, expect, it, vi } from "vitest";
import { useCatalogueLanding } from "./useCatalogueLanding";
import { resetCatalogueLabels, structureName } from "@/entities/catalogue";
import { makeNugget, makeSearchResult } from "@/test/widgetFixtures";
import type {
  AggregationResult,
  INaasApiService,
  SearchResult,
} from "@/shared/api";

const producers = {
  producers: { buckets: [{ key: "s1", docCount: 4 }] },
} as unknown as Record<string, AggregationResult>;

const landing = makeSearchResult([makeNugget()], {
  results_count: 42,
  aggregations: producers,
  entities: {
    structures: { s1: { name: "Institute", acronym: "INST" } },
  },
});

function setup(searchNuggets: ReturnType<typeof vi.fn>) {
  return useCatalogueLanding({
    service: {
      searchNuggets: searchNuggets as INaasApiService["searchNuggets"],
    },
    courseId: 7,
    searchOptions: { page_size: 9, fulltext: "" },
  });
}

afterEach(() => resetCatalogueLabels());

describe("useCatalogueLanding", () => {
  it("loads until the first page of All Nuggets answers", async () => {
    const searchNuggets = vi.fn().mockResolvedValue(landing);
    const state = setup(searchNuggets);
    expect(state.catalogueLoading.value).toBe(true);

    const loading = state.loadCatalogue();
    expect(state.catalogueLoading.value).toBe(true);
    await loading;

    expect(searchNuggets).toHaveBeenCalledTimes(1);
    expect(searchNuggets).toHaveBeenCalledWith(
      { page_size: 9, fulltext: "" },
      7
    );
    expect(state.catalogueLoading.value).toBe(false);
    expect(state.catalogueError.value).toBeNull();
    expect(state.facetAggregations.value).toEqual(producers);
    expect(state.catalogueResultsCount.value).toBe(42);
    expect(structureName("s1").acronym).toBe("INST");
  });

  it("hands its answer once to All Nuggets", async () => {
    const state = setup(vi.fn().mockResolvedValue(landing));
    expect(state.takeLandingResult()).toBeNull();
    await state.loadCatalogue();
    expect(state.takeLandingResult()).toBe(landing);
    expect(state.takeLandingResult()).toBeNull();
  });

  it("shows an empty landing for an empty answer", async () => {
    const state = setup(vi.fn().mockResolvedValue(null));
    await state.loadCatalogue();
    expect(state.facetAggregations.value).toEqual({});
    expect(state.catalogueResultsCount.value).toBe(0);
    expect(state.catalogueError.value).toBeNull();
  });

  it("reports NaaS down, and recovers on retry", async () => {
    const searchNuggets = vi
      .fn()
      .mockRejectedValueOnce(new Error("NaaS down"))
      .mockResolvedValueOnce(landing);
    const state = setup(searchNuggets);
    await state.loadCatalogue();
    expect(state.catalogueError.value?.message).toBe("NaaS down");
    expect(state.catalogueLoading.value).toBe(false);
    expect(state.takeLandingResult()).toBeNull();

    const retry = state.loadCatalogue();
    expect(state.catalogueError.value).toBeNull();
    expect(state.catalogueLoading.value).toBe(true);
    await retry;
    expect(state.catalogueResultsCount.value).toBe(42);
  });

  it("explains a Moodle rejection that is not an Error", async () => {
    const state = setup(
      vi.fn().mockRejectedValue({ message: "Invalid token", errorcode: "x" })
    );
    await state.loadCatalogue();
    expect(state.catalogueError.value).toBeInstanceOf(Error);
    expect(state.catalogueError.value?.message).toBe("Invalid token");
  });

  it("keeps only the answer of the latest load", async () => {
    const answers: Array<{
      resolve: (value: SearchResult) => void;
      reject: (error: Error) => void;
    }> = [];
    const searchNuggets = vi.fn(
      () =>
        new Promise<SearchResult>((resolve, reject) =>
          answers.push({ resolve, reject })
        )
    );
    const state = setup(searchNuggets);
    const first = state.loadCatalogue();
    const second = state.loadCatalogue();
    const third = state.loadCatalogue();
    answers[2].resolve(landing);
    await third;
    answers[0].resolve(makeSearchResult([], { results_count: 1 }));
    answers[1].reject(new Error("late"));
    await first;
    await second;
    expect(state.catalogueResultsCount.value).toBe(42);
    expect(state.catalogueError.value).toBeNull();
    expect(state.catalogueLoading.value).toBe(false);
  });
});
