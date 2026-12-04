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
 * Tests for the Moodle web service client (requirejs wait, live calls).
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  moodleNaasApiService,
  waitForRequirejs,
} from "./moodle-naas-api.service";

type Win = { require?: unknown };

describe("waitForRequirejs", () => {
  beforeEach(() => {
    vi.useFakeTimers();
    delete (window as unknown as Win).require;
  });

  afterEach(() => {
    vi.useRealTimers();
    delete (window as unknown as Win).require;
  });

  it("resolves at once when RequireJS is already there", async () => {
    const loader = vi.fn();
    (window as unknown as Win).require = loader;
    await expect(waitForRequirejs()).resolves.toBe(loader);
  });

  it("resolves when RequireJS appears later", async () => {
    const promise = waitForRequirejs(50, 100);
    const loader = vi.fn();
    vi.advanceTimersByTime(300);
    (window as unknown as Win).require = loader;
    vi.advanceTimersByTime(100);
    await expect(promise).resolves.toBe(loader);
  });

  it("rejects after the last attempt instead of waiting forever", async () => {
    const promise = waitForRequirejs(3, 100);
    const check = expect(promise).rejects.toThrow(/RequireJS/);
    vi.advanceTimersByTime(300);
    await check;
  });
});

describe("web service calls", () => {
  type Deferred = {
    resolve: (v: unknown) => void;
    reject: (e: unknown) => void;
  };
  let deferreds: Deferred[];
  let ajaxCall: ReturnType<typeof vi.fn>;

  beforeEach(() => {
    deferreds = [];
    ajaxCall = vi.fn(() => [
      new Promise((resolve, reject) => deferreds.push({ resolve, reject })),
    ]);
    (window as unknown as Win).require = (
      _deps: string[],
      callback: (ajax: unknown) => void
    ) => callback({ call: ajaxCall });
  });

  afterEach(() => {
    delete (window as unknown as Win).require;
  });

  async function settle(): Promise<void> {
    for (let i = 0; i < 5; i++) await Promise.resolve();
  }

  it("asks Moodle every time: nothing is kept between calls", async () => {
    const first = moodleNaasApiService.viewNugget(42);
    await settle();
    deferreds[0].resolve({ payload: { nugget_id: "n1" } });
    await expect(first).resolves.toEqual({ nugget_id: "n1" });

    const second = moodleNaasApiService.viewNugget(42);
    await settle();
    expect(ajaxCall).toHaveBeenCalledTimes(2);
    deferreds[1].resolve({ payload: { nugget_id: "n1", name: "Newer" } });
    await expect(second).resolves.toEqual({ nugget_id: "n1", name: "Newer" });
  });

  it("passes a Moodle failure to the caller", async () => {
    const call = moodleNaasApiService.searchNuggets({ page_size: 9 }, 7);
    await settle();
    deferreds[0].reject(new Error("offline"));
    await expect(call).rejects.toThrow("offline");
  });

  it.each([
    [
      "getNugget",
      () => moodleNaasApiService.getNugget("n1", 7),
      "mod_naas_get_nugget",
      { nuggetId: "n1", courseId: 7 },
    ],
    [
      "viewNugget",
      () => moodleNaasApiService.viewNugget(42),
      "mod_naas_view_nugget",
      { cmId: 42 },
    ],
    [
      "searchNuggets",
      () => moodleNaasApiService.searchNuggets({ page_size: 9 }, 7),
      "mod_naas_search_nuggets",
      { searchOptions: { page_size: 9 }, courseId: 7 },
    ],
    [
      "getNuggetPreview",
      () => moodleNaasApiService.getNuggetPreview("v1", 7),
      "mod_naas_get_nugget_preview",
      { versionId: "v1", courseId: 7 },
    ],
    [
      "postXapiStatement",
      () =>
        moodleNaasApiService.postXapiStatement({
          id: 42,
          verb: "completed",
          version_id: "v1",
        }),
      "mod_naas_post_xapi_statement",
      { id: 42, verb: "completed", version_id: "v1" },
    ],
  ])(
    "%s calls %s with its arguments and unwraps the answer",
    async (_name, call, methodname, args) => {
      const result = call();
      await settle();
      expect(ajaxCall).toHaveBeenCalledWith([{ methodname, args }]);
      deferreds[0].resolve('{"payload":{"ok":true}}');
      await expect(result).resolves.toEqual({ ok: true });
    }
  );
});
