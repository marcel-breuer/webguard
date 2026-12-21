import { error } from "@sveltejs/kit";
import type { ApiEnvelope } from "#lib/api/models.ts";

export interface NotificationChannelConfig {
    enabled: boolean;
    webhook_url?: string;
    bot_token?: string;
    chat_id?: string;
    url?: string;
    address?: string;
    verified?: boolean;
}

export interface NotificationSettings {
    quiet_hours: { enabled: boolean; starts_at: string; ends_at: string; timezone: string; channels: string[] };
    notification_channels: Record<string, NotificationChannelConfig>;
    monitoring_digest_enabled: boolean;
    monitoring_digest_frequency: "daily" | "weekly" | "monthly";
    unread_notifications_reminder_enabled: boolean;
    unread_notifications_reminder_frequency: "daily" | "weekly" | "monthly";
}

export async function load({ fetch }) {
    const [response, phoneResponse] = await Promise.all([fetch(
        "/api/profile/notification-settings",
        {
            headers: { Accept: "application/json" },
        },
    ), fetch("/api/profile/phone-number", { headers: { Accept: "application/json" } })]);

    if (!response.ok) {
        error(response.status, "Notification settings could not be loaded.");
    }

    if (!phoneResponse.ok) error(phoneResponse.status, "Phone settings could not be loaded.");
    return {
        settings: ((await response.json()) as ApiEnvelope<NotificationSettings>)
            .data,
        phone: ((await phoneResponse.json()) as ApiEnvelope<{ verified: boolean; last_four: string | null }>).data,
    };
}
