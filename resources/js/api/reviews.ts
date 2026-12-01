import { http } from './http';
import type { Review, ReviewPage, ReviewTargetType, SimplePage } from '@/types/review';

export const reviewsApi = {
    async forTarget(type: ReviewTargetType, uuid: string, page = 1): Promise<ReviewPage> {
        const { data } = await http.get<ReviewPage>('/reviews', { params: { type, uuid, page } });
        return data;
    },
    save: (type: ReviewTargetType, uuid: string, rating: number, body: string | null) =>
        http.post<{ data: Review }>('/reviews', { type, uuid, rating, body }).then((r) => r.data.data),
    remove: (uuid: string) => http.delete(`/reviews/${uuid}`),

    // Maker
    async mine(params: { page?: number; unanswered?: boolean } = {}): Promise<SimplePage<Review>> {
        const { data } = await http.get<SimplePage<Review>>('/me/maker-reviews', { params: { page: params.page, unanswered: params.unanswered ? 1 : undefined } });
        return data;
    },
    reply: (uuid: string, reply: string) => http.put<{ data: Review }>(`/me/maker-reviews/${uuid}/reply`, { reply }).then((r) => r.data.data),
    deleteReply: (uuid: string) => http.delete<{ data: Review }>(`/me/maker-reviews/${uuid}/reply`).then((r) => r.data.data),

    // Administration
    async admin(params: { page?: number; status?: 'published' | 'hidden' | '' } = {}): Promise<SimplePage<Review>> {
        const { data } = await http.get<SimplePage<Review>>('/admin/reviews', { params: { page: params.page, status: params.status || undefined } });
        return data;
    },
    hide: (uuid: string, reason: string) => http.post<{ data: Review }>(`/admin/reviews/${uuid}/hide`, { reason }).then((r) => r.data.data),
    restore: (uuid: string) => http.post<{ data: Review }>(`/admin/reviews/${uuid}/restore`).then((r) => r.data.data),
};
