import { describe, expect, it } from "vitest";
import { hasPrice, priceQuery, readPrice } from "@/utils/priceFilter";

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
