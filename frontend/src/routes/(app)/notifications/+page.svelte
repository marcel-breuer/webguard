<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { Field, FieldLabel } from "#lib/components/ui/field/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { formatDateTime, formatLocale, formatNumber } from "#lib/i18n/format.ts";
    import { goto } from "$app/navigation";
    import { page } from "$app/state";
    import { translate } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import * as DropdownMenu from "#lib/components/ui/dropdown-menu/index.ts";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import Select from "#lib/components/Select.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import MoreHorizontalIcon from "@lucide/svelte/icons/more-horizontal";
    import type { NotificationEntry, NotificationInboxMeta } from "./+page.server";

    interface Props { data: { entries: NotificationEntry[]; meta: NotificationInboxMeta }; }
    let { data }: Props = $props();
    let entries = $state<NotificationEntry[]>([]);
    let meta = $state<NotificationInboxMeta>({ next_cursor: null, has_more: false, unread_count: 0 });
    let showRead = $state(false);
    let eventType = $state("");
    let loading = $state(false);
    let markingAllRead = $state(false);
    let markingRead = $state<string | null>(null);
    let errorMessage = $state("");

    function publishUnreadNotificationCount(count: number): void {
        window.dispatchEvent(new CustomEvent("webguard:notifications-count", { detail: count }));
    }

    $effect(() => {
        entries = data.entries;
        meta = data.meta;
    });

    const eventLabels: Record<string, string> = {
        incident: "Incident",
        recovery: "Recovery",
        maintenance: "Maintenance",
        performance_degraded: "Performance Degraded",
        performance_recovered: "Performance Recovered",
        ssl_expiring: "SSL Expiring",
        ssl_expired: "SSL Expired",
        domain_expiring: "Domain Expiring",
        domain_expired: "Domain Expired",
        delivery_failure: "Delivery Failure",
        degraded: "Degraded",
    };

    const eventTypes = [
        ["", "All events"],
        ["incident", "Incidents"],
        ["recovery", "Recoveries"],
        ["maintenance", "Maintenance"],
        ["performance_degraded", "Performance degraded"],
        ["performance_recovered", "Performance recovered"],
        ["ssl_expiring", "SSL expiring"],
        ["ssl_expired", "SSL expired"],
        ["domain_expiring", "Domain expiring"],
        ["domain_expired", "Domain expired"],
        ["delivery_failure", "Delivery failures"],
    ] as const;

    function formatDate(value: string | null): string {
        return formatDateTime(value, "Unknown time");
    }

    function notificationSubtitle(): string {
        const template = meta.unread_count === 1
            ? ":count unread notification across your accessible monitorings."
            : ":count unread notifications across your accessible monitorings.";

        return translate(template, page.data.locale, page.data.messages)
            .replace(":count", formatNumber(meta.unread_count));
    }

    function eventLabel(entry: NotificationEntry): string {
        const label = eventLabels[entry.event_type] ?? entry.event_type.toLowerCase().split("_").map((word) => word[0]?.toUpperCase() + word.slice(1)).join(" ");

        return translate(label, page.data.locale, page.data.messages);
    }

    function displayDayKey(value: string | null): string {
        if (!value) return "unknown";
        const date = new Date(value);
        return Number.isNaN(date.getTime()) ? "unknown" : new Intl.DateTimeFormat(formatLocale(), { year: "numeric", month: "2-digit", day: "2-digit" }).format(date);
    }

    function dayLabel(value: string | null): string {
        if (!value) return translate("Unknown date", page.data.locale, page.data.messages);
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return translate("Unknown date", page.data.locale, page.data.messages);
        const today = new Date();
        const yesterday = new Date();
        yesterday.setDate(today.getDate() - 1);
        const key = displayDayKey(value) === displayDayKey(today.toISOString()) ? "Today" : displayDayKey(value) === displayDayKey(yesterday.toISOString()) ? "Yesterday" : null;

        return key ? translate(key, page.data.locale, page.data.messages) : new Intl.DateTimeFormat(formatLocale(), { dateStyle: "full" }).format(date);
    }

    function groups(): Array<{ key: string; label: string; entries: NotificationEntry[] }> {
        const byDay = new Map<string, { key: string; label: string; entries: NotificationEntry[] }>();
        for (const entry of entries) {
            const key = displayDayKey(entry.occurred_at);
            let group = byDay.get(key);
            if (!group) { group = { key, label: dayLabel(entry.occurred_at), entries: [] }; byDay.set(key, group); }
            group.entries.push(entry);
        }
        return [...byDay.values()];
    }

    function hasTechnicalMessage(entry: NotificationEntry): boolean {
        return entry.message === entry.event_type.toUpperCase() || /^[A-Z][A-Z0-9_]*$/.test(entry.message);
    }

    function tone(entry: NotificationEntry): "healthy" | "degraded" | "danger" | "neutral" {
        if (entry.event_type === "recovery" || entry.event_type.endsWith("_recovered")) return "healthy";
        if (entry.severity === "critical") return "danger";
        if (entry.severity === "warning") return "degraded";
        return "neutral";
    }

    async function load(reset: boolean): Promise<void> {
        loading = true;
        errorMessage = "";
        const params = new URLSearchParams({ limit: "5", show_read: showRead ? "1" : "0" });
        if (eventType) params.set("event_type", eventType);
        if (!reset && meta.next_cursor) params.set("cursor", meta.next_cursor);

        try {
            const payload = await requestFirstPartyApi<NotificationEntry[], NotificationInboxMeta>(`/api/notifications?${params.toString()}`);
            if (!payload.meta) {
                throw new Error("Notification metadata is missing.");
            }
            entries = reset ? payload.data : [...entries, ...payload.data];
            meta = payload.meta;
        } catch (error) {
            errorMessage = error instanceof FirstPartyApiError ? error.message : "Notifications could not be loaded.";
        } finally {
            loading = false;
        }
    }

    async function markRead(entry: NotificationEntry): Promise<void> {
        markingRead = entry.id;
        errorMessage = "";

        try {
            const payload = await requestFirstPartyApi<{ read_notification_ids: string[] }, { unread_count: number }>(
                `/api/notifications/${entry.id}/read`,
                { method: "PATCH" },
            );
            entries = showRead
                ? entries.map((currentEntry) => payload.data.read_notification_ids.includes(currentEntry.id)
                    ? { ...currentEntry, read: true }
                    : currentEntry)
                : entries.filter((currentEntry) => !payload.data.read_notification_ids.includes(currentEntry.id));
            const unreadCount = payload.meta?.unread_count ?? meta.unread_count;
            meta = { ...meta, unread_count: unreadCount };
            publishUnreadNotificationCount(unreadCount);
        } catch (error) {
            errorMessage = error instanceof FirstPartyApiError ? error.message : "The notification could not be marked as read.";
        } finally {
            markingRead = null;
        }
    }

    async function markAllRead(): Promise<void> {
        markingAllRead = true;
        errorMessage = "";

        try {
            const payload = await requestFirstPartyApi<{ read: boolean }, { unread_count: number }>(
                "/api/notifications/read-all",
                { method: "PATCH" },
            );
            entries = showRead ? entries.map((entry) => ({ ...entry, read: true })) : [];
            const unreadCount = payload.meta?.unread_count ?? meta.unread_count;
            meta = {
                ...meta,
                has_more: showRead ? meta.has_more : false,
                next_cursor: showRead ? meta.next_cursor : null,
                unread_count: unreadCount,
            };
            publishUnreadNotificationCount(unreadCount);
        } catch (error) {
            errorMessage = error instanceof FirstPartyApiError ? error.message : "Notifications could not be marked as read.";
        } finally {
            markingAllRead = false;
        }
    }
