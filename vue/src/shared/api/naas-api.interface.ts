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
 * Service interface for NaaS API calls — implemented by the Moodle adapter.
 *
 * @copyright  2024 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type {
  Nugget,
  SearchOptions,
  SearchResult,
  XapiParams,
} from "./types/nugget.types";

export interface INaasApiService {
  /** The default version of a Nugget, with the names it shows (live). */
  getNugget(nuggetId: string, courseId: number): Promise<Nugget>;
  /** Same as getNugget for the activity's Nugget; records the view event. */
  viewNugget(cmId: number): Promise<Nugget>;
  /** One page of cards, the facets and the names they show (live). */
  searchNuggets(
    searchOptions: SearchOptions,
    courseId: number
  ): Promise<SearchResult>;
  getNuggetPreview(versionId: string, courseId: number): Promise<string>;
  postXapiStatement(params: XapiParams): Promise<void>;
}
