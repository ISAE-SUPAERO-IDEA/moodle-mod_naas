# EPIC — Live NaaS catalogue (no Moodle cache)

| | |
|---|---|
| **Scope** | naas_api (two new routes) + mod_naas (PHP web services, widget) |
| **Moodle branch** | `feat/live_catalogue`, from `chore/fsd_migration` at 7f8893b (in place: Moodle loads the plugin from `mod/naas`) |
| **NaaS branch** | `feat/naas-api/moodle-catalogue`, worktree `/Users/t.delalbre/naas-moodle-catalogue`, from `origin/dev` at f7e590043 |
| **Status** | In progress (started 2026-11-19) |

## 1. Decisions (2026-11-19)

1. NaaS delivers everything the plugin shows in **one call per screen**: new routes in naas_api, no Moodle cache of the catalogue.
2. The only data cache left in Moodle: **60 s** on a Nugget being opened (default version + LTI config), shared by every learner of the site.
3. The image cache (`media`) goes: `media.php` forwards NaaS's own `Cache-Control`.
4. NaaS down = catalogue unavailable. Accepted: NaaS delivers live content. A few seconds of Elasticsearch lag is fine.
5. Measure locally (local NaaS stack, local Moodle).
6. (2026-11-26) No dedicated route: the plugin asks the classic Nugget routes with `include=entities`, and **the plugin** keeps the card fields and the six facets of the catalogue (NaaS stays generic; a reviewer had asked to drop the card allowlist from NaaS). The `/api/catalogue` routes and the Nuxeo page provider `nugget_catalogue_search` are removed.

## 2. Why the cache existed, and what replaces it

| NaaS gap | Moodle workaround (removed) | Replacement |
|---|---|---|
| Search hits carry ids only (structure ids, encrypted author emails, domain codes) | `vocabulary_entries` 24 h, one web service call per name in the widget | `entities` block (`include=entities`) |
| `producers` aggregation capped at 10 buckets | producer table kept 30 days (`catalogue_producers`) | Nuxeo: `producers` aggregate size 100 (`search-contrib.xml`) |
| Batch id filters missing on the `*_query` providers in prod | full listings cached (`structure_lookup`, `person_lookup`) | naas_api resolves names through the `*_search` providers, which filter in prod today |
| Two searches per keystroke (list + facet panel) | 7-day search cache + revalidation | one search: the panel reads the list's aggregations |
| Learner view: 1 + N calls per opening (version + one per author/domain) | none | `GET /api/nuggets?nugget_id=…&is_default_version=true&include=entities` (version + names), 60 s cache |

Measured on the local stack (2026-11-19, 87 Nuggets, from the Moodle container): `/nuggets/search` 6 hits ≈ 40 ms / 47 KB; batch lookups 20–60 ms; `/default_version` 10–20 ms; `/lti` 20–40 ms.
Dedicated routes (worktree instance, until 2026-11-25): `/catalogue/search` landing with every name ≈ 150 ms / 30 KB (8 producers, 59 authors, 46 domains all named), with a text or producer filter ≈ 80–90 ms / 16–22 KB; `/catalogue/nuggets/{id}` ≈ 50 ms / 5 KB.
`include=entities` (2026-11-26, 30 calls each, NaaS → Moodle): landing 6 cards 57 ms / 57.5 KB median (dedicated route: 74 ms / 28.5 KB), text search 32 ms / 25.8 KB (42 ms / 9.5 KB), 24 cards 70 ms / 147 KB (75 ms / 62 KB). Not slower; NaaS → Moodle about twice as large (whole Nuggets, every facet); Moodle → browser unchanged (≈ 29 KB landing) since the plugin reduces the answer.

Not possible in NaaS: the licence filter for one institute (`access_licences/*1/structure_id` + `rights` correlated) returns nothing on Elasticsearch (licences are not nested in the index). `catalogue_filters` stays in Moodle as a filter (not a cache).

## 3. NaaS contract: `include=entities` on the Nugget lists

### `GET /api/nuggets/search?…&include=entities`

The usual search (page provider `nugget_search`, every facet, whole Nuggets) plus `entities`. The plugin sends `is_default_version=true` itself (NaaS sets no default). `include` may be repeated or comma separated; an unknown value is ignored, and `include` is taken out of the search parameters (no "Unknown query parameter" log). Without it, the answer is unchanged for the other clients (Author, microlearning, xstats, naas_cli).

