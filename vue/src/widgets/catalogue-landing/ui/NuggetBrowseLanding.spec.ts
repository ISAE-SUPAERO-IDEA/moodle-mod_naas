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
 * Tests for the catalogue landing (All Nuggets + one card per producer).
 *
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import { afterEach, describe, expect, it } from "vitest";
import { reactive } from "vue";
import NuggetBrowseLanding from "./NuggetBrowseLanding.vue";
import { mountComponent, type Mounted } from "@/test/mountComponent";
import { makeConfig, makeService, providers } from "@/test/widgetFixtures";
import {
  mergeCatalogueLabels,
  resetCatalogueLabels,
} from "@/entities/catalogue";

let mounted: Mounted | null = null;

const MEDIA = "https://moodle.test/mod/naas/media.php?course=7";

function producerBuckets(...entries: Array<[string, number]>) {
  return {
    producers: {
      buckets: entries.map(([key, docCount]) => ({ key, docCount })),
    },
  };
}

function nameIsae() {
  mergeCatalogueLabels({
    structures: { "isae-supaero": { acronym: "ISAE", name: "ISAE-SUPAERO" } },
  });
}

function mountLanding(props: Record<string, unknown>, config = makeConfig()) {
  const reactiveProps = reactive<Record<string, unknown>>({
    aggregations: {},
    ...props,
  });
  mounted = mountComponent(
    NuggetBrowseLanding,
    reactiveProps,
    providers(config, makeService())
  );
  return { props: reactiveProps, ...mounted };
}

function cardTitles(el: HTMLElement): string[] {
  return Array.from(
    el.querySelectorAll(".browse-card--producer .browse-card-title")
  ).map((t) => t.textContent?.trim() ?? "");
}

