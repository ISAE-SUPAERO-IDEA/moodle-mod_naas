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
 * Moodle webservice adapter — wraps core/ajax AMD calls behind INaasApiService.
 * This is the only file that knows about Moodle's RequireJS loader.
 *
 * @copyright  2024 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type { INaasApiService } from "./naas-api.interface";
import type { Nugget, SearchResult, XapiParams } from "./types/nugget.types";
import { unwrapNaasPayload } from "./unwrapNaasPayload";

// Moodle's RequireJS loader — (deps, callback) — differs from Node's require(id).
type MoodleRequire = (
  deps: string[],
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  callback: (...args: any[]) => void
) => void;

/**
 * Wait for Moodle's RequireJS loader, which the page may define after the bundle runs.
 *
 * Gives up after maxAttempts polls (5 s by default) so a page without RequireJS
 * shows an error instead of loading forever.
 */
export function waitForRequirejs(
  maxAttempts = 50,
  intervalMs = 100
): Promise<MoodleRequire> {
  return new Promise((resolve, reject) => {
    const get = () =>
      (window as unknown as { require?: MoodleRequire }).require;
    const found = get();
    if (found) {
      resolve(found);
      return;
    }
    let attempts = 0;
    const interval = setInterval(() => {
      const loader = get();
      if (loader) {
        clearInterval(interval);
        resolve(loader);
        return;
      }
      attempts++;
      if (attempts >= maxAttempts) {
        clearInterval(interval);
        reject(new Error("mod_naas: Moodle RequireJS loader not available"));
      }
    }, intervalMs);
  });
}

/** Call a Moodle web service and unwrap the NaaS payload of its answer. */
async function callWebservice<T>(
  methodname: string,
  args: Record<string, unknown> = {}
): Promise<T> {
  const require = await waitForRequirejs();

  return new Promise<T>((resolve, reject) => {
    require(["core/ajax"], (ajax: {
      call: (calls: unknown[]) => Promise<unknown>[];
    }) => {
      ajax
        .call([{ methodname, args }])[0]
        .then((response) => resolve(unwrapNaasPayload<T>(response)))
        .catch(reject);
    });
  });
}

export const moodleNaasApiService: INaasApiService = {
  getNugget: (nuggetId, courseId) =>
    callWebservice<Nugget>("mod_naas_get_nugget", { nuggetId, courseId }),

  viewNugget: (cmId) =>
    callWebservice<Nugget>("mod_naas_view_nugget", { cmId }),

  searchNuggets: (searchOptions, courseId) =>
    callWebservice<SearchResult>("mod_naas_search_nuggets", {
      searchOptions: searchOptions as unknown as Record<string, unknown>,
      courseId,
    }),

  getNuggetPreview: (versionId, courseId) =>
    callWebservice<string>("mod_naas_get_nugget_preview", {
      versionId,
      courseId,
    }),

  postXapiStatement: (params: XapiParams) =>
    callWebservice<void>(
      "mod_naas_post_xapi_statement",
      params as unknown as Record<string, unknown>
    ),
};
