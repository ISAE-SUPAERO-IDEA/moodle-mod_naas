# Changelog

_All notable changes to the NaaS Moodle plugin will be documented in this file._

## Version 3.2.0 (unreleased)

### Feature
- The Nugget catalogue is read live from NaaS: one call per screen (landing, each search, each filter, each page) returns the Nuggets, the filters and the names of their producers, authors and domains
- Opening an activity reads the Nugget and its names in one call, shared for one minute by every learner of the site, together with its LTI configuration
- The Nugget card shows the licence granted to your institute in letters, commercial use then access (for example `NC / UU` or `CO / RU`); hovering the badge spells out every right (Attribution, Non-commercial use…), until now only in the About sheet
- The chosen Nugget card offers a "Replace the Nugget" button at the bottom, besides the × at its top corner

### Removed
- The catalogue cache (snapshot, cached searches, cached names, cached Nugget documents and images), the nightly task "Refresh the Nugget catalogue cache", the "Refresh cache" button and the "Nightly refresh limit" setting
- The web services `mod_naas_check_catalogue`, `mod_naas_refresh_cache`, `mod_naas_get_person`, `mod_naas_get_structure` and `mod_naas_get_domain`
- Author e-mail addresses: NaaS never sends them and the plugin lists authors by name only (integration code dialog, About sheet), for the authors' privacy

### Fix
- In the Nugget picker, the "Retry" button shown after a NaaS error no longer submits the activity form
- "Back to catalogue" after a text search shows every producer again, not only those of the search
- In the Nugget picker, clearing the search text and the last filter returns to the producer cards of the catalogue, instead of an empty list followed by every Nugget; "All Nuggets", once opened, stays open. While the teacher types, the list shows as loading instead of "The search returned no results"
- Editing an activity that already has a Nugget shows the terms and conditions ticked, as they were when the Nugget was first chosen: activities saved before the agreement was stored no longer ask for it again
- The Nugget preview of the activity settings no longer shows the Nugbot: it only appears in the activity itself, when the Nugbot setting is on. This needs a NaaS version that accepts the `nugbot` parameter of `/versions/{id}/preview_url`; earlier versions ignore it
- The options of the filters no longer show a number of Nuggets in brackets: the NaaS count did not take the words typed in the search into account
- "Test connection" tests the values shown on the settings page, saved or not (API URL, username, password, catalogue filters, timeout, certificate verification): a wrong password typed in the field is reported before the page is saved. Testing unsaved values needs the `moodle/site:config` capability, and a setting forced in `config.php` keeps its value
- The links in the help texts of the settings page open in a new tab, so the values typed in the form are not lost
- The list of Nuggets: "Replace" shows the results again from the first page, "Retry" repeats the request that failed, a failed page is no longer skipped, and the end of the list is detected (no more empty requests while scrolling)
- A site administrator, a manager or a guest who may view the activity but is not enrolled in the course can open the Nugget again
- When NaaS cannot be reached while an activity is saved, the form says the integration code could not be checked, instead of saying it is wrong
- A search containing square brackets (for example "ISO [9001]") is sent as typed
- A slow NaaS answer no longer blocks the teacher's other requests (images, other tabs)
- An invalid NaaS answer is no longer kept for a minute when a Nugget opens
- The "Next activity" button of the completion window is translated ("Activité suivante" in French): it uses the Moodle core string instead of the plugin's "Next Resource", which language packs did not have
- The "Next activity" button of the completion window opens the next activity of the course: it only added an anchor to the address and left the learner on the Nugget
- On the Nugget card, the clock of the duration badge and the lock icons take the colour of their badge or button: some themes coloured them and hid them on the dark badges
- Moodle 5.3: "About" in the activity's navigation opens the Nugget's About dialog again (it did nothing, and the page showed a second About button). The entry now links to `#naas-about`, which the widget recognises in the React navigation of 5.3 as in the older templates
- Under a commercial-use or access filter, the first screen of the Nugget picker offers only the producers whose Nuggets your institute may use, and "All Nuggets" only when there is at least one; when the filter leaves no Nugget, the screen says so. Until now every producer was offered and some cards opened on "The search returned no results"
- Under a commercial-use or access filter, a list of Nuggets no longer asks NaaS page after page when the filter leaves few Nuggets: Moodle reads the following pages itself (up to 10 at a time) until the page is full, so the first Nuggets come with the first answer instead of after a row of empty ones
- Under a commercial-use or access filter, NaaS is asked only for Nuggets that have a licence for your institute, instead of every Nugget whose licence for any institute carries the right: Moodle drops fewer of them and reads fewer pages to fill a list or the first screen. Moodle still checks the licence of your institute itself, since NaaS cannot tie the right to the institute