describe("NuggetBrowseLanding", () => {
  afterEach(() => {
    resetCatalogueLabels();
    mounted?.unmount();
    mounted = null;
  });

  it("opens the whole catalogue from the All Nuggets card", () => {
    const { el, emitted } = mountLanding({ resultsCount: 12 });
    const all = el.querySelector<HTMLButtonElement>(".browse-card--all")!;
    expect(all.tagName).toBe("BUTTON");
    expect(all.textContent).toContain("All Nuggets");
    expect(all.textContent).toContain("12 Nuggets");
    all.click();
    expect(emitted.select).toEqual([
      [{ facet: "all", value: "", caption: "All Nuggets" }],
    ]);
  });

  it("hides Nugget counts while a licence filter is set", async () => {
    nameIsae();
    const { el, flush } = mountLanding(
      {
        resultsCount: 12,
        aggregations: producerBuckets(["isae-supaero", 4]),
      },
      makeConfig({
        license_filter: { commercial: "commercial", access: "all" },
      })
    );
    await flush();
    expect(el.querySelector(".browse-card--all")).not.toBeNull();
    expect(cardTitles(el)).toEqual(["ISAE"]);
    expect(el.textContent).not.toMatch(/\d+ Nuggets/);
  });

  it("offers no card when the licence filter leaves no Nugget", async () => {
    const filtered = makeConfig({
      license_filter: { commercial: "commercial", access: "all" },
    });
    const { el, props, flush } = mountLanding(
      { resultsCount: 0, loading: true },
      filtered
    );
    await flush();
    // Still loading: the card and the skeletons hold the place.
    expect(el.querySelector(".browse-card--all")).not.toBeNull();
    expect(el.querySelector(".browse-empty")).toBeNull();

    props.loading = false;
    await flush();
    expect(el.querySelector(".browse-card--all")).toBeNull();
    expect(el.querySelector(".browse-card--producer")).toBeNull();
    expect(el.querySelector(".browse-empty")?.textContent?.trim()).toBe(
      "No Nugget matches the licence filter."
    );
  });

  it("falls back to a built-in text when the licence empty-state string is missing", async () => {
    const config = makeConfig({
      license_filter: { commercial: "all", access: "restricted" },
    });
    delete config.labels.browse_no_licensed_nuggets;
    const { el, flush } = mountLanding({ resultsCount: 0 }, config);
    await flush();
    expect(el.querySelector(".browse-empty")?.textContent?.trim()).toBe(
      "No Nugget matches the licence filter set by the site administrator."
    );
  });

  it("keeps All Nuggets under a licence filter when Nuggets have no producer", async () => {
    const { el, flush } = mountLanding(
      { resultsCount: 3 },
      makeConfig({
        license_filter: { commercial: "noncommercial", access: "all" },
      })
    );
    await flush();
    expect(el.querySelector(".browse-card--all")).not.toBeNull();
    expect(el.querySelector(".browse-empty")?.textContent?.trim()).toBe(
      "No producers yet."
    );
  });

  it("keeps All Nuggets for an empty catalogue without a licence filter", async () => {
    const { el, flush } = mountLanding({ resultsCount: 0 });
    await flush();
    expect(el.querySelector(".browse-card--all")).not.toBeNull();
    expect(el.querySelector(".browse-empty")?.textContent?.trim()).toBe(
      "No producers yet."
    );
  });

  it("names producers from the catalogue labels", async () => {
    nameIsae();
    const { el, emitted, flush } = mountLanding({
      aggregations: producerBuckets(["isae-supaero", 4]),
    });
    await flush();
    expect(cardTitles(el)).toEqual(["ISAE"]);
    const card = el.querySelector<HTMLButtonElement>(".browse-card--producer")!;
    expect(card.getAttribute("title")).toBe("ISAE-SUPAERO");
    expect(card.querySelector(".browse-card-name")?.textContent).toBe(
      "ISAE-SUPAERO"
    );
    expect(card.querySelector(".browse-card-meta")?.textContent).toBe(
      "4 Nuggets"
    );

    card.click();
    expect(emitted.select).toEqual([
      [{ facet: "producers", value: "isae-supaero", caption: "ISAE" }],
    ]);
  });

  it("sorts producers by Nugget count and titles them by name or key", async () => {
    nameIsae();
    mergeCatalogueLabels({
      structures: {
        poly: { name: "Polytechnique", acronym: null },
        cnes: { name: "CNES", acronym: "CNES" },
      },
    });
    const { el, flush } = mountLanding({
      aggregations: producerBuckets(
        ["isae-supaero", 2],
        ["poly", 9],
        ["onera", 5],
        ["cnes", 1]
      ),
    });
    await flush();
    expect(cardTitles(el)).toEqual(["Polytechnique", "onera", "ISAE", "CNES"]);
    // A name equal to the title is not repeated under it.
    const names = Array.from(el.querySelectorAll(".browse-card-name")).map(
      (n) => n.textContent
    );
    expect(names).toEqual(["ISAE-SUPAERO"]);
  });

  it("names a producer as soon as its label arrives", async () => {
    const { el, flush } = mountLanding({
      aggregations: producerBuckets(["isae-supaero", 4]),
    });
    await flush();
    expect(cardTitles(el)).toEqual(["isae-supaero"]);
    nameIsae();
    await flush();
    expect(cardTitles(el)).toEqual(["ISAE"]);
  });

  it("shows hidden skeleton cards while the producers load", async () => {
    const { el, props, flush } = mountLanding({
      loading: true,
      aggregations: {},
    });
    await flush();
    const grid = el.querySelector(".browse-grid")!;
    expect(grid.getAttribute("aria-busy")).toBe("true");
    const skeletons = el.querySelectorAll(".browse-card--skel");
    expect(skeletons).toHaveLength(6);
    expect(skeletons[0].getAttribute("aria-hidden")).toBe("true");

    props.loading = false;
    await flush();
    expect(grid.getAttribute("aria-busy")).toBe("false");
    expect(el.querySelector(".browse-card--skel")).toBeNull();
    expect(el.querySelector(".browse-empty")?.textContent?.trim()).toBe(
      "No producers yet."
    );
  });

  it("reads snake_case counts and leaves a missing count blank", async () => {
    nameIsae();
    mergeCatalogueLabels({ structures: { onera: { acronym: "ONERA" } } });
    const { el, flush } = mountLanding({
      aggregations: {
        producers: {
          buckets: [{ key: "onera" }, { key: "isae-supaero", doc_count: 3 }],
        },
      },
    });
    await flush();
    expect(cardTitles(el)).toEqual(["ISAE", "ONERA"]);
    const counts = Array.from(
      el.querySelectorAll(".browse-card--producer .browse-card-meta")
    ).map((m) => m.textContent);
    expect(counts).toEqual(["3 Nuggets", ""]);
  });

  it("falls back to a built-in text when the empty-state string is missing", async () => {
    const config = makeConfig();
    config.labels.browse_no_producers = "";
    mounted = mountComponent(
      NuggetBrowseLanding,
      { aggregations: {} },
      providers(config, makeService())
    );
    await mounted.flush();
    expect(mounted.el.querySelector(".browse-empty")?.textContent?.trim()).toBe(
      "No producers in this catalogue yet."
    );
  });

  it("shows the producer's banner behind its logo, both served by Moodle", async () => {
    nameIsae();
    const { el, flush } = mountLanding({
      aggregations: producerBuckets(["isae-supaero", 1]),
    });
    await flush();
    const card = el.querySelector(".browse-card--producer")!;
    expect(card.querySelector(".browse-card-image")?.getAttribute("src")).toBe(
      `${MEDIA}&structure=isae-supaero&variant=banner&w=640`
    );
    const logo = card.querySelector(".browse-card-logo")!;
    expect(logo.getAttribute("src")).toBe(
      `${MEDIA}&structure=isae-supaero&variant=thumbnail&w=480`
    );
    expect(logo.getAttribute("alt")).toBe("ISAE");
    expect(card.querySelector(".browse-card-scrim")).not.toBeNull();
  });

  it("drops an image NaaS cannot serve: banner, then logo, then initials", async () => {
    nameIsae();
    const { el, flush } = mountLanding({
      aggregations: producerBuckets(["isae-supaero", 1]),
    });
    await flush();
    const card = el.querySelector(".browse-card--producer")!;
    card.querySelector(".browse-card-image")!.dispatchEvent(new Event("error"));
    await flush();
    expect(card.querySelector("img.browse-card-image")).toBeNull();
    expect(card.querySelector(".browse-card-logo")).not.toBeNull();
    expect(card.querySelector(".browse-card-image--empty")).toBeNull();

    card.querySelector(".browse-card-logo")!.dispatchEvent(new Event("error"));
    await flush();
    expect(card.querySelector("img")).toBeNull();
    expect(card.querySelector(".browse-card-scrim")).toBeNull();
    expect(
      card.querySelector(".browse-card-image--empty")?.textContent?.trim()
    ).toBe("ISA");
  });

  it("paints initials, or a question mark, when a producer has no image", async () => {
    // Too long for media.php, so no image is asked for.
    const longName = "x".repeat(130);
    const longHash = "a".repeat(130);
    const { el, flush } = mountLanding({
      aggregations: producerBuckets([longName, 2], [longHash, 1]),
    });
    await flush();
    const cards = el.querySelectorAll(".browse-card--producer");
    expect(
      cards[0].querySelector(".browse-card-image--empty")?.textContent?.trim()
    ).toBe("XXX");
    expect(
      cards[1].querySelector(".browse-card-image--empty")?.textContent?.trim()
    ).toBe("?");
    expect(cards[1].hasAttribute("title")).toBe(false);
    expect(cards[1].querySelector(".browse-card-title")).toBeNull();
    expect(cards[1].querySelector(".browse-card-logo")).toBeNull();
  });

  it("never shows a hash NaaS sent as a name", async () => {
    mergeCatalogueLabels({
      structures: {
        s1: { acronym: "0123456789abcdef0123", name: "Institute" },
      },
    });
    const { el, flush } = mountLanding({
      aggregations: producerBuckets(["s1", 1]),
    });
    await flush();
    expect(cardTitles(el)).toEqual(["Institute"]);
    expect(el.querySelector(".browse-card-name")).toBeNull();
  });

  it("repaints when the aggregations change", async () => {
    nameIsae();
    const { el, props, flush } = mountLanding({
      aggregations: producerBuckets(["isae-supaero", 2]),
    });
    await flush();
    props.aggregations = {};
    await flush();
    expect(cardTitles(el)).toEqual([]);
    expect(
      el.querySelector(".browse-card--all .browse-card-meta")?.textContent
    ).toBe("");
  });
});
