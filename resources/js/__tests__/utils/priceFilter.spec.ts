import { describe, expect, it } from "vitest";
import { PRICE_LIMITS, hasPrice, inPriceLimits, parseAmount, priceQuery, readPrice } from "@/utils/priceFilter";

describe("readPrice", () => {
    it("reads a range with its currency", () => {
        expect(
            readPrice({ currency: "EUR", price_min: "10", price_max: "25,50" }),
        ).toEqual({ currency: "EUR", price_min: "10", price_max: "25.50" });
    });

    it("ignores a range without a currency, because prices are not converted", () => {
        expect(readPrice({ price_min: "10" })).toEqual({});
        expect(readPrice({ currency: "GBP", price_min: "10" })).toEqual({});
    });

    it("drops amounts that are not prices", () => {
        expect(
            readPrice({ currency: "UAH", price_min: "-5", price_max: "1e3" }),
        ).toEqual({
            currency: "UAH",
            price_min: undefined,
            price_max: undefined,
        });
        expect(readPrice({ currency: "UAH", price_min: ["10", "20"] })).toEqual(
            { currency: "UAH", price_min: undefined, price_max: undefined },
        );
    });
});

describe("priceQuery / hasPrice", () => {
    it("leaves empty bounds out of the URL", () => {
        expect(
            priceQuery({ currency: "USD", price_min: "", price_max: "40" }),
        ).toEqual({ currency: "USD", price_min: undefined, price_max: "40" });
    });

    it("treats a currency alone as an active filter", () => {
        expect(hasPrice({ currency: "EUR" })).toBe(true);
        expect(hasPrice({})).toBe(false);
    });

    it("keeps the converted mode in the URL", () => {
        expect(readPrice({ currency: "UAH", price_max: "1000", convert: "1" })).toEqual({ currency: "UAH", price_max: "1000", convert: "1" });
        expect(priceQuery({ currency: "UAH", convert: "1" })).toEqual({ currency: "UAH", price_min: undefined, price_max: undefined, convert: "1" });
        expect(readPrice({ currency: "UAH", convert: "yes" })).toEqual({ currency: "UAH" });
    });
});

describe("price limits", () => {
    it("match the backend: 1 to 1000 EUR and USD, 1 to 50000 UAH", () => {
        expect(PRICE_LIMITS).toEqual({ EUR: { min: 1, max: 1000 }, USD: { min: 1, max: 1000 }, UAH: { min: 1, max: 50000 } });
    });

    it("are inclusive", () => {
        expect(inPriceLimits("1000", "EUR")).toBe(true);
        expect(inPriceLimits("1000.01", "EUR")).toBe(false);
        expect(inPriceLimits("1", "USD")).toBe(true);
        expect(inPriceLimits("0", "USD")).toBe(false);
        expect(inPriceLimits("50000", "UAH")).toBe(true);
        expect(inPriceLimits("50001", "UAH")).toBe(false);
    });

    it("drop bounds outside the limits from a URL, keeping the rest", () => {
        expect(readPrice({ currency: "EUR", price_min: "0", price_max: "1001" })).toEqual({ currency: "EUR", price_min: undefined, price_max: undefined });
        expect(readPrice({ currency: "UAH", price_max: "50000", convert: "1" })).toEqual({ currency: "UAH", price_min: undefined, price_max: "50000", convert: "1" });
    });
});

describe("parseAmount and readPrice agree on the format", () => {
    it.each([
        ["10.55", "10.55"],
        ["10,5", "10.5"],
        ["1", "1"],
    ])('keeps "%s" as %s', (value, kept) => {
        expect(parseAmount(value)).toBe(kept);
        expect(readPrice({ currency: "EUR", price_max: value }).price_max).toBe(kept);
    });

    it.each(["10.555", "0x10", "1e3", "1.", "-5", ""])('drops "%s"', (value) => {
        expect(parseAmount(value)).toBeUndefined();
        expect(readPrice({ currency: "EUR", price_max: value }).price_max).toBeUndefined();
    });

    it('keeps the format of "0.99" but drops it from a URL as below the limit', () => {
        expect(parseAmount("0.99")).toBe("0.99");
        expect(readPrice({ currency: "EUR", price_max: "0.99" }).price_max).toBeUndefined();
    });
});
