import { http } from './http';
import type { CourseCard } from '@/types/course';
import type { Product } from '@/types/product';
import type { Paginated } from '@/types/user';
import type { WorkshopCard } from '@/types/workshop';

/** What can be saved; products use /me/favorites, the others their own sub-path */
export type FavoriteKind = 'product' | 'course' | 'workshop';

const base = (kind: FavoriteKind) => (kind === 'product' ? '/me/favorites' : `/me/favorites/${kind}s`);

export const favoritesApi = {
    ids: (kind: FavoriteKind = 'product') => http.get<{ data: string[] }>(`${base(kind)}/ids`).then((r) => r.data.data),
    async list(page = 1): Promise<Paginated<Product>> {
        const { data } = await http.get<Paginated<Product>>('/me/favorites', { params: { page } });
        return data;
    },
    async courses(page = 1): Promise<Paginated<CourseCard>> {
        const { data } = await http.get<Paginated<CourseCard>>('/me/favorites/courses', { params: { page } });
        return data;
    },
    async workshops(page = 1): Promise<Paginated<WorkshopCard>> {
        const { data } = await http.get<Paginated<WorkshopCard>>('/me/favorites/workshops', { params: { page } });
        return data;
    },
    add: (uuid: string, kind: FavoriteKind = 'product') => http.put(`${base(kind)}/${uuid}`),
    remove: (uuid: string, kind: FavoriteKind = 'product') => http.delete(`${base(kind)}/${uuid}`),
};
