import { http } from './http';
import type { AppNotification, NotificationChannel, NotificationPage, NotificationPreference, NotificationType } from '@/types/notification';

export const notificationsApi = {
    async list(params: { page?: number; unread?: boolean } = {}): Promise<NotificationPage> {
        const { data } = await http.get<NotificationPage>('/me/notifications', { params: { page: params.page, unread: params.unread ? 1 : undefined } });
        return data;
    },
    unreadCount: () => http.get<{ data: { unread: number } }>('/me/notifications/unread-count').then((r) => r.data.data.unread),
    read: (id: string) => http.post<{ data: AppNotification }>(`/me/notifications/${id}/read`).then((r) => r.data.data),
    readAll: () => http.post('/me/notifications/read-all'),
    preferences: () => http.get<{ data: NotificationPreference[] }>('/me/notification-preferences').then((r) => r.data.data),
    savePreferences: (preferences: Partial<Record<NotificationType, Partial<Record<NotificationChannel, boolean>>>>) =>
        http.put<{ data: NotificationPreference[] }>('/me/notification-preferences', { preferences }).then((r) => r.data.data),
};
