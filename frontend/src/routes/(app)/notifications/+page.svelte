<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { Field, FieldLabel, FieldLegend, FieldSet } from "#lib/components/ui/field/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { formatDateTime, formatNumber } from "#lib/i18n/format.ts";
    import { page } from "$app/state";
    import { translate } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import * as DropdownMenu from "#lib/components/ui/dropdown-menu/index.ts";
    import Card from "#lib/components/Card.svelte";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import Select from "#lib/components/Select.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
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

    function dayLabel(value: string | null): string {
        if (!value) return translate("Unknown date", page.data.locale, page.data.messages);
        const date = new Date(value);
        const today = new Date();
        const yesterday = new Date();
        yesterday.setDate(today.getDate() - 1);
        const key = date.toDateString() === today.toDateString() ? "Today" : date.toDateString() === yesterday.toDateString() ? "Yesterday" : null;

        return key ? translate(key, page.data.locale, page.data.messages) : new Intl.DateTimeFormat(page.data.locale, { dateStyle: "full" }).format(date);
    }

    function groups(): Array<{ key: string; label: string; entries: NotificationEntry[] }> {
        const result: Array<{ key: string; label: string; entries: NotificationEntry[] }> = [];
        for (const entry of entries) {
            const date = entry.occurred_at ? new Date(entry.occurred_at) : null;
            const key = date ? date.toDateString() : "unknown";
            let group = result.at(-1);
            if (!group || group.key !== key) {
                group = { key, label: dayLabel(entry.occurred_at), entries: [] };
                result.push(group);
            }
            group.entries.push(entry);
        }
        return result;
    }

    function hasTechnicalMessage(entry: NotificationEntry): boolean {
        return entry.message === entry.event_type.toUpperCase() || /^[A-Z][A-Z0-9_]*$/.test(entry.message);
    }

    function tone(entry: NotificationEntry): "healthy" | "degraded" | "danger" | "neutral" {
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
        {#snippet details()}<p class="m-0 text-[13px] leading-5 text-wg-text-muted" role="status" aria-live="polite">{notificationSubtitle()}</p>{/snippet}
        {#snippet actions()}<Button class="min-h-9" variant="secondary" loading={markingAllRead} disabled={meta.unread_count === 0} onclick={markAllRead}>Mark all as read</Button>{/snippet}
    </PageHeader>

    <Card>
        <div class="flex flex-col gap-4 border-b border-wg-border pb-5 sm:flex-row sm:items-end sm:justify-between">
            <FieldSet class="min-w-0"><FieldLegend variant="label" class="mb-2 font-bold">Show</FieldLegend><div class="flex flex-wrap gap-2" role="group" aria-label="Notification read status"><Button class="min-h-11" variant={showRead ? "secondary" : "primary"} aria-pressed={!showRead} onclick={() => { showRead = false; load(true); }}>Unread</Button><Button class="min-h-11" variant={showRead ? "primary" : "secondary"} aria-pressed={showRead} onclick={() => { showRead = true; load(true); }}>All</Button></div></FieldSet>
            <Field class="sm:w-auto"><FieldLabel for="notification-event-type" class="font-bold">Event type</FieldLabel><Select id="notification-event-type" value={eventType} onchange={(event) => { eventType = event.currentTarget.value; load(true); }}>{#each eventTypes as [value, label]}<option {value}>{label}</option>{/each}</Select></Field>
        </div>

        {#if errorMessage}<Alert variant="destructive" class="mt-5 text-sm font-semibold" role="alert">{errorMessage}</Alert>{/if}

        {#if entries.length === 0 && loading}
            <p class="mt-6 py-8 text-center text-sm text-wg-text-muted" role="status">Loading notifications…</p>
        {:else if entries.length === 0}
            <div class="mt-6"><EmptyState title={showRead ? "No notifications yet" : "No unread notifications"} description={showRead ? "New monitoring events and delivery failures will appear here." : "You're all caught up. Switch to all notifications to review earlier events."} /></div>
        {:else}
            <Surface variant="inset" class="mt-5 divide-y divide-wg-border rounded-xl border border-wg-border bg-transparent shadow-none" aria-busy={loading}>
                {#each groups() as group (group.key)}
                    <section aria-label={group.label}>
                        <h2 class="m-0 border-b border-wg-border px-4 py-2.5 text-xs font-semibold text-wg-text-muted">{group.label}</h2>
                        {#each group.entries as entry (entry.id)}
                            <article class={`group grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3 border-b border-wg-border px-3 py-3 last:border-b-0 sm:px-4 ${entry.read ? "" : "bg-wg-surface-muted"}`}>
                                <span class={`mt-0.5 size-1.5 shrink-0 rounded-full ${entry.read ? "bg-transparent" : "bg-wg-text"}`} aria-label={entry.read ? translate("Read", page.data.locale, page.data.messages) : translate("Unread", page.data.locale, page.data.messages)}></span>
                                <div class="col-start-2 row-start-1 min-w-0">
                                    <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                                        <StatusBadge tone={tone(entry)} label={eventLabel(entry)} />
                                        {#if entry.delivery_status === "failed"}<StatusBadge tone="degraded" label={translate("Delivery failed", page.data.locale, page.data.messages)} />{/if}
                                        <span class="truncate text-xs text-wg-text-muted">{entry.monitoring.name}</span>
                                    </div>
                                    <div class="mt-1 flex min-w-0 items-center gap-2">
                                        {#if !hasTechnicalMessage(entry)}<p class="m-0 min-w-0 truncate text-sm text-wg-text">{entry.message}</p>{:else}<p class="m-0 text-sm font-medium text-wg-text">{eventLabel(entry)}</p>{/if}
                                    </div>
                                    <p class="m-0 mt-1 truncate text-xs text-wg-text-muted"><a class="text-wg-text-muted underline decoration-wg-border underline-offset-2 hover:text-wg-text" href={entry.monitoring.target} target="_blank" rel="noopener noreferrer">{entry.monitoring.target}</a><span aria-hidden="true"> · </span><time datetime={entry.occurred_at ?? undefined}>{formatDate(entry.occurred_at)}</time></p>
                                </div>
                                <div class="col-start-3 row-start-1 flex items-center gap-1">
                                    {#if !entry.read}
                                        <Button variant="quiet" class="min-h-8 px-2 text-xs opacity-0 group-hover:opacity-100 focus-visible:opacity-100 max-sm:opacity-100" loading={markingRead === entry.id} onclick={() => markRead(entry)}>{translate("Mark as read", page.data.locale, page.data.messages)}</Button>
                                        <DropdownMenu.Root>
                                            <DropdownMenu.Trigger class="flex size-8 items-center justify-center rounded-md text-wg-text-muted hover:bg-wg-surface-selected hover:text-wg-text focus-visible:outline-2 focus-visible:outline-wg-focus" aria-label={translate("Notification actions", page.data.locale, page.data.messages)}><span aria-hidden="true">···</span></DropdownMenu.Trigger>
                                            <DropdownMenu.Content align="end" portalProps={{ to: "#localized-app" }} aria-label={translate("Notification actions", page.data.locale, page.data.messages)}>
                                                <DropdownMenu.Item disabled={markingRead === entry.id} onSelect={() => markRead(entry)}>{translate("Mark as read", page.data.locale, page.data.messages)}</DropdownMenu.Item>
                                            </DropdownMenu.Content>
                                        </DropdownMenu.Root>
                                    {/if}
                                    <a class="flex size-7 items-center justify-center rounded-md text-wg-text-muted hover:bg-wg-surface-selected hover:text-wg-text" href={`/monitorings/${entry.monitoring.id}`} aria-label={translate("Open monitoring", page.data.locale, page.data.messages)}>↗</a>
                                </div>
                            </article>
                        {/each}
                    </section>
                {/each}
            </Surface>
            {#if meta.has_more}<div class="mt-6 flex justify-center"><Button variant="secondary" loading={loading} onclick={() => load(false)}>Load more</Button></div>{/if}
        {/if}
    </Card>
</PageContainer>