</script>

<svelte:head><title>Notifications | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title="Notifications">
        {#snippet details()}<p class="m-0 mt-2 text-[0.9375rem] leading-6 text-wg-text-muted" role="status" aria-live="polite">{notificationSubtitle()}</p>{/snippet}
        {#snippet actions()}<Button class="min-h-9" variant="secondary" loading={markingAllRead} disabled={meta.unread_count === 0} onclick={markAllRead}>Mark all as read</Button>{/snippet}
    </PageHeader>

    <div>
        <div class="flex items-center gap-3">
            <div class="wg-inset flex shrink-0 gap-1 p-1" role="group" aria-label="Notification read status"><button type="button" class={`min-h-8 rounded-control px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-wg-focus ${!showRead ? "bg-wg-surface text-wg-text shadow-sm dark:bg-wg-surface-selected" : "text-wg-text-muted hover:text-wg-text"}`} aria-pressed={!showRead} onclick={() => { showRead = false; load(true); }}>Unread</button><button type="button" class={`min-h-8 rounded-control px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-wg-focus ${showRead ? "bg-wg-surface text-wg-text shadow-sm dark:bg-wg-surface-selected" : "text-wg-text-muted hover:text-wg-text"}`} aria-pressed={showRead} onclick={() => { showRead = true; load(true); }}>All</button></div>
            <Field class="min-w-0 flex-1 sm:max-w-56"><FieldLabel class="sr-only" for="notification-event-type">Event type</FieldLabel><Select id="notification-event-type" value={eventType} onchange={(event) => { eventType = event.currentTarget.value; load(true); }}>{#each eventTypes as [value, label]}<option {value}>{label}</option>{/each}</Select></Field>
        </div>

        {#if errorMessage}<Alert variant="destructive" class="mt-5 text-sm font-semibold" role="alert">{errorMessage}</Alert>{/if}

        {#if entries.length === 0 && loading}
            <p class="mt-6 py-8 text-center text-sm text-wg-text-muted" role="status">Loading notifications…</p>
        {:else if entries.length === 0}
            <div class="mt-6"><EmptyState title={showRead ? "No notifications yet" : "No unread notifications"} description={showRead ? "New monitoring events and delivery failures will appear here." : "You're all caught up. Switch to all notifications to review earlier events."} /></div>
        {:else}
            <Surface class="mt-4 divide-y divide-wg-border overflow-hidden" aria-busy={loading}>
                {#each groups() as group (group.key)}
                    <section aria-label={group.label}>
                        <h2 class="m-0 border-b border-wg-border bg-wg-surface-muted px-4 py-2.5 text-xs font-semibold text-wg-text-muted">{group.label}</h2>
                        {#each group.entries as entry (entry.id)}
                            <article class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3 border-b border-wg-border px-3 py-3 last:border-b-0 sm:px-4">
                                <span class={`mt-0.5 size-1.5 shrink-0 rounded-full ${entry.read ? "bg-transparent" : "bg-wg-accent"}`} role="img" aria-label={entry.read ? translate("Read", page.data.locale, page.data.messages) : translate("Unread", page.data.locale, page.data.messages)}></span>
                                <div class="col-start-2 row-start-1 min-w-0">
                                    <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                                        <StatusBadge tone={tone(entry)} label={eventLabel(entry)} />
                                        {#if entry.delivery_status === "failed"}<StatusBadge tone="degraded" label={translate("Delivery failed", page.data.locale, page.data.messages)} />{/if}
                                        <span class="truncate text-xs text-wg-text-muted">{entry.monitoring.name}</span>
                                    </div>
                                    <div class="mt-1 min-w-0">
                                        <a class={`block max-h-10 overflow-hidden text-sm leading-5 text-wg-text no-underline hover:underline ${entry.read ? "" : "font-semibold"}`} href={`/monitorings/${entry.monitoring.id}`}>{hasTechnicalMessage(entry) ? entry.monitoring.name : entry.message}</a>
                                    </div>
                                    <p class="m-0 mt-1 truncate text-xs text-wg-text-muted"><a class="text-wg-text-muted underline decoration-wg-border underline-offset-2 hover:text-wg-text" href={entry.monitoring.target} target="_blank" rel="noopener noreferrer">{entry.monitoring.target}</a>{" · "}<time datetime={entry.occurred_at ?? undefined}>{formatDate(entry.occurred_at)}</time></p>
                                </div>
                                <DropdownMenu.Root>
                                    <DropdownMenu.Trigger class="col-start-3 row-start-1 flex size-9 items-center justify-center rounded-md text-wg-text-muted hover:bg-wg-surface-selected hover:text-wg-text focus-visible:outline-2 focus-visible:outline-wg-focus" aria-label={translate("Notification actions", page.data.locale, page.data.messages)}><MoreHorizontalIcon class="size-4" aria-hidden="true" /></DropdownMenu.Trigger>
                                    <DropdownMenu.Content align="end" portalProps={{ to: "#localized-app" }} aria-label={translate("Notification actions", page.data.locale, page.data.messages)}>
                                        {#if !entry.read}<DropdownMenu.Item disabled={markingRead === entry.id} onSelect={() => markRead(entry)}>{translate("Mark as read", page.data.locale, page.data.messages)}</DropdownMenu.Item>{/if}
                                        <DropdownMenu.Item onSelect={() => goto(`/monitorings/${entry.monitoring.id}`)}>{translate("Open monitoring", page.data.locale, page.data.messages)}</DropdownMenu.Item>
                                    </DropdownMenu.Content>
                                </DropdownMenu.Root>
                            </article>
                        {/each}
                    </section>
                {/each}
            </Surface>
            {#if meta.has_more}<div class="mt-6 flex justify-center"><Button variant="secondary" loading={loading} onclick={() => load(false)}>Load more</Button></div>{/if}
        {/if}
    </div>
</PageContainer>