### Security
- The NaaS debug log no longer prints the site configuration (it included the database and NaaS passwords)
- The Nugget sent to the browser no longer carries the account fields `owner`, `last_contributor` and the licence creators
- The catalogue sent to the browser keeps only the card of each Nugget and the six filters: the plugin, not NaaS, now chooses what leaves Moodle
- The page size of a search is capped at 50, and Nugget ids are encoded in the NaaS URLs

### Accessibility
- The search field has an accessible name, the filter buttons say whether their list is open, the focus moves to the search field after "Replace", and the language selector of the Nugget page has a label
- "The search returned no results" has enough contrast (4.5:1) on the grey background of Moodle 5.3 forms

### Chore
- Supported Moodle versions declared: 4.1 to 5.3
- The widget bundle is renamed `naas_widget-2026121800.js`, so that browsers load the new widget
- Strings: `test_connection_page_information` replaces `test_connection_information`, whose meaning changed (the test reads the page, not the saved settings)
- CI: Moodle 5.1 (PHP 8.2, PostgreSQL 16), 5.2 (PHP 8.4, PostgreSQL 16) and 5.3 (PHP 8.3, PostgreSQL 17) added to the test matrix; the other jobs keep PostgreSQL 14
- Tests: the test data generator declares its nullable parameter (the implicit form is deprecated on PHP 8.4), the query string test no longer relies on Moodle's `arg_separator.output` (`&amp;` up to Moodle 5.1, `&` from 5.2), the duplication test uses `cmactions::duplicate()` where Moodle 5.2 deprecates `duplicate_module()`, and the access scenario reads Moodle's "activity hidden" message from its strings (reworded in Moodle 5.3)

### Upgrade notes
- **Needs a NaaS API that accepts `include=entities` on `/api/nuggets` and `/api/nuggets/search`** (NaaS branch `feat/naas-api/moodle-catalogue`) and the Nuxeo bundle whose `nugget_search` returns up to 100 producers. Deploy NaaS first: the Nuxeo bundle, then the API, then this version
- When NaaS cannot be reached, the catalogue shows an error with a Retry button instead of the cached copy
- "Test connection" only tests the connection; it no longer stores anything. It now runs a catalogue search with the settings and filters shown on the page, and says so when the NaaS server is too old to offer the catalogue (the same message replaces "Nugget not found" for teachers and learners in that case)

## Version 3.1.0 (unreleased)

### Feature
- Integration code: a new setting ("Require an integration code") makes teachers type the 6-digit code of a Nugget before selecting it. The authors of the Nugget give the code, which the NaaS author app computes from the Nugget title. Public Nuggets need no code, activities that keep their Nugget are not affected, and the form checks the code again on save

### Improvements
- The About sheet of a Nugget is easier to read: thumbnail next to the title, key facts (duration, language, level, licence, producer, tags) in a side panel, learning outcomes as a checklist and authors with their initials; on a phone the key facts come first

### Fix
- In the list view of the Nugget picker, each thumbnail fills the full height of its row

### Chore
- The widget sources follow Feature-Sliced Design (`app`, `pages`, `widgets`, `features`, `entities`, `shared`), each part behind a public `index.ts`; no change for teachers or learners
- CI checks the widget architecture with Steiger and an architecture test, and lints it with ESLint
- The widget is built with pnpm, ESLint 9 and Prettier 3, like the other NaaS front ends

### Upgrade notes
- Rebuilding the widget now needs pnpm 10.28 instead of Yarn 1 (`pnpm install --frozen-lockfile`, then `pnpm build` in `vue/`); Node 22 as before
- No database change and no new setting


## Version 3.0.0 (unreleased)

### Feature
- New Nugget search widget built with Vue 3 / Vite / TypeScript, with a catalogue landing page, producer sections, filters and infinite scroll
- Catalogue cache: the search opens from a cached snapshot and revalidates it in the background; a nightly task (`refresh_catalogue`) keeps it warm
- Administration page reorganised in sections, with "Test connection" and "Refresh cache" buttons
- Completion rules on Moodle 4.x: attempts allowed, minimum number of attempts, passing grade or all attempts used
- Optional OAuth signature check on grades sent back by NaaS (setting "Require OAuth signature on grade passback")

