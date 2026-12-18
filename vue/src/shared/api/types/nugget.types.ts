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
 * TypeScript interfaces for NaaS nugget entities and search payloads.
 *
 * @copyright  2024 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type { Person } from "./person.types";
import type { Domain } from "./domain.types";

export interface NuggetLanguage {
  language: string;
}

export interface Nugget {
  nugget_id: string;
  name: string;
  resume: string;
  authors: string[];
  authors_data?: Person[];
  domains: string[];
  domains_data?: Domain[];
  language: string;
  multilanguages: NuggetLanguage[];
  version_id: string;
  duration?: number;
  license?: string | number;
  /** One licence per institute; rights such as by, nc, nd, co, uu, ru. */
  access_licences?: AccessLicence[];
  /** Ids of the producing institutes. */
  managing_structures?: string[];
  /** Partner shown with the Nugget, when NaaS names one. */
  partner?: { name?: string | null; url?: string | null };
  is_public?: boolean | string | number;
  producers?: string[];
  level?: string;
  tags?: string[];
  references?: string[];
  learning_outcomes?: string[];
  prerequisites?: string[];
  publication_date?: string;
  modification_date?: string;
  nugget_thumbnail_url: string;
  displayinfo?: string;
  /** Producers, authors and domains of this Nugget (get_nugget, view_nugget). */
  entities?: CatalogueEntities;
}

/** An entry of a Nugget's access_licences. */
export interface AccessLicence {
  structure_id?: string;
  is_open_access?: boolean;
  rights?: string[];
}

export interface AggregationBucket {
  key: string;
  docCount: number;
  selected?: boolean;
  caption?: string;
  help?: string;
  title?: string;
  query_value?: string;
  children?: Record<string, AggregationBucket>;
}

export interface AggregationResult {
  buckets: AggregationBucket[];
}

/** Name of a structure (a producer). */
export interface StructureLabel {
  name?: string | null;
  acronym?: string | null;
}

/** Name of a person (an author); the biography only comes for the authors of a card. */
export interface PersonLabel {
  firstname?: string | null;
  lastname?: string | null;
  bio?: string | null;
}

/** A domain of the vocabulary (an object, so that NaaS can add fields). */
export interface DomainLabel {
  label?: string | null;
}

/**
 * Entities NaaS sends with a search or a Nugget (`entities`), keyed by
 * the ids the cards and the producers, authors and related_domains buckets carry.
 */
export interface CatalogueEntities {
  /** Structure id → name and acronym. */
  structures?: Record<string, StructureLabel>;
  /** Encrypted email key → first and last name. */
  persons?: Record<string, PersonLabel>;
  /** Domain code → label. */
  domains?: Record<string, DomainLabel>;
}

export interface SearchResult {
  items: Nugget[];
  results_count: number;
  aggregations: Record<string, AggregationResult>;
  page?: number;
  pages?: number;
  entities?: CatalogueEntities;
}

export interface SearchOptions {
  page?: number;
  page_size: number;
  fulltext?: string;
  related_domains?: string[];
  level?: string[];
  language?: string[];
  tags?: string[];
  producers?: string[];
  authors?: string[];
  references?: string[];
  type?: string[];
  [key: string]: unknown;
}

export interface XapiParams {
  id: number;
  verb: "experienced" | "completed" | "rated";
  version_id: string;
  body?: string;
}
