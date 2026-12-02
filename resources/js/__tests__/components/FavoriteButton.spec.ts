import { mount } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import FavoriteButton from "@/components/products/FavoriteButton.vue";
import { favoritesApi } from "@/api/favorites";
import { useFavoritesStore } from "@/stores/favorites";
import { flush, makeRouter, signIn } from "../helpers";

vi.mock("@/api/favorites", () => ({
    favoritesApi: { ids: vi.fn(), add: vi.fn(), remove: vi.fn() },
}));
const api = vi.mocked(favoritesApi);

async function mountButton(props: Record<string, unknown> = {}) {
    const router = makeRouter("/course/vyshyvka");
    await router.isReady();
    const wrapper = mount(FavoriteButton, {
        props: { uuid: "c1", name: "Вишивка", kind: "course", ...props },
        global: { plugins: [router] },
    });

    return { wrapper, router };
}

describe("FavoriteButton", () => {
    beforeEach(() => {
        api.add.mockResolvedValue({} as never);
    });

    it("sends guests to sign in and back to the same page", async () => {
        const { wrapper, router } = await mountButton();
        await wrapper.trigger("click");
        await flush();

        expect(router.currentRoute.value.name).toBe("login");
        expect(router.currentRoute.value.query.redirect).toBe(
            "/course/vyshyvka",
        );
        expect(api.add).not.toHaveBeenCalled();
    });

    it("saves a course for a signed-in user and says so to screen readers", async () => {
        signIn();
        const { wrapper } = await mountButton();
        expect(wrapper.attributes("aria-pressed")).toBe("false");

        await wrapper.trigger("click");
        await flush();

        expect(api.add).toHaveBeenCalledWith("c1", "course");
        expect(wrapper.attributes("aria-pressed")).toBe("true");
        expect(useFavoritesStore().has("c1", "course")).toBe(true);
    });

    it("marks the button when saving fails", async () => {
        signIn();
        api.add.mockRejectedValueOnce(new Error("offline"));
        const { wrapper } = await mountButton();
        await wrapper.trigger("click");
        await flush();

        expect(wrapper.attributes("aria-pressed")).toBe("false");
        expect(wrapper.classes()).toContain("ring-kalyna");
    });
});