### Fix
- An attempt only counts once NaaS has sent its result; opening a Nugget without finishing it no longer uses an attempt
- The attempts limit is also enforced when the result arrives, so launches opened in parallel cannot exceed it
- Grades outside 0–1 and grade submissions for activities without a grade item are rejected
- Backup, restore and duplication keep the attempts allowed, grading method, terms agreement and Nugget completion rules; with user data, learners' attempts are restored too
- Course reset offers "Delete all Nugget attempts", ticked by default: it deletes the course's attempts and Nugget grades
- A grade sent by NaaS to a course without completion tracking is recorded without an error
- Grade submissions get an LTI 1.1 answer: success, or failure with the reason (HTTP 400, or 401 for a bad signature), instead of an HTML error page
- The learner's name and email are sent to NaaS only when both privacy options are on; with either one off the session stays anonymous, as the settings page says
- The end-of-Nugget window no longer shows "Rate this nugget" when learner rating is turned off
- "Test connection" fails with a clear message when NaaS answers with something other than a list of Nuggets (for example an API URL without /api)
- When NaaS cannot be reached or rejects the catalogue search filter, the Nugget picker shows the error with Retry instead of an empty catalogue, and a failed search no longer also says "no results"
- A learner opening an activity whose Nugget was unpublished or deleted sees "The Nugget you are trying to access does not exist or is no longer available.", without Retry or "I Finished My Learning"
- The catalogue search filter help gives a valid NQL example: nugget:type = 'video'
- While a commercial-use or restricted-use filter is set, the Nugget picker no longer shows Nugget counts, which NaaS cannot compute for one institute's licence
- The "experienced" xAPI statement is also sent on phones and when the Nugget is taller than the screen: the frame counts as seen once half of it, or 300 px of the screen, is visible for 10 s
- No more "No define call" RequireJS error in the browser console on pages with the Nugget widget
- Keyboard use of the Nugget picker: the Filters button shows a focus ring, Escape closes an open filter list, and the focus moves to the chosen Nugget after Select
- The About sheet shows the licence granted to the institute, the producing institutes and the partner
- "No more attempts are allowed" is shown in a readable box inside the player, without a dismiss button that did nothing
- Changing the grading method of an activity regrades the attempts already completed, instead of applying only to the next result
- The privacy export gives the start and completion dates of attempts as readable dates, not timestamps
- "Back to course" returns to the activity's section instead of the top of the course
- Producer cards in the Nugget picker load banners and logos resized by NaaS (banners could weigh more than 10 MB), and fall back to the logo or the initials when an image cannot be loaded
- Domain codes with dots and e-mail author keys no longer break the vocabulary cache when debugging is on
- The completion condition shows "Complete when all attempts are used" when only that option is ticked
- Saving the activity form without a Nugget now shows "Select a Nugget before saving the activity" above the search, instead of an error on a hidden field
- The nightly catalogue refresh applies the licence filters, like the live search
- Activity names are no longer escaped twice on the course index and the "next activity" button
- NaaS errors on the player page are shown as standard Moodle notifications
- An xAPI statement with an invalid JSON body, or an empty NaaS answer, is rejected with a clear error
- The widget gives up with an error after 5 s if Moodle's JavaScript loader is missing, instead of loading forever
- The activity form warns about unsaved changes after a Nugget is selected
- "Refresh cache" rebuilds the catalogue first and only then drops the cached names and Nugget documents: if NaaS does not answer, every cache stays in place
- Parallel searches no longer lose entries of the search cache index (the index is updated under a lock)
- After a change of NaaS URL, account or catalogue filter, the nightly task drops the searches cached for the old connection instead of refreshing them
- When NaaS does not answer, the catalogue landing keeps working from the cached catalogue
- Authors and producers whose name cannot be found show "Unknown author" / "Unknown producer" instead of an identifier, and are not requested again
- Structures and persons NaaS cannot name are remembered for an hour instead of being looked up on every page
- The widget sends one request for identical lookups made at the same time (for example the same author on several cards)
- The privacy export no longer prints text when there is nothing to export
- Requests to NaaS with several parameters were sent with `&amp;` between them, so NaaS ignored the page size and page of the producer and person listings
- On Moodle 4.x, the "About" entry of the activity navigation opens the Nugget's About dialog again (it did nothing)

### Accessibility
- The About, preview and rating dialogs close with Escape, take the focus when they open and give it back when they close, and are labelled by their title
- Every widget text comes from the language file (no hard-coded English left)
- The dialogs keep the keyboard focus inside them (Tab and Shift+Tab cycle through their controls)
- Search results are a list of named cards with real buttons; the selected Nugget is announced as pressed, and the arrow keys move between cards
- Text and controls meet the WCAG AA contrast ratios; rating stars are outlined when empty and filled when chosen
- The closed filter panel can no longer be reached with the keyboard, the clear-search button is 24 px wide, and the Nugget frames have a title

