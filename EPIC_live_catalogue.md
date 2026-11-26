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

## 2. Why the cache existed, and what replaces it

| NaaS gap | Moodle workaround (removed) | Replacement |
|---|---|---|
| Search hits carry ids only (structure ids, encrypted author emails, domain codes) | `vocabulary_entries` 24 h, one web service call per name in the widget | `entities` block in the new search route |
| `producers` aggregation capped at 10 buckets | producer table kept 30 days (`catalogue_producers`) | Nuxeo: `producers` aggregate size 100 (`search-contrib.xml`) |
| Batch id filters missing on the `*_query` providers in prod | full listings cached (`structure_lookup`, `person_lookup`) | the route resolves names through the `*_search` providers, which filter in prod today |
| Two searches per keystroke (list + facet panel) | 7-day search cache + revalidation | one search: the panel reads the list's aggregations |
| Learner view: 1 + N calls per opening (version + one per author/domain) | none | `GET /api/catalogue/nuggets/{id}` (version + names), 60 s cache |

Measured on the local stack (2026-11-19, 87 Nuggets, from the Moodle container): `/nuggets/search` 6 hits ≈ 40 ms / 47 KB; batch lookups 20–60 ms; `/default_version` 10–20 ms; `/lti` 20–40 ms.
New routes (worktree instance): `/catalogue/search` landing with every name ≈ 150 ms / 30 KB (8 producers, 59 authors, 46 domains all named), with a text or producer filter ≈ 80–90 ms / 16–22 KB; `/catalogue/nuggets/{id}` ≈ 50 ms / 5 KB; unknown id → 404.

Not possible in NaaS: the licence filter for one institute (`access_licences/*1/structure_id` + `rights` correlated) returns nothing on Elasticsearch (licences are not nested in the index). `catalogue_filters` stays in Moodle as a filter (not a cache).

## 3. NaaS routes

### `GET /api/catalogue/search`

Same parameters as `/api/nuggets/search`, with no default of its own (the plugin sends `is_default_version=true`; review 2026-11-23: author v2 may list versions). The facets are always the six of the page provider `nugget_catalogue_search`: type, language, level, related_domains, producers, authors (the `aggregation` parameter of the first draft was removed on 2026-11-25, after review: the provider computes nothing else).

```json
{"payload": {
  "items": [ { card fields } ],
  "aggregations": { "producers": {...}, "authors": {...}, ... },
  "page": 0, "pages": 15, "results_count": 87,
  "entities": {
    "structures": { "<structure_id>": {"name", "acronym"} },
    "persons":    { "<encrypted email>": {"firstname", "lastname", "bio"} },
    "domains":    { "<code>": {"label"} }
  }
}}
```

Card fields: `nugget_id, version_id, name, resume, nugget_thumbnail_url, modification_date, publication_date, is_public, authors, domains, managing_structures, access_licences (structure_id, is_open_access, rights), partner (name, url), duration, language, level, type, tags, learning_outcomes, prerequisites, references`. The last three are for the About sheet, which opens from a card without another call (≈ 200 B per card, measured 2026-11-24 on 78 Nuggets; they were missing until then).

Search runs on the Nuxeo page provider `nugget_catalogue_search` (2026-11-24): `nugget_search` with only the six facets the catalogue shows. In `nugget_search` an aggregate also filters (post_filter), so the filters of the dropped aggregates (`relationships`, which carries the authors and producers filters, `tags`, `nugget_ids`, `prerequisites`, `field_of_study`) are `in` predicates there. Deploy the Nuxeo addon before naas_api. Checked locally against `nugget_search` on 15 queries (facets, authors, producers, tags, nugget_ids, fulltext, page 2): same results, same order, same six facets. Nuxeo answers 38.8 → 22.8 KB and 24.0 → 22.5 ms median; no gain measurable on the whole route (below its noise). Lookups of names run in parallel (8-thread pool): landing 86 → 61 ms median locally.

`entities` (named `labels` until 2026-11-24, then `joined_entities` for a day; name chosen by the user on 2026-11-25; every value is an object so that fields can be added, domains included) cover the cards **and** the `producers`, `authors` and `related_domains` buckets. The plugin passes it on under the same name (`nugget_with_entities`, `CatalogueEntities` in the widget). `bio` only for the authors of the cards (the About sheet); pictures are not repeated (the widget asks `media.php` by structure id). Ids are resolved in batches of 50 through `structure_data_search` / `person_search`, the domain vocabulary in one directory call.

### `GET /api/catalogue/nuggets/{nugget_id}`

`{"payload": {"nugget": { full default version, as /default_version }, "entities": { same shape } }}`. Since 2026-11-24 naas_api encrypts `owner` and `access_licences[].creator` for non-admin accounts (they were plain emails). 404 when there is no default version.

## 4. Stories

| # | Repo | Story |
|---|---|---|
| N1 ✅ | naas_api | `CatalogueView` + `CatalogueLabels` (pure, unit-tested) + OpenAPI spec. Gradle tests green, contract test included |
| N2 ✅ | nuxeo_naas | `producers` aggregate size 10 → 100 (code only, not deployed on the local Nuxeo) |
| M1 | mod_naas | `search_nuggets` and `get_nugget` call the new routes; web services `check_catalogue`, `refresh_cache`, `get_person`, `get_structure`, `get_domain` removed |
| M2 | mod_naas | `view_nugget` + `launch.php` share a 60 s cache (`nugget_open`) of the Nugget route and of `/lti` |
| M3 | mod_naas | remove the caches: classes, MUC areas, task, admin buttons, settings, privacy, tests; upgrade step purges the old areas |
| M4 | widget | one search per screen, names from `entities`, no snapshot, no `_cache` revalidation, landing from the live search |
| M5 | mod_naas | `media.php` without MUC (forward `Cache-Control`) |
| M6 | both | local end-to-end test, call count + timings, CI (multi-version containers), release notes |

## 5. Constraints

- naas repo: no `git add/commit/push` by Claude; the user validates every write. Encryption code is not touched (SECU-06, the shared `Cipher`, stays as it is: the new route only calls the existing helpers).
- Moodle: GPL header on every source file, 100 % widget coverage, phpcs `--max-warnings 0`, commits made by the user.
- Release order: NaaS (route + Nuxeo bundle) in `ovh_prod` **before** the plugin release that needs it.
