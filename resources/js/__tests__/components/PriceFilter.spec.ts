import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import PriceFilter from "@/components/catalog/PriceFilter.vue";
import { useCurrencyStore } from "@/stores/currency";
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
        expect(to!.attributes("placeholder")).toBe("до 121"); // rounded up so the top item stays inside (never above the currency's limit)
        expect(w.text()).toContain("лише в обраній валюті");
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

    describe("amount format", () => {
        async function submitTo(value: string) {
            const w = mountFilter();
            await w.findAll("input")[1]!.setValue(value);
            await w.find("form").trigger("submit");
            return w;
        }
        const formatError = "Вкажіть ціну числом, не більше двох знаків після коми, наприклад 25 або 25,50.";

        it('accepts "10.55"', async () => {
            expect((await submitTo("10.55")).emitted("apply")).toEqual([[{ currency: "EUR", price_max: "10.55" }]]);
        });

        it('accepts "10,5" as 10.5', async () => {
            expect((await submitTo("10,5")).emitted("apply")).toEqual([[{ currency: "EUR", price_max: "10.5" }]]);
        });

        it('accepts "1"', async () => {
            expect((await submitTo("1")).emitted("apply")).toEqual([[{ currency: "EUR", price_max: "1" }]]);
        });

        it.each(["10.555", "0x10", "1e3", "1.", "-5", "10 abc"])('refuses "%s" with the format message', async (value) => {
            const w = await submitTo(value);
            expect(w.emitted("apply")).toBeUndefined();
            expect(w.find('[role="alert"]').text()).toBe(formatError);
            expect(w.findAll("input")[1]!.attributes("aria-invalid")).toBe("true");
        });

        it('refuses "0.99" as below the limit', async () => {
            const w = await submitTo("0.99");
            expect(w.emitted("apply")).toBeUndefined();
            expect(w.find('[role="alert"]').text()).toBe("Від 1 до 1000 EUR.");
        });
    });

    describe("limits per currency", () => {
        async function submitRange(currency: "EUR" | "USD" | "UAH", from: string, to: string) {
            const w = mountFilter({ ranges: [{ currency, count: 1, min_amount_minor: 100, max_amount_minor: 100000 }] });
            const [lo, hi] = w.findAll("input");
            await lo!.setValue(from);
            await hi!.setValue(to);
            await w.find("form").trigger("submit");
            return w;
        }

        it("accepts 1000 EUR", async () => {
            const w = await submitRange("EUR", "1", "1000");
            expect(w.emitted("apply")).toEqual([[{ currency: "EUR", price_min: "1", price_max: "1000" }]]);
            expect(w.find('[role="alert"]').exists()).toBe(false);
        });

        it("refuses 1001 EUR with a message next to the field and sends nothing", async () => {
            const w = await submitRange("EUR", "", "1001");
            expect(w.emitted("apply")).toBeUndefined();
            const alert = w.find('[role="alert"]');
            expect(alert.text()).toBe("Від 1 до 1000 EUR.");
            expect(w.findAll("input")[1]!.attributes("aria-describedby")).toBe(alert.attributes("id"));
        });

        it("refuses 0", async () => {
            const w = await submitRange("EUR", "0", "");
            expect(w.emitted("apply")).toBeUndefined();
            expect(w.find('[role="alert"]').text()).toBe("Від 1 до 1000 EUR.");
        });

        it("accepts 50000 UAH", async () => {
            const w = await submitRange("UAH", "", "50000");
            expect(w.emitted("apply")).toEqual([[{ currency: "UAH", price_max: "50000" }]]);
        });

        it("refuses 50001 UAH", async () => {
            const w = await submitRange("UAH", "", "50001");
            expect(w.emitted("apply")).toBeUndefined();
            expect(w.find('[role="alert"]').text()).toBe("Від 1 до 50000 UAH.");
        });

        it("accepts 1000 USD", async () => {
            const w = await submitRange("USD", "", "1000");
            expect(w.emitted("apply")).toEqual([[{ currency: "USD", price_max: "1000" }]]);
        });

        it("refuses 1001 USD", async () => {
            const w = await submitRange("USD", "1001", "");
            expect(w.emitted("apply")).toBeUndefined();
            expect(w.find('[role="alert"]').text()).toBe("Від 1 до 1000 USD.");
        });

        it("caps the placeholder at the limit when listings cost more", () => {
            const w = mountFilter({ ranges: [{ currency: "EUR", count: 1, min_amount_minor: 900, max_amount_minor: 150000 }] });
            expect(w.findAll("input")[1]!.attributes("placeholder")).toBe("до 1000");
        });

        it("caps the converted placeholder at the limit of its currency", () => {
            const store = useCurrencyStore();
            store.rates = { base: "UAH", rates: { UAH: 1, EUR: 50, USD: 40 }, date: "2026-12-15", source: "NBU" };
            store.display = "UAH";
            // 2000 EUR = 100000 UAH, above the 50000 UAH limit
            const w = mountFilter({ ranges: [{ currency: "EUR", count: 1, min_amount_minor: 900, max_amount_minor: 200000 }, ranges[1]!] });
            expect(w.find("option").text()).toBe("≈ UAH, усі валюти");
            expect(w.findAll("input")[1]!.attributes("placeholder")).toBe("до 50000");
        });

        it("raises a free listing's lower bound to the minimum", () => {
            const w = mountFilter({ ranges: [{ currency: "UAH", count: 1, min_amount_minor: 0, max_amount_minor: 90000 }] });
            expect(w.findAll("input")[0]!.attributes("placeholder")).toBe("від 1");
        });

        it("shows the limits' full range when every price is above the limit", () => {
            const w = mountFilter({ ranges: [{ currency: "EUR", count: 2, min_amount_minor: 150000, max_amount_minor: 300000 }] });
            const [from, to] = w.findAll("input");
            expect(from!.attributes("placeholder")).toBe("від 1");
            expect(to!.attributes("placeholder")).toBe("до 1000");
        });

        it("shows the limits' full range in the converted mode when every price is above the limit", () => {
            const store = useCurrencyStore();
            store.rates = { base: "UAH", rates: { UAH: 1, EUR: 50, USD: 40 }, date: "2026-12-15", source: "NBU" };
            store.display = "UAH";
            // Lowest: 1500 EUR = 75000 UAH, above the 50000 UAH limit
            const w = mountFilter({
                ranges: [
                    { currency: "EUR", count: 1, min_amount_minor: 150000, max_amount_minor: 300000 },
                    { currency: "USD", count: 1, min_amount_minor: 200000, max_amount_minor: 250000 },
                ],
            });
            const [from, to] = w.findAll("input");
            expect(w.find("option").text()).toBe("≈ UAH, усі валюти");
            expect(from!.attributes("placeholder")).toBe("від 1");
            expect(to!.attributes("placeholder")).toBe("до 50000");
        });

        it("shows the limits' full range when every listing is free", () => {
            const w = mountFilter({ ranges: [{ currency: "EUR", count: 3, min_amount_minor: 0, max_amount_minor: 0 }] });
            const [from, to] = w.findAll("input");
            expect(from!.attributes("placeholder")).toBe("від 1");
            expect(to!.attributes("placeholder")).toBe("до 1000");
        });

        it.each([100000, 100050])("shows the full range when the lowest price (%i minor) rounds to the max", (lowest) => {
            const w = mountFilter({ ranges: [{ currency: "EUR", count: 2, min_amount_minor: lowest, max_amount_minor: 150000 }] });
            const [from, to] = w.findAll("input");
            expect(from!.attributes("placeholder")).toBe("від 1");
            expect(to!.attributes("placeholder")).toBe("до 1000");
        });

        it("shows the full range when the highest price rounds to the min", () => {
            const w = mountFilter({ ranges: [{ currency: "EUR", count: 2, min_amount_minor: 1, max_amount_minor: 100 }] });
            const [from, to] = w.findAll("input");
            expect(from!.attributes("placeholder")).toBe("від 1");
            expect(to!.attributes("placeholder")).toBe("до 1000");
        });

        it("keeps a range that crosses the max, capped at it", () => {
            const w = mountFilter({ ranges: [{ currency: "EUR", count: 2, min_amount_minor: 99999, max_amount_minor: 150000 }] });
            const [from, to] = w.findAll("input");
            expect(from!.attributes("placeholder")).toBe("від 999");
            expect(to!.attributes("placeholder")).toBe("до 1000");
        });

        it("checks the converted range against the currency it is sent in", async () => {
            const store = useCurrencyStore();
            store.rates = { base: "UAH", rates: { UAH: 1, EUR: 50, USD: 40 }, date: "2026-12-15", source: "NBU" };
            store.display = "UAH";
            const w = mountFilter();
            await w.findAll("input")[1]!.setValue("5000"); // above 1000 EUR, fine in UAH
            await w.find("form").trigger("submit");

            expect(w.emitted("apply")).toEqual([[{ currency: "UAH", price_max: "5000", convert: "1" }]]);
        });
    });

    describe("a link with convert=1", () => {
        const link = { currency: "UAH", price_max: "1000", convert: "1" } as const;

        it("without a display currency or rates shows the link's currency and keeps the range", async () => {
            const w = mountFilter({ value: link });

            expect(w.find("select").element.value).toBe("UAH");
            expect(w.findAll("option").map((o) => o.text())).not.toContain("approx");
            expect(w.findAll("input")[1]!.element.value).toBe("1000");

            await w.find("form").trigger("submit");
            expect(w.emitted("apply")).toEqual([[{ currency: "UAH", price_max: "1000", convert: "1" }]]);
        });

        it("stays in its own currency for a visitor who shows prices in EUR", async () => {
            const store = useCurrencyStore();
            store.rates = { base: "UAH", rates: { UAH: 1, EUR: 50, USD: 40 }, date: "2026-12-15", source: "NBU" };
            store.display = "EUR";
            const w = mountFilter({ value: link });

            expect(w.find("select").element.value).toBe("");
            expect(w.find("option").text()).toBe("≈ UAH, усі валюти");
            expect(w.text()).not.toContain("≈ EUR");
            // Bounds in UAH: lowest 250 ₴, highest 120.50 EUR = 6025 ₴
            expect(w.findAll("input")[1]!.attributes("placeholder")).toBe("до 6025");

            await w.find("form").trigger("submit");
            expect(w.emitted("apply")).toEqual([[{ currency: "UAH", price_max: "1000", convert: "1" }]]);
        });

        it("gets its approximate mode back when rates arrive after the page", async () => {
            const store = useCurrencyStore();
            store.display = "EUR";
            const w = mountFilter({ value: link });
            expect(w.find("select").element.value).toBe("UAH");

            store.rates = { base: "UAH", rates: { UAH: 1, EUR: 50, USD: 40 }, date: "2026-12-15", source: "NBU" };
            await w.vm.$nextTick();
            expect(w.find("option").text()).toBe("≈ UAH, усі валюти");
            expect(w.find("select").element.value).toBe("");

            await w.find("form").trigger("submit");
            expect(w.emitted("apply")).toEqual([[{ currency: "UAH", price_max: "1000", convert: "1" }]]);
        });

        it("drops convert once the visitor picks another exact currency", async () => {
            const w = mountFilter({ value: link });
            await w.find("select").setValue("EUR");
            await w.find("form").trigger("submit");

            expect(w.emitted("apply")).toEqual([[{ currency: "EUR", price_max: "1000" }]]);
        });
    });

    it("renders nothing when the catalog is empty", () => {
        expect(mountFilter({ ranges: [] }).find("form").exists()).toBe(false);
    });

    describe("in the visitor's currency", () => {
        function withDisplay(display: "UAH" | null) {
            const store = useCurrencyStore();
            // 1 EUR = 50 UAH
            store.rates = { base: "UAH", rates: { UAH: 1, EUR: 50, USD: 40 }, date: "2026-12-15", source: "NBU" };
            store.display = display;
        }

        it("offers an approximate range over all currencies first, with converted bounds", () => {
            withDisplay("UAH");
            const w = mountFilter();
            const [from, to] = w.findAll("input");

            expect(w.findAll("option").map((o) => o.text())).toEqual(["≈ UAH, усі валюти", "EUR", "UAH"]);
            // Lowest: 250 ₴ (below 9 EUR = 450 ₴); highest: 120.50 EUR = 6025 ₴ (above 900 ₴)
            expect(from!.attributes("placeholder")).toBe("від 250");
            expect(to!.attributes("placeholder")).toBe("до 6025");
            expect(w.text()).toContain("перераховано за курсом НБУ");
        });

        it("emits a converted range", async () => {
            withDisplay("UAH");
            const w = mountFilter();
            await w.findAll("input")[1]!.setValue("1000");
            await w.find("form").trigger("submit");

            expect(w.emitted("apply")).toEqual([[{ currency: "UAH", price_max: "1000", convert: "1" }]]);
        });

        it("keeps the converted mode of an active filter and leaves exact currencies available", () => {
            withDisplay("UAH");
            const w = mountFilter({ value: { currency: "UAH", price_min: "100", convert: "1" } });

            expect(w.find("select").element.value).toBe("");
            expect(w.findAll("input")[0]!.element.value).toBe("100");
        });

        it("stays per currency without a display currency", () => {
            withDisplay(null);
            expect(mountFilter().findAll("option").map((o) => o.text())).toEqual(["EUR", "UAH"]);
        });
    });
});