### Security
- Stricter validation of NaaS identifiers and xAPI statements, enrolment check on the proxy web services, external entities disabled when reading grade submissions
- The Nugget id stored in an activity is validated before it is used in a NaaS request
- HTML descriptions imported from NaaS keep only basic formatting (no scripts, event handlers or unsafe links) before they are put in the description editor
- The widget configuration is a JSON data block instead of an inline script, so pages work under a Content Security Policy without `'unsafe-inline'`
- The cached catalogue (producers, author names, e-mail addresses and biographies) is only sent to the activity form, not to the learner view; the privacy declaration now covers author profiles received from NaaS
- The browser no longer loads anything from NaaS: Nugget thumbnails, producer logos and banners are served by Moodle (`media.php`), which checks course access, only fetches images from the configured NaaS host and only returns images; the NaaS API URL is no longer sent to the browser
- The Nugget preview only opens a web page (`https`, or the NaaS host itself)

### Chore
- `moment` replaced by the browser `Intl` API (−58 KB of JavaScript); the bundle no longer ships an unused `style.css`
- Release archive: development files are excluded with `export-ignore`; translations are managed on AMOS
- Unused language strings removed; English strings sorted and written for AMOS (no sentence built from pieces)
- The search widget is split into smaller components and composables; the structure and person lookups have their own classes (`structure_lookup`, `person_lookup`)
- The "Test connection" and "Refresh cache" buttons share one admin setting and one AMD module
- Moodle 4.4 and 4.5: the web services no longer load `lib/externallib.php` (they use the `core_external` classes, with a compatibility layer on Moodle 4.1)
- CI: Moodle 4.4 and 4.5 added to the test matrix, PHP 8.0 dropped, and the build fails if fewer PHPUnit tests than expected run
- Supported Moodle versions declared: 4.1 to 5.0; the plugin now requires Moodle 4.1
- The plugin no longer depends on `mod_url` (leftover page-type, drag-and-drop and content-export callbacks removed)
- CI: PHPStan at level 5 and blocking, PHP and widget coverage measured with minimums, Behat scenarios for the search widget against a fake NaaS
- Widget build tools updated (Vite 6, Vitest 4, vue-tsc 3): no known vulnerability left in the JavaScript dependencies
- CI: Moodle 5.0 added to the test matrix (PostgreSQL 14)
- Opening an activity form no longer calls NaaS for the selected Nugget when its stored copy is less than a day old: the nightly task revalidates the Nuggets of every activity, in batches when NaaS supports `nugget_ids` and one by one otherwise
- `NuggetSearchWidget.vue` is split into results, grid and selected-Nugget components and query and selection composables
- The web services follow Moodle's layout: one class per function (`mod_naas\external\get_nugget`, …) with shared helpers in `naas_external_base`, instead of one 770-line `proxy_naas_api` class; their names and behaviour are unchanged
- Development notes (`docs/` and planning files) removed from the repository
- Tests: PHPUnit metadata also written as attributes (no deprecation on Moodle 5.0 / PHPUnit 11), widget coverage at 100 %, PHP coverage raised, Behat checks the widget, the preview and the About dialog with axe (WCAG 2.2 AA)
- The catalogue cache is split into `catalogue_cache`, `catalogue_producers`, `catalogue_export` and `catalogue_warmer`; the widget filter panel into a facet column, a label composable and selection helpers
- Tests: component tests for the whole widget (coverage minimum raised to 90 % of lines), Behat checks the signed LTI 1.1 launch form and the unknown-Nugget error

### Upgrade notes
- Requires Node 22 to rebuild the widget; the bundle is now `assets/vue/naas_widget-<version>.js`
- NaaS images are now requested by the Moodle server, which must be able to reach the NaaS host. An image hosted elsewhere than the NaaS API host is not shown
- Existing launches are not counted as completed attempts after the upgrade. No existing activity is affected: the attempts and minimum-attempts settings could not be set before 3.0.0, so they are 0 (unlimited / not required) everywhere
- Grades sent back by NaaS are not authenticated until the "Require OAuth signature on grade passback" setting is enabled. Leave it off until the NaaS platform signs grade submissions; the plugin settings page shows when a correctly signed submission has been received, after which the setting can be enabled

## Version 2.5.2 (2026-09-18)

### Feature
- Show producer and partner information in the Nugget About view
- Send the Moodle UI language to NaaS so the player can match it

