<!--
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
 * Nugget card displayed in search results and selected-nugget views.
 *
 * The card only emits: its parent handles Select, Replace and Preview.
 *
 * @copyright  2024 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
-->
<template>
  <div
    class="nugget-post"
    :class="{ 'nugget-post--row': variant === 'row' }"
    role="article"
    :aria-label="nugget.name"
  >
    <button
      v-if="replaceable"
      type="button"
      class="nugget-clear-btn"
      :aria-label="config.labels.click_to_replace"
      :aria-describedby="titleId"
      :title="config.labels.click_to_replace"
      @click.stop="emit('ReplaceButton', nugget)"
    >
      <span class="nugget-clear-mark" aria-hidden="true">×</span>
    </button>
    <!-- Thumbnail with overlay badges -->
    <div class="nugget-thumb-wrap">
      <img
        class="nugget-thumb"
        :src="media.image(nugget.nugget_thumbnail_url, 700, 394)"
        alt=""
        loading="lazy"
      />
      <div class="nugget-thumb-badges">
        <span v-if="nugget.duration" class="nugget-badge nugget-badge-duration">
          <i class="icon fa fa-clock-o" aria-hidden="true" />
          {{ nugget.duration }}&thinsp;min
        </span>
        <span
          v-if="licenceBadge"
          class="nugget-badge nugget-badge-license"
          aria-hidden="true"
        >
          {{ licenceBadge }}
        </span>
        <span
          v-if="locked"
          class="nugget-badge nugget-badge-locked"
          :title="config.labels.integration_code.locked"
        >
          <i class="icon fa fa-lock" aria-hidden="true" />
          <span class="nugget-sr-only">{{
            config.labels.integration_code.locked
          }}</span>
        </span>
        <!-- Shown while the licence badge is hovered; screen readers read it in place. -->
        <span v-if="licenceBadge" class="nugget-tooltip">
          <span class="nugget-tooltip-title">{{
            config.labels.metadata.license
          }}</span>
          {{ licenceDetails }}
        </span>
      </div>
    </div>

    <!-- Body -->
    <div class="nugget-body">
      <h4 :id="titleId" class="nugget-title" :title="nugget.name">
        {{ truncate(nugget.name, variant === "row" ? 90 : 60) }}
      </h4>
      <p v-if="variant === 'row' && description" class="nugget-description">
        {{ description }}
      </p>
      <p
        class="nugget-authors"
        :class="{ 'nugget-authors--empty': !authorsNames }"
      >
        {{ authorsNames }}
      </p>
    </div>

    <!-- Footer actions -->
    <div class="nugget-footer">
      <button
        v-if="selection"
        type="button"
        class="nugget-btn nugget-btn-select"
        :aria-pressed="selected ? 'true' : 'false'"
        :aria-describedby="titleId"
        @click="emit('SelectButton', nugget)"
      >
        <i v-if="locked" class="icon fa fa-lock" aria-hidden="true" />
        {{ config.labels.select_button }}
      </button>
      <button
        type="button"
        class="nugget-btn nugget-btn-outline"
        :aria-describedby="titleId"
        @click="showAbout = true"
      >
        {{ config.labels.about }}
      </button>
      <button
        type="button"
        class="nugget-btn nugget-btn-ghost"
        :aria-describedby="titleId"
        @click="emit('PreviewButton', nugget)"
      >
        {{ config.labels.preview_button }}
      </button>
      <!-- The chosen card also offers Replace at the bottom, besides the × at the top. -->
      <button
        v-if="replaceable"
        type="button"
        class="nugget-btn nugget-btn-outline nugget-btn-replace"
        :aria-describedby="titleId"
        @click.stop="emit('ReplaceButton', nugget)"
      >
        {{ config.labels.replace_nugget }}
      </button>
    </div>

    <NuggetAboutModal
      :visible="showAbout"
      :nugget="nugget"
      @close="showAbout = false"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, computed, useId } from "vue";
import NuggetAboutModal from "./NuggetAboutModal.vue";
import { nuggetLicence } from "../lib/nuggetLicence";
import { useNaasConfig } from "@/shared/config";
import { createMediaRouter } from "@/shared/api";
import type { Nugget } from "@/shared/api";

const props = defineProps<{
  nugget: Nugget;
  selection?: boolean;
  /** This card is the current pick: exposed as the Select button's pressed state. */
  selected?: boolean;
  replaceable?: boolean;
  variant?: "card" | "row";
  /** Selecting this Nugget asks for its integration code: a lock is shown. */
  locked?: boolean;
}>();
const emit = defineEmits<{
  (e: "SelectButton", nugget: Nugget): void;
  (e: "ReplaceButton", nugget: Nugget): void;
  (e: "PreviewButton", nugget: Nugget): void;
}>();

const config = useNaasConfig();
const media = createMediaRouter(config.moodle_url, config.courseId);

const titleId = useId();
const showAbout = ref(false);

const authorsNames = computed(() =>
  (props.nugget.authors_data ?? [])
    .filter(Boolean)
    .map((a) => `${a.firstname} ${a.lastname}`)
    .join(", ")
);

const description = computed(() => stripHtml(props.nugget.resume));

