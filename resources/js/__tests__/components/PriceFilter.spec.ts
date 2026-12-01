import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import PriceFilter from "@/components/catalog/PriceFilter.vue";
import type { PriceRange } from "@/types/product";

const ranges: PriceRange[] = [
    {
        currency: "EUR",
        count: 12,
        min_amount_minor: 900,
        max_amount_minor: 12050,
    },
    {
        currency: "UAH",
        count: 3,
        min_amount_minor: 25000,
        max_amount_minor: 90000,
    },
];

const mountFilter = (
    props: Partial<{ ranges: PriceRange[]; value: object }> = {},
) => mount(PriceFilter, { props: { ranges, value: {}, ...props } });

describe("PriceFilter", () => {
    it("defaults to the most common currency and shows its real bounds", () => {
        const w = mountFilter();
        const [from, to] = w.findAll("input");

        expect(w.find("select").element.value).toBe("");
        expect(w.find("option").text()).toBe("EUR");
        expect(from!.attributes("placeholder")).toBe("від 9");
        expect(to!.attributes("placeholder")).toBe("до 121"); // rounded up so the top item stays inside
        expect(w.text()).toContain("Ціни не конвертуються");
    });

    it("switches placeholders with the currency", async () => {
        const w = mountFilter();
        await w.find("select").setValue("UAH");

        expect(w.findAll("input")[0]!.attributes("placeholder")).toBe(
            "від 250",
        );
    });

    it("shows the only currency as text instead of a select", () => {
        const w = mountFilter({ ranges: [ranges[0]!] });

        expect(w.find("select").exists()).toBe(false);
        expect(w.text()).toContain("EUR");
    });

    it("emits the range with a currency, accepting a decimal comma", async () => {
        const w = mountFilter();
        const [from, to] = w.findAll("input");
        await from!.setValue("10");
        await to!.setValue("25,5");
        await w.find("form").trigger("submit");

        expect(w.emitted("apply")).toEqual([
            [{ currency: "EUR", price_min: "10", price_max: "25.5" }],
        ]);
    });

    it('refuses a range where "from" is above "to"', async () => {
        const w = mountFilter();
        const [from, to] = w.findAll("input");
        await from!.setValue("90");
        await to!.setValue("10");
        await w.find("form").trigger("submit");

        expect(w.emitted("apply")).toBeUndefined();
        expect(w.find('[role="alert"]').text()).toBe(
            "Ціна «від» має бути не більшою за «до».",
        );
        expect(from!.attributes("aria-invalid")).toBe("true");
    });

    it("refuses text that is not a number", async () => {
        const w = mountFilter();
        await w.findAll("input")[0]!.setValue("дешево");
        await w.find("form").trigger("submit");

        expect(w.emitted("apply")).toBeUndefined();
        expect(w.find('[role="alert"]').exists()).toBe(true);
    });

    it("fills in an active filter and clears it", async () => {
        const w = mountFilter({ value: { currency: "UAH", price_min: "300" } });

        expect(w.find("select").element.value).toBe("UAH");
        expect(w.findAll("input")[0]!.element.value).toBe("300");

        await w.find('button[type="button"]').trigger("click");
        expect(w.emitted("apply")).toEqual([[{}]]);
    });

    it("renders nothing when the catalog is empty", () => {
        expect(mountFilter({ ranges: [] }).find("form").exists()).toBe(false);
    });
});