```json
{"payload": {
  "items": [ { whole Nugget } ],
  "aggregations": { "producers": {...}, "authors": {...}, "tags": {...}, ... },
  "page": 0, "pages": 15, "results_count": 87,
  "entities": {
    "structures": { "<structure_id>": {"name", "acronym"} },
    "persons":    { "<encrypted email>": {"firstname", "lastname", "bio"} },
    "domains":    { "<code>": {"label"} }
  }
}}
```

`entities` (name chosen by the user on 2026-11-25; every value is an object so that fields can be added, domains included) cover the Nuggets **and** the `producers`, `authors` and `related_domains` buckets. `bio` only for the authors of the Nuggets (the About sheet); pictures are not repeated (the widget asks `media.php` by structure id). Ids are resolved in batches of 50 through `structure_data_search` / `person_search`, the domain vocabulary in one directory call, all in parallel (8-thread pool). Code: `naas.api.services.entities` (`NuggetEntities`, pure and unit-tested; `EntitiesLookup`), called from `NuggetsView.list()` / `search()`.

### `GET /api/nuggets?nugget_id=…&is_default_version=true&include=entities`

Same document as `/api/nuggets/{id}/default_version` (checked 2026-11-26: identical), as a one-item list with `entities`. No default version → empty `items` (200), which the plugin turns into `error:naas_api:not_found`. naas_api encrypts `owner` and `access_licences[].creator` for non-admin accounts since 2026-11-24.

### What the plugin does with it

- `naas_client::catalogue_search()` / `catalogue_nugget()` add `include=entities`; a Nugget list without `entities` comes from a NaaS that ignores `include` → `error:naas_api:catalogue_unavailable` (test connection, search and learner page). `catalogue_nugget()` returns `{"payload": {"nugget", "entities"}}` to its callers (cache `nugget_open`, `nugget_with_entities`).
- `catalogue_response::search_json()` keeps the card fields and the six facets (type, language, level, related_domains, producers, authors) before anything reaches the browser. Card fields: `nugget_id, version_id, name, resume, nugget_thumbnail_url, modification_date, publication_date, is_public, authors, domains, managing_structures, access_licences (structure_id, is_open_access, rights), partner (name, url), duration, language, level, type, tags, learning_outcomes, prerequisites, references`.
- Checked on 2026-11-26: the six facets of `nugget_search` equal those of the removed `nugget_catalogue_search` on the landing; `entities` identical to the dedicated route's.

## 4. Stories

| # | Repo | Story |
|---|---|---|
| N1 ✅ | naas_api | ~~`CatalogueView` + `CatalogueLabels`~~ replaced by N3. Gradle tests green, contract test included |
| N2 ✅ | nuxeo_naas | `producers` aggregate size 10 → 100 |
| N3 ✅ | naas_api + nuxeo_naas | `include=entities` on `/api/nuggets` and `/api/nuggets/search`; `/api/catalogue` routes, `nugget_catalogue_search` page provider and card allowlist removed (2026-11-26) |
| M1 ✅ | mod_naas | `search_nuggets` and `get_nugget` read the catalogue live; web services `check_catalogue`, `refresh_cache`, `get_person`, `get_structure`, `get_domain` removed |
| M2 ✅ | mod_naas | `view_nugget` + `launch.php` share a 60 s cache (`nugget_open`) of the Nugget and of `/lti` |
| M3 ✅ | mod_naas | remove the caches: classes, MUC areas, task, admin buttons, settings, privacy, tests; upgrade step purges the old areas |
| M4 ✅ | widget | one search per screen, names from `entities`, no snapshot, no `_cache` revalidation, landing from the live search |
| M5 ✅ | mod_naas | `media.php` without MUC (forward `Cache-Control`) |
| M6 ✅ | both | local end-to-end test, call count + timings, CI (multi-version containers), release notes |
| M7 ✅ | mod_naas | N3 on the plugin side: `include=entities`, card fields and six facets kept by `catalogue_response`, old NaaS detected by the missing `entities` (2026-11-26) |

## 5. Constraints

- naas repo: no `git add/commit/push` by Claude; the user validates every write. Encryption code is not touched (SECU-06, the shared `Cipher`, stays as it is: the new route only calls the existing helpers).
- Moodle: GPL header on every source file, 100 % widget coverage, phpcs `--max-warnings 0`, commits made by the user.
- Release order: NaaS (`include=entities` + Nuxeo bundle with 100 producers) in `ovh_prod` **before** the plugin release that needs it.