const licence = computed(() =>
  nuggetLicence(props.nugget, config.structure_id, config.labels.metadata)
);
/** Badge text: the commercial-use and access letters, else the legacy licence name. */
const licenceBadge = computed(() => licence.value.codes || licence.value.name);
/** Tooltip text: the licence name and the rights granted to the institute. */
const licenceDetails = computed(() =>
  [licence.value.name, licence.value.rights].filter(Boolean).join(" — ")
);

function stripHtml(value?: string): string {
  const raw = (value ?? "").trim();
  if (!raw) {
    return "";
  }
  // An element's textContent is never null (only a document's is).
  const text = new DOMParser().parseFromString(raw, "text/html").body
    .textContent!;
  return text.replace(/\s+/g, " ").trim();
}

function truncate(text: string, length: number): string {
  return text && text.length > length ? text.substring(0, length) + "…" : text;
}
</script>

<style scoped>
/* ── Card shell ── */
.nugget-post {
  position: relative;
  cursor: default;
  display: flex;
  flex-direction: column;
  height: 100%;
  width: 100%;
  max-width: 100%;
  min-width: 0;
  box-sizing: border-box;
  background: var(--naas-surface, #fff);
  border: 1.5px solid var(--naas-border, #dee2e6);
  border-radius: var(--naas-radius, 8px);
  box-shadow: var(--naas-shadow-sm, 0 2px 8px rgba(0, 0, 0, 0.08));
  overflow: hidden;
  transition:
    border-color 0.18s ease,
    box-shadow 0.18s ease,
    transform 0.18s ease;
}

.nugget-post:hover:not(:has(.nugget-clear-btn)),
.nugget-post:focus-within:not(:has(.nugget-clear-btn)) {
  border-color: var(--naas-border, #dee2e6);
  box-shadow: 0 8px 20px rgba(15, 20, 30, 0.12);
  transform: translateY(-2px);
}

/* ── Thumbnail ── */
.nugget-thumb-wrap {
  position: relative;
  width: 100%;
  aspect-ratio: 16 / 9;
  overflow: hidden;
  background: var(--naas-surface-muted, #f8f9fa);
  flex-shrink: 0;
}

.nugget-thumb {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
  display: block;
  transition: transform 0.35s ease;
}

.nugget-post:hover:not(:has(.nugget-clear-btn)) .nugget-thumb {
  transform: scale(1.04);
}

/* Overlay badges bottom-left of thumbnail */
.nugget-thumb-badges {
  position: absolute;
  bottom: 0.5rem;
  left: 0.5rem;
  right: 0.5rem; /* the licence tooltip may take the width of the thumbnail */
  display: flex;
  gap: 0.35rem;
  flex-wrap: wrap;
}

.nugget-badge {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.18rem 0.55rem;
  font-size: 0.72rem;
  font-weight: 600;
  border-radius: var(--naas-radius-pill, 999px);
  line-height: 1.4;
  backdrop-filter: blur(4px);
  -webkit-backdrop-filter: blur(4px);
}

.nugget-badge-duration,
.nugget-badge-license,
.nugget-badge-locked {
  background: rgba(0, 0, 0, 0.55);
  color: #fff;
}

/* Icon-only badge: a round lock, the same height as the duration badge. */
.nugget-badge-locked {
  justify-content: center;
  min-width: 1.6rem;
  padding-inline: 0.4rem;
}

/* Moodle's .icon gives every icon a fixed width and a right margin: the
   badges and buttons space their icon with their own gap instead. Some themes
   also colour .icon, which hides it on the dark badges: icons take the text
   colour of their badge or button. */
.nugget-badge .icon,
.nugget-btn .icon {
  width: auto;
  height: auto;
  margin: 0;
  font-size: inherit;
  color: inherit;
}

.nugget-badge-license {
  cursor: help;
}

/* Licence tooltip: above the badges while the licence badge is hovered. Hidden
   with opacity, not display, so screen readers still read it. */
.nugget-tooltip {
  position: absolute;
  left: 0;
  bottom: calc(100% + 0.35rem);
  z-index: 3;
  width: max-content;
  max-width: 100%;
  box-sizing: border-box;
  padding: 0.4rem 0.6rem;
  border-radius: 6px;
  background: rgba(15, 20, 30, 0.92);
  color: #fff;
  font-size: 0.72rem;
  font-weight: 500;
  line-height: 1.35;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
  opacity: 0;
  pointer-events: none;
  transition: opacity 0.15s ease;
}

.nugget-badge-license:hover ~ .nugget-tooltip {
  opacity: 1;
}

.nugget-tooltip-title {
  display: block;
  font-weight: 700;
}

/* Read by screen readers, not shown. */
.nugget-sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

.nugget-clear-btn {
  position: absolute;
  top: 0.5rem;
  right: 0.5rem;
  z-index: 2;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2rem;
  height: 2rem;
  margin: 0;
  padding: 0;
  box-sizing: border-box;
  border: 2px solid transparent;
  border-radius: 50%;
  background: rgba(15, 20, 30, 0.82);
  color: #fff;
  cursor: pointer;
  box-shadow: none;
  line-height: 1;
}

.nugget-clear-btn:hover,
.nugget-clear-btn:focus-visible {
  background: #fff;
  color: #1f2937;
  border-color: var(--naas-primary, #0f6cbf);
  outline: none;
  box-shadow: none;
}

.nugget-clear-mark {
  display: block;
  font-size: 1.35rem;
  font-weight: 500;
  line-height: 1;
  color: inherit;
}

/* ── Body ── */
.nugget-body {
  flex: 1;
  padding: 0.875rem 1rem 0.4rem;
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  min-height: 0;
}

.nugget-title {
  font-size: 0.9rem;
  font-weight: 700;
  line-height: 1.35;
  margin: 0;
  color: var(--naas-text, #1f2937);
  display: -webkit-box;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  min-width: 0;
  max-width: 100%;
  min-height: calc(1.35em * 2);
}

.nugget-authors {
  font-size: 0.775rem;
  color: var(--naas-text-muted, #6c757d);
  margin: 0;
  font-style: italic;
  min-width: 0;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  min-height: 1.2em;
}

.nugget-post--row .nugget-authors--empty {
  display: none;
}

.nugget-description {
  margin: 0.15rem 0 0;
  font-size: 0.8rem;
  line-height: 1.4;
  color: var(--naas-text-muted, #6c757d);
  display: -webkit-box;
  -webkit-line-clamp: 3;
  line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

/* ── Footer ── */
.nugget-footer {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.35rem;
  padding: 0.6rem 0.875rem;
  border-top: 1px solid var(--naas-border-light, #e9ecef);
  background: var(--naas-surface-muted, #f8f9fa);
  flex-shrink: 0;
}

.nugget-btn {
  flex: 1;
  padding: 0.32rem 0.4rem;
  font-size: 0.77rem;
  font-weight: 600;
  border-radius: var(--naas-radius, 8px);
  border: 1.5px solid transparent;
  cursor: pointer;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.25rem;
  transition:
    background var(--naas-transition, 0.18s ease),
    color var(--naas-transition, 0.18s ease),
    box-shadow var(--naas-transition, 0.18s ease);
}

.nugget-btn-select {
  background: var(--naas-primary, #0f6cbf);
  color: #fff;
  border-color: var(--naas-primary, #0f6cbf);
}

.nugget-btn-select:hover {
  background: var(--naas-primary-hover, #0a58ca);
  border-color: var(--naas-primary-hover, #0a58ca);
  box-shadow: 0 2px 8px rgba(15, 108, 191, 0.3);
}

.nugget-btn-outline {
  background: transparent;
  color: var(--naas-primary, #0f6cbf);
  border-color: var(--naas-primary, #0f6cbf);
}

.nugget-btn-outline:hover {
  background: var(--naas-primary-light, #dce9fa);
  color: var(--naas-primary-dark, #0a4a8f);
}

.nugget-btn-ghost {
  background: transparent;
  color: #5c636a; /* muted grey reaching 4.5:1 on the #f8f9fa footer */
  border-color: var(--naas-border, #dee2e6);
}

.nugget-btn-ghost:hover {
  background: var(--naas-surface-hover, #f0f4ff);
  color: var(--naas-text, #1f2937);
  border-color: var(--naas-text-muted, #6c757d);
}

/* Replace takes a row of its own under About and Preview. */
.nugget-btn-replace {
  flex-basis: 100%;
}

/* ── Horizontal cartouche ── */
.nugget-post--row {
  flex-direction: row;
  align-items: stretch;
  min-height: 8.5rem;
  height: auto;
}

/* The thumbnail takes the full height of the row, however tall the text makes
   it, with the footprint of the row skeleton. */
.nugget-post--row .nugget-thumb-wrap {
  flex: 0 0 13rem;
  width: 13rem;
  max-width: 38%;
  height: auto;
  align-self: stretch;
  aspect-ratio: auto;
}

.nugget-post--row .nugget-body {
  flex: 1 1 auto;
  min-width: 0;
  justify-content: center;
  padding: 0.75rem 1rem;
  gap: 0.2rem;
}

.nugget-post--row .nugget-title {
  -webkit-line-clamp: 1;
  line-clamp: 1;
  min-height: 0;
}

.nugget-post--row .nugget-footer {
  flex-direction: column;
  justify-content: center;
  width: 8.75rem;
  max-width: 30%;
  flex: 0 0 auto;
  border-top: none;
  border-left: 1px solid var(--naas-border-light, #e9ecef);
  padding: 0.7rem 0.7rem;
}

.nugget-post--row .nugget-btn {
  flex: 0 0 auto;
  width: 100%;
}

@media (max-width: 720px) {
  .nugget-post--row {
    flex-direction: column;
  }

  .nugget-post--row .nugget-thumb-wrap {
    width: 100%;
    min-width: 0;
    max-width: none;
    flex-basis: auto;
    height: auto;
    aspect-ratio: 16 / 9;
  }

  .nugget-post--row .nugget-footer {
    flex-direction: row;
    width: 100%;
    border-left: none;
    border-top: 1px solid var(--naas-border-light, #e9ecef);
  }
}
</style>