### Fix
- Clearer error when the configured NaaS institute is invalid
- Handle nugget loading errors and distinguish a missing nugget from a bad API endpoint
- Remove inoperative navigation buttons from the nugget rating popup

### Chore
- Render the activity view and widget with Mustache / Output API
- Add CodeQL, PHPStan, and npm audit GitHub Actions workflows


## Version 2.5.1 (2026-03-09)

### Fix
- Fix the language change of a Nugget


## Version 2.5.0 (2025-09-30)

### Chore
- This version brings Moodle 5.0 compatibility


## Version 2.4.6 (2025-09-26)

### Improvements
- Change the plugin type from "resource" to "activity"
- Improve the responsivity of the "About" pop-up
- Improve the responsivity of the layout of Nuggets search results

## Version 2.4.5 (2025-07-16)

### Fix
- Implement naas_update_grades so that a course containing Nuggets can be reset


## Version 2.4.4 (2025-06-17)

### Chore
- Use AMOS for French translations

### Fix
- Submitting a new grade when retrying an activity
- Nugget preview was incorrect after changing the search criteria

## Version 2.4.3 (2025-06-04)

### Fix
- Fix hide / show section containing Nuggets
- Fix xAPI response handling

## Version 2.4.2 (2025-06-02)

### Fix
- Fix incorrect types on get_nugget which break edit Nugget activity
- Add missing translation


## Version 2.4.1 (2025-05-19)

### Fix
- Fix next activity button
- Fix index.php to list Nugget activities
- Fix Incorrect URL in xapi.php call

### Chore
- Describe the xAPI traces in the Privacy API
- Reimplement NaaS API and xAPI usages with External Services
- Don't call curl_init directly
- Use Access API and enforce context checking
- Remove unused install.php
- Add Missing language string for capabilities definitions
- Add Missing Header and Copyright Information in JS File
- Replace Hard-coded language string

## Version 2.4.0 (2025-03-24)

### Feature
- Add support for the Nugget feedback feature

### Fix
- Fix language loading when starting a Nugget
- Remove stored Nugget sessions when removing a Nugget activity

### Chore
- Fix messages for capabilities
- Provide i18n message for hard-coded content


## Version 2.3.1 (2025-03-04)

### Fix
- Restore the "fr" lang file


## Version 2.3.0 (2025-03-03)

### Feature
- Simplify grading config: only set "Grading strategy", "Maximum grade", and "Grade to pass"
- Store "Maximum grade" when creating a Nugget activity

### Chore
- Rework grading implementation

### Fix
- "FIRST GRADE" grading strategy


## Version 2.2.3 (2025-02-24)

### Fix
- Grade "0" wasn't recorded


## Version 2.2.2 (2025-02-10)

### Fix
- Fix the grading feedback from the NaaS platform

## Version 2.2.1 (2025-02-04)

### Fix
- Fix the proxy URL (previous fix was not correct)

## Version 2.2.0 (2025-02-03)

### Features
- Add the "naas" table description to the Privacy API
- Add a "Test connection" button to check communication with the NaaS platform on the plugin settings page
- Improve http errors handling and display error messages 

### Fix
- Fix the proxy URL

## Version 2.1.0 (2025-01-23)

### Features
- Implement the Privacy API
- Add an error message when a Nugget cannot be retrieved

### Chore
- Fix CSS classes without proper namespace
- Fix Config.php included incorrectly
- Add missing info in thirdpartylibs.xml
- Improve terminology
- Remove direct access to $_GET/$_POST


## Version 2.0.0 (2024-12-09)

### Chore
- Improve code source compliance with Moodle standards
- Enumerate 3rd party libraries
- Set up Moodle Plugin CI
- Improve inline documentation
- Add ISAE-SUPAERO copyright on source files


## 2024-07-29

### Features
- Add LTI return from NaaS
- Set "Grade" to Nugget activity
- Configure Nugget activity completion with view, grade or passing grade
- Proxy bypass configuration

### Fixes
- Various minor bug fixes


## 2022-12-13

### Features
- Detail & Preview on nugget for Author before adding in course
- Detail of nugget for learners
- Better English/French translation
- Remove result limitation in nugget search and adding "Show more result" button


## 2022-08-31

### Features
- Change search widget
- Change Admin rôle

### Fix
- Fix "Add new nugget" icon


## 2022-03-01

### Feature
- Search filters


## 2022-01-19

### Feature
- Various ergonomic improvements

### Fixes
- Fixed the bug preventing the completion of the nugget activity.
- Fixed the bug preventing the logs of nugget activity usage from being retrieved.

