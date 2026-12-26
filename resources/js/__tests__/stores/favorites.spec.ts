import { beforeEach, describe, expect, it, vi } from "vitest";
import { favoritesApi } from "@/api/favorites";
import { useFavoritesStore } from "@/stores/favorites";

vi.mock("@/api/favorites", () => ({
    favoritesApi: { ids: vi.fn(), add: vi.fn(), remove: vi.fn() },
}));
const api = vi.mocked(favoritesApi);

describe("favorites store", () => {
    beforeEach(() => {
        api.ids.mockImplementation(
            async (kind = "product") =>
                ({ product: ["p1", "p2"], course: ["c1"], workshop: [] })[kind],
        );
        api.add.mockResolvedValue({} as never);
        api.remove.mockResolvedValue({} as never);
    });

    it("loads products, courses and workshops separately", async () => {
        const store = useFavoritesStore();
        await store.load(true);

        expect(store.has("p1")).toBe(true);
        expect(store.has("c1", "course")).toBe(true);
        expect(store.has("c1")).toBe(false);
        expect([
            store.count,
            store.countOf("product"),
            store.countOf("workshop"),
        ]).toEqual([3, 2, 0]);
    });

    it("keeps the other lists when one of them fails to load", async () => {
        api.ids.mockImplementation(async (kind = "product") => {
            if (kind === "course") throw new Error("offline");
            return kind === "product" ? ["p1"] : ["w1"];
        });
        const store = useFavoritesStore();
        await store.load(true);

        expect([
            store.countOf("product"),
            store.countOf("course"),
            store.countOf("workshop"),
        ]).toEqual([1, 0, 1]);
    });

    it("forgets everything for guests without asking the API", async () => {
        const store = useFavoritesStore();
        await store.load(true);
        api.ids.mockClear();
        await store.load(false);

        expect(store.count).toBe(0);
        expect(api.ids).not.toHaveBeenCalled();
    });

    it("flips the heart at once and saves in the background", async () => {
        const store = useFavoritesStore();
        const saving = store.toggle("w9", "workshop");

        expect(store.has("w9", "workshop")).toBe(true); // before the request finishes
        await expect(saving).resolves.toBe(true);
        expect(api.add).toHaveBeenCalledWith("w9", "workshop");

        await store.toggle("w9", "workshop");
        expect(api.remove).toHaveBeenCalledWith("w9", "workshop");
        expect(store.has("w9", "workshop")).toBe(false);
    });

    it("rolls back when saving fails", async () => {
        api.add.mockRejectedValueOnce(new Error("429"));
        const store = useFavoritesStore();

        await expect(store.toggle("p7")).rejects.toThrow("429");
        expect(store.has("p7")).toBe(false);
    });
});
