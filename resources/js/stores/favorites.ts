import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { favoritesApi, type FavoriteKind } from '@/api/favorites';

const KINDS: FavoriteKind[] = ['product', 'course', 'workshop'];
const empty = (): Record<FavoriteKind, Set<string>> => ({ product: new Set(), course: new Set(), workshop: new Set() });

/** Saved product, course and workshop UUIDs, so hearts know their state without extra requests */
export const useFavoritesStore = defineStore('favorites', () => {
    const ids = ref(empty());
    const countOf = (kind: FavoriteKind) => ids.value[kind].size;
    const count = computed(() => KINDS.reduce((n, k) => n + ids.value[k].size, 0));

    const has = (uuid: string, kind: FavoriteKind = 'product') => ids.value[kind].has(uuid);

    async function load(isAuthenticated: boolean) {
        if (!isAuthenticated) {
            ids.value = empty();
            return;
        }
        const lists = await Promise.all(KINDS.map((k) => favoritesApi.ids(k).catch(() => [] as string[])));
        const next = empty();
        KINDS.forEach((k, i) => (next[k] = new Set(lists[i])));
        ids.value = next;
    }

    function set(kind: FavoriteKind, uuid: string, on: boolean) {
        const next = new Set(ids.value[kind]);
        if (on) next.add(uuid);
        else next.delete(uuid);
        ids.value = { ...ids.value, [kind]: next };
    }

    /** Optimistic: the heart flips at once and rolls back on error */
    async function toggle(uuid: string, kind: FavoriteKind = 'product'): Promise<boolean> {
        const was = has(uuid, kind);
        set(kind, uuid, !was);
        try {
            await (was ? favoritesApi.remove(uuid, kind) : favoritesApi.add(uuid, kind));
            return !was;
        } catch (e) {
            set(kind, uuid, was);
            throw e;
        }
    }

    return { ids, count, countOf, has, load, toggle };
});
