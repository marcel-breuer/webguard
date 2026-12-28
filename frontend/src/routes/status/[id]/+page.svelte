<script lang="ts">
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import * as Card from "#lib/components/ui/card/index.ts";
    import * as Empty from "#lib/components/ui/empty/index.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import { Label } from "#lib/components/ui/label/index.ts";
    import CircleHelp from "@lucide/svelte/icons/circle-help";
    import CircleCheck from "@lucide/svelte/icons/circle-check";
    import TriangleAlert from "@lucide/svelte/icons/triangle-alert";
    import { enhance } from "$app/forms";
    import { formatDateTime, formatNumber, formatPercentage } from "#lib/i18n/format.ts";
    import { translate, type TranslationMessages } from "#lib/i18n/localize.ts";
    import { publicLocales } from "#lib/i18n/locales.ts";
    import Button from "#lib/components/Button.svelte";
    import Input from "#lib/components/Input.svelte";
    import AppearanceSelector from "#lib/components/AppearanceSelector.svelte";
    import LocaleSelector from "#lib/components/LocaleSelector.svelte";
    import AvailabilityRibbon from "#lib/components/AvailabilityRibbon.svelte";
    import type { PublicDailyAvailabilityDay, PublicStatusPayload } from "#lib/api/public-status.ts";
    import {
        groupResolvedIncidentsByDay,
        publicAvailabilityWindow,
        publicDurationParts,
        publicStatusHeadlineKey,
    } from "#lib/public-status-display.ts";
    import { monitoringTypeName } from "#lib/monitoring-type.ts";

    interface FormState {
        email?: string;
        error?: string;
        message?: string;
    }

    interface AvailabilityRangePresentation {
        points: Array<"up" | "degraded" | "down" | "no-data">;
        pointLabels: string[];
        ariaLabel: string;
        uptime: number | null;
        startLabel: string;
        endLabel: string;
    }

    interface AvailabilityHistoryPresentation {
        compact: AvailabilityRangePresentation;
        wide: AvailabilityRangePresentation;
    }

    interface PublicStatusPageData extends PublicStatusPayload {
        locale: string;
        messages: TranslationMessages;
        subscriptionNotice: string | null;
    }

    interface Props {
        data: PublicStatusPageData;
        form?: FormState;
    }

    let { data, form }: Props = $props();
    let appearanceOpen = $state(false);
    let localeOpen = $state(false);

    function text(value: string): string {
        return translate(value, data.locale, data.messages);
    }

    function localized(template: string, replacements: Record<string, string | number> = {}): string {
        return Object.entries(replacements).reduce(
            (message, [key, value]) => message.replaceAll(`:${key}`, String(value)),
            text(template),
        );
    }

    function statusAccentForeground(value: string | null | undefined): string | undefined {
        if (!value) return undefined;

        const hex = value.replace(/^#/, "");
        if (!/^(?:[\da-f]{3}|[\da-f]{6})$/i.test(hex)) return undefined;

        const channels = hex.length === 3
            ? hex.split("").map((channel) => Number.parseInt(channel + channel, 16))
            : [0, 2, 4].map((index) => Number.parseInt(hex.slice(index, index + 2), 16));
        const linear = channels.map((channel) => {
            const value = channel / 255;
            return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
        });
        const luminance = linear[0] * 0.2126 + linear[1] * 0.7152 + linear[2] * 0.0722;
        const darkLuminance = 0.006;
        const darkContrast = (luminance + 0.05) / (darkLuminance + 0.05);
        const lightContrast = 1.05 / (luminance + 0.05);

        return darkContrast >= lightContrast ? "#17101f" : "#ffffff";
    }

    function dateTime(value: string | null): string {
        return formatDateTime(value, text("Not recorded"));
    }

    function updateStatusLabel(status: string): string {
        return text(status === "resolved" ? "Resolved" : `Incident status: ${status}`);
    }

    function monitoringTypeLabel(type: string): string {
        return text(monitoringTypeName(type));
    }

    function percentage(value: number | null): string {
        return value === null ? text("No data") : formatPercentage(value);
    }

    function stateClasses(status: "up" | "down" | "unknown"): string {
        return status === "up" ? "bg-wg-status-up text-wg-status-up-foreground" : status === "down" ? "bg-wg-status-down text-wg-status-down-foreground" : "bg-wg-surface-muted text-wg-text-muted";
    }

    function calendarDayLabel(value: string): string {
        return formatDateTime(value, "Not recorded", {
            month: "short", day: "numeric", year: "numeric", timeZone: "UTC",
        });
    }

    function duration(startedAt: string | null, endedAt: string | null): string {
        return publicDurationParts(startedAt, endedAt).map(({ unit, value }) => {
            const pluralUnit = value === 1 ? unit : `${unit}s`;
            return localized(`:count ${pluralUnit}`, { count: formatNumber(value) });
        }).join(" ");
    }

    function availabilityPoints(days: PublicDailyAvailabilityDay[]): Array<"up" | "degraded" | "down" | "no-data"> {
        return days.map((day) => day.uptime_percentage === null
            ? "no-data"
            : day.uptime_percentage >= 97.5
                ? "up"
                : day.uptime_percentage >= 90
                    ? "degraded"
                    : "down");
    }

    function availabilityPointLabels(days: PublicDailyAvailabilityDay[]): string[] {
        return days.map((day) => `${calendarDayLabel(day.date)}: ${percentage(day.uptime_percentage)} ${text("Uptime")}`);
    }

    function availabilityAltText(days: PublicDailyAvailabilityDay[], uptime: number | null): string {
        const outageDays = days.filter((day) => day.uptime_percentage !== null && day.uptime_percentage < 100).length;
        const noDataDays = days.filter((day) => day.uptime_percentage === null).length;

        return localized("Availability history. Uptime: :uptime. Days with outages: :outage_days. Days without data: :no_data.", {
            uptime: percentage(uptime),
            outage_days: formatNumber(outageDays),
            no_data: formatNumber(noDataDays),
        });
    }

    function availabilityHistoryPresentation(
        daily: PublicDailyAvailabilityDay[],
        uptime: { "30": number | null; "90": number | null },
    ): AvailabilityHistoryPresentation {
        const range = (days: 30 | 90): AvailabilityRangePresentation => {
            const window = publicAvailabilityWindow(daily, days);
            const percentageValue = uptime[String(days) as "30" | "90"];

            return {
                points: availabilityPoints(window.days),
                pointLabels: availabilityPointLabels(window.days),
                ariaLabel: availabilityAltText(window.days, percentageValue),
                uptime: percentageValue,
                startLabel: window.daysAgoLabel,
                endLabel: window.endLabel,
            };
        };

        return { compact: range(30), wide: range(90) };
    }

    function incidentDayLabel(value: string): string {
        return formatDateTime(value, text("Not recorded"), {
            weekday: "long", year: "numeric", month: "long", day: "numeric",
        });
    }

    const statusPageServices = $derived.by(() => [...new Map(
        (data.components ?? []).flatMap((component) => component.monitorings).map((monitoring) => [monitoring.id, monitoring]),
    ).values()]);
    const statusHeadline = $derived(publicStatusHeadlineKey(data.status, data.kind, statusPageServices, data.incidents.some((incident) => incident.up_at === null)));
    const statusLabel = $derived(text(statusHeadline));
    const statusToneClass = $derived(statusHeadline === "Partial service disruption"
        ? "text-wg-status-degraded-foreground"
        : statusHeadline === "Major service outage"
            ? "text-wg-status-down-foreground"
            : statusHeadline === "All systems operational"
                ? "text-wg-status-up-foreground"
                : "text-wg-text");
    const statusTileClasses = $derived(statusHeadline === "All systems operational"
        ? "border-wg-status-up bg-wg-status-up text-wg-status-up-foreground"
        : statusHeadline === "Major service outage"
            ? "border-wg-status-down bg-wg-status-down text-wg-status-down-foreground"
            : statusHeadline === "Partial service disruption"
                ? "border-wg-status-degraded bg-wg-status-degraded text-wg-status-degraded-foreground"
                : "border-wg-border bg-wg-surface-muted text-wg-text");
    const activeIncidents = $derived(data.incidents.filter((incident) => incident.up_at === null));
    const activeIncident = $derived(activeIncidents[0] ?? null);
    const additionalAffectedServices = $derived([...new Set(activeIncidents
        .slice(1)
        .map((incident) => incident.monitoring_name)
        .filter((name) => name !== activeIncident?.monitoring_name))]);
    const resolvedIncidents = $derived(data.incidents.filter((incident) => incident.up_at !== null));
    const resolvedIncidentGroups = $derived(groupResolvedIncidentsByDay(resolvedIncidents, incidentDayLabel));
    const stateLabel = (status: string) => text(status === "up" ? "Operational" : status === "down" ? "Down" : "Unknown");
    const statusUpdatedAt = $derived([
        data.monitoring?.last_checked_at,
        ...(data.components ?? []).flatMap((component) => component.monitorings.map((monitoring) => monitoring.last_checked_at)),
        ...data.incidents.flatMap((incident) => [
            incident.down_at,
            incident.up_at,
            ...incident.updates.map((update) => update.published_at),
        ]),
    ].filter((timestamp): timestamp is string => timestamp !== null).sort((left, right) => Date.parse(right) - Date.parse(left))[0] ?? null);
    const latestActiveUpdate = $derived(activeIncident?.updates.at(-1) ?? null);
    const maintenanceEntries = $derived((data.components ?? []).flatMap((component) => component.monitorings
        .filter((monitoring) => monitoring.maintenance_window !== null)
        .map((monitoring) => ({ componentId: component.id, componentName: component.name, monitoring }))));
    const maintenanceGroups = $derived.by(() => {
        const groups = new Map<string, {
            key: string;
            window: { starts_at: string; ends_at: string | null; active: boolean; recurring: boolean };
            services: Array<{ id: string; componentName: string; monitoringName: string }>;
        }>();

        for (const entry of maintenanceEntries) {
            const window = entry.monitoring.maintenance_window;
            if (!window) continue;

            const key = `${window.starts_at}|${window.ends_at ?? ""}|${window.active}|${window.recurring}`;
            const group = groups.get(key) ?? { key, window, services: [] };
            group.services.push({
                id: `${entry.componentId}-${entry.monitoring.id}`,
                componentName: entry.componentName,
                monitoringName: entry.monitoring.name,
            });
            groups.set(key, group);
        }

        return [...groups.values()];
    });

</script>

<svelte:head>
    <title>{text(data.name)} | WebGuard Status</title>
    <meta name="description" content={text(data.description ?? `Current status for ${data.name}.`)} />
    <meta name="robots" content={data.kind === "status_page" ? "index, follow" : "noindex, nofollow"} />
</svelte:head>

<a class="status-skip-link" href="#status-content">{text("Skip to status content")}</a>
<main
    id="status-content"
    class="min-h-screen px-4 py-8 sm:px-6 sm:py-12"
    style:--wg-accent={data.kind === "status_page" ? data.accent_color ?? undefined : undefined}
    style:--wg-accent-contrast={data.kind === "status_page" ? statusAccentForeground(data.accent_color) : undefined}
>
    <div class="mx-auto w-full max-w-5xl">
        <header>
            <div class="flex items-center justify-between gap-4">
                <a class="flex min-w-0 items-center gap-3 text-wg-text no-underline" href="/" aria-label="WebGuard">
                    {#if data.kind === "status_page" && data.logo_url}
                        <img class="size-10 shrink-0 object-contain" src={data.logo_url} alt="" />
                    {:else}
                        <img class="size-10 shrink-0 rounded-xl bg-white object-contain p-0.5" src="/brand/webguard-logo-128.webp" alt="" />
                    {/if}
                    <span class="font-semibold tracking-tight">WebGuard</span>
                </a>
                <div class="flex shrink-0 gap-2" aria-label={text("Page preferences")}>
                    <AppearanceSelector endpoint={null} bind:open={appearanceOpen} onOpen={() => (localeOpen = false)} menuAlign="right" menuPlacement="below" variant="surface" />
                    <LocaleSelector initialLocale={data.locale} options={publicLocales} endpoint={null} bind:open={localeOpen} onOpen={() => (appearanceOpen = false)} menuAlign="right" menuPlacement="below" variant="surface" />
                </div>
            </div>
            <h1 class="mt-8 text-3xl leading-tight font-semibold">{text(data.name)}</h1>
            {#if data.description}<p class="mt-3 max-w-2xl leading-7 text-wg-text-muted">{text(data.description)}</p>{/if}
            {#if data.kind === "monitoring" && data.monitoring?.target}<a class="mt-3 inline-block break-all text-sm font-bold text-wg-text" href={data.monitoring.target} target="_blank" rel="noreferrer">{data.monitoring.target}</a>{/if}
        </header>

        <Card.Root as="section" class="wg-panel mt-8 p-5 sm:p-8" role="region" aria-label={text("Overall service status")}>
            <div class="flex items-start gap-5 sm:gap-6">
                <div class={`grid size-16 shrink-0 place-items-center rounded-2xl border sm:size-20 ${statusTileClasses}`}>
                    {#if statusHeadline === "All systems operational"}
                        <CircleCheck class="size-8 sm:size-10" aria-hidden="true" />
                    {:else if statusHeadline === "Status unavailable"}
                        <CircleHelp class="size-8 sm:size-10" aria-hidden="true" />
                    {:else}
                        <TriangleAlert class="size-8 sm:size-10" aria-hidden="true" />
                    {/if}
                </div>
                <div class="min-w-0 pt-1">
                    {#if activeIncident}<p class={`text-sm font-semibold ${statusToneClass}`}>{statusLabel}</p>{/if}
                    <h2 class="mt-1 text-2xl leading-tight font-semibold sm:text-[2rem]">{activeIncident?.monitoring_name ?? statusLabel}</h2>
                    {#if activeIncident}
                        <p class="mt-3 text-sm text-wg-text-muted">{text("Ongoing")}{" · "}{text("Started")} <time datetime={activeIncident.down_at}>{dateTime(activeIncident.down_at)}</time></p>
                        {#if latestActiveUpdate}<p class="mt-3 max-w-3xl leading-6 text-wg-text-muted">{latestActiveUpdate.message}</p>{/if}
                        {#if additionalAffectedServices.length > 0}
                            <p class="mt-2 max-w-3xl break-words text-sm text-wg-text-muted">{text("Also affected")} {additionalAffectedServices.join(", ")}</p>
                        {/if}
                    {:else if statusUpdatedAt}
                        <p class="mt-3 text-sm text-wg-text-muted">{text("Last updated")} <time datetime={statusUpdatedAt}>{dateTime(statusUpdatedAt)}</time></p>
                    {/if}
                </div>
            </div>
            {#if data.kind === "status_page" && data.summary}
                <dl class="mt-6 grid grid-cols-2 gap-x-4 gap-y-5 border-t border-wg-border pt-5 sm:grid-cols-4">
                    <div class="min-w-0">
                        <dt class="text-sm text-wg-text-muted">{text("Services operational")}</dt>
                        <dd class="mt-1 text-xl font-semibold tabular-nums">{localized(":operational of :total", {
                            operational: formatNumber(data.summary.operational_services),
                            total: formatNumber(data.summary.total_services),
                        })}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-sm text-wg-text-muted">{text("30 day uptime")}</dt>
                        <dd class="mt-1 text-xl font-semibold tabular-nums">{percentage(data.summary.uptime_30_days)}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-sm text-wg-text-muted">{text("90 day uptime")}</dt>
                        <dd class="mt-1 text-xl font-semibold tabular-nums">{percentage(data.summary.uptime_90_days)}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-sm text-wg-text-muted">{text("Incidents in 90 days")}</dt>
                        <dd class="mt-1 text-xl font-semibold tabular-nums">{formatNumber(data.summary.incidents_90_days)}</dd>
                    </div>
                </dl>
            {/if}
        </Card.Root>

        {#if activeIncidents.length > 0}
            <Card.Root as="section" class="wg-panel mt-6 p-5 sm:p-7" aria-labelledby="incidents-heading">
                <h2 id="incidents-heading" class="text-lg font-semibold">{text("Ongoing incidents")}</h2>
                <ol class="mt-5 border-s border-wg-border ps-5">
                    {#each activeIncidents as incident, index (`active-${incident.monitoring_name}-${index}`)}
                        {@render IncidentEntry(incident, "h3")}
                    {/each}
                </ol>
            </Card.Root>
        {/if}

        {#if data.kind === "status_page" && data.announcement}
            <Card.Root as="section" role="region" class="wg-panel mt-6 p-5 text-wg-text sm:p-7" aria-labelledby="status-page-announcement">
                <p class="text-sm font-medium text-wg-text-muted">{text("Announcement")}</p>
                <h2 id="status-page-announcement" class="mt-2 text-lg font-semibold">{text(data.announcement.title)}</h2>
                <p class="mt-3 whitespace-pre-line leading-6">{text(data.announcement.message)}</p>
                {#if data.announcement.published_at}<p class="mt-4 text-sm text-wg-text-muted">{text("Published")} <time datetime={data.announcement.published_at}>{dateTime(data.announcement.published_at)}</time></p>{/if}
            </Card.Root>
        {/if}

        {#if data.kind === "status_page"}
            <Card.Root as="section" class="wg-panel mt-8 overflow-hidden p-0" aria-label={text("Service components")}>
                <header class="px-5 pt-5 sm:px-7 sm:pt-7">
                    <h2 class="text-lg font-semibold">{text("Service components")}</h2>
                </header>
                <div class="mt-5 divide-y divide-wg-border">
                    {#each data.components ?? [] as component (component.id)}
                        <section class="px-5 py-5 sm:px-7" aria-labelledby={`component-${component.id}`}>
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <h3 id={`component-${component.id}`} class="text-base font-semibold">{text(component.name)}</h3>
                                    {#if component.description}<p class="mt-1 text-sm leading-6 text-wg-text-muted">{text(component.description)}</p>{/if}
                                </div>
                                <div class="flex shrink-0 flex-wrap items-center gap-2">
                                    {#if component.has_maintenance && component.monitorings.length > 1}<Badge class="bg-wg-status-maintenance text-wg-status-maintenance-foreground">{text("Maintenance")}</Badge>{/if}
                                    {#if component.monitorings.length !== 1 || component.monitorings[0]?.status !== component.status}{@render StatusIndicator(component.status)}{/if}
                                </div>
                            </div>
                            {#if component.monitorings.length > 0}
                                <div class="mt-4 divide-y divide-wg-border">
                                    {#each component.monitorings as monitoring (monitoring.id)}
                                        <div class="py-4 first:pt-0 last:pb-0">
                                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                                <div class="min-w-0">
                                                    <p class="font-medium">{text(monitoring.name)}</p>
                                                    <p class="mt-1 text-sm text-wg-text-muted">{monitoringTypeLabel(monitoring.type)}{" · "}{text("Last checked")} {dateTime(monitoring.last_checked_at)}</p>
                                                    <p class="mt-1 text-sm text-wg-text-muted">{text("State since")} <time datetime={monitoring.status_since ?? undefined}>{dateTime(monitoring.status_since)}</time></p>
                                                </div>
                                                <div class="flex shrink-0 flex-wrap items-center gap-2">
                                                    {#if monitoring.is_under_maintenance}<Badge class="bg-wg-status-maintenance text-wg-status-maintenance-foreground">{text("Maintenance")}</Badge>{/if}
                                                    {@render StatusIndicator(monitoring.status)}
                                                </div>
                                            </div>
                                            {@render AvailabilityHistory(availabilityHistoryPresentation(monitoring.daily, monitoring.uptime))}
                                        </div>
                                    {/each}
                                </div>
                            {/if}
                        </section>
                    {/each}
                </div>
            </Card.Root>
        {:else if data.monitoring}
            <Card.Root as="section" class="wg-panel mt-6 p-5 sm:p-7">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold">{text(data.name)}</h2>
                        <p class="mt-2 text-sm text-wg-text-muted">{monitoringTypeLabel(data.monitoring.type)}{" · "}{text("Last checked")} {dateTime(data.monitoring.last_checked_at)}</p>
                        <p class="mt-1 text-sm text-wg-text-muted">{text("State since")} <time datetime={data.monitoring.status_since ?? undefined}>{dateTime(data.monitoring.status_since)}</time></p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        {#if data.monitoring.is_under_maintenance}<Badge class="bg-wg-status-maintenance text-wg-status-maintenance-foreground">{text("Maintenance")}</Badge>{/if}
                        {@render StatusIndicator(data.status)}
                    </div>
                </div>
                {@render AvailabilityHistory(availabilityHistoryPresentation(data.monitoring.daily, {
                    "30": data.monitoring.uptime["30"]?.uptime.percentage ?? null,
                    "90": data.monitoring.uptime["90"]?.uptime.percentage ?? null,
                }))}
                {#if data.monitoring.maintenance_window}
                    <Alert.Root variant="inline" role="note" class="wg-inset mt-5 p-4 text-sm text-wg-text">
                        <Alert.Title class="font-semibold">{text(data.monitoring.maintenance_window.active ? "Maintenance in progress" : "Upcoming maintenance")}</Alert.Title>
                        <Alert.Description class="mt-1 text-inherit [text-wrap:wrap]"><time datetime={data.monitoring.maintenance_window.starts_at}>{dateTime(data.monitoring.maintenance_window.starts_at)}</time>{#if data.monitoring.maintenance_window.ends_at}{" – "}<time datetime={data.monitoring.maintenance_window.ends_at}>{dateTime(data.monitoring.maintenance_window.ends_at)}</time>{/if}</Alert.Description>
                    </Alert.Root>
                {/if}
                {#if data.monitoring.http_status_code}<p class="mt-5 text-sm text-wg-text-muted">HTTP {data.monitoring.http_status_code}</p>{/if}
            </Card.Root>
        {/if}

        {#if maintenanceGroups.length > 0}
            <Card.Root as="section" class="wg-panel mt-6 p-5 sm:p-7" aria-labelledby="maintenance-heading">
                <h2 id="maintenance-heading" class="text-lg font-semibold">{text("Scheduled maintenance")}</h2>
                <ol class="mt-5 border-s border-wg-border ps-5">
                    {#each maintenanceGroups as group (group.key)}
                        <li class="relative pb-6 last:pb-0">
                            <span class={`absolute -start-[1.63rem] top-1.5 size-2.5 rounded-full ring-4 ring-wg-surface ${group.window.active ? "bg-wg-status-degraded-solid" : "bg-wg-text-muted"}`} aria-hidden="true"></span>
                            <article>
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <h3 class="font-semibold">{text(group.window.active ? "Maintenance in progress" : "Upcoming maintenance")}</h3>
                                </div>
                                <p class="mt-2 text-sm text-wg-text-muted"><time datetime={group.window.starts_at}>{dateTime(group.window.starts_at)}</time>{#if group.window.ends_at}{" – "}<time datetime={group.window.ends_at}>{dateTime(group.window.ends_at)}</time>{/if}</p>
                                <ul class="mt-3 grid gap-1 ps-5 text-sm marker:text-wg-text-muted">
                                    {#each group.services as service (service.id)}
                                        <li><span class="font-medium">{text(service.monitoringName)}</span><span class="text-wg-text-muted">{" · "}{text(service.componentName)}</span></li>
                                    {/each}
                                </ul>
                            </article>
                        </li>
                    {/each}
                </ol>
            </Card.Root>
        {/if}

        {#if data.kind === "monitoring" && data.monitoring}
            <section class="mt-8" aria-labelledby="uptime-heading">
                <h2 id="uptime-heading" class="text-lg font-semibold">{text("Uptime")}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-3">
                    {#each [7, 30, 90] as days}
                        <Card.Root class="wg-panel p-5">
                            <p class="font-semibold">{localized("Last :value days", { value: formatNumber(days) })}</p>
                            <p class="mt-3 text-3xl font-semibold text-wg-text">{percentage(data.monitoring.uptime[String(days)]?.uptime.percentage ?? null)}</p>
                            <p class="mt-2 text-sm text-wg-text-muted">{formatNumber(data.monitoring.uptime[String(days)]?.downtime.incidents_count ?? 0)} {text("incidents")}</p>
                        </Card.Root>
                    {/each}
                </div>
            </section>
        {/if}

        <Card.Root as="section" class="wg-panel mt-8 p-5 sm:p-7" aria-labelledby="past-incidents-heading">
            <h2 id="past-incidents-heading" class="text-lg font-semibold">{text("Past incidents")}</h2>
            {#each resolvedIncidentGroups as group (group.label)}
                <h3 class="mt-6 text-sm font-medium text-wg-text-muted">{group.label}</h3>
                <ol class="mt-3 border-s border-wg-border ps-5">
                    {#each group.incidents as incident, index (`resolved-${incident.monitoring_name}-${index}`)}
                        {@render IncidentEntry(incident, "h4")}
                    {/each}
                </ol>
            {:else}
                <Empty.Root class="mt-4 items-start border-0 p-0 text-left"><Empty.Description>{text("No resolved incidents have been recorded.")}</Empty.Description></Empty.Root>
            {/each}
        </Card.Root>

        <Card.Root as="section" class="wg-panel mt-8 p-5 sm:p-7">
            <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                <div>
                    <h2 class="text-lg font-semibold">{text("Subscribe to updates")}</h2>
                    <p class="mt-2 max-w-md text-sm leading-6 text-wg-text-muted">{text("Receive email notifications when this status changes.")}</p>
                </div>
                <form method="POST" class="grid w-full gap-3 md:max-w-md" use:enhance novalidate>
                    <Label class="sr-only" for="subscriber-email">{text("Email address")}</Label>
                    <div class="flex flex-col gap-3 sm:flex-row">
                        <Input id="subscriber-email" class="min-w-0 flex-1" name="email" type="email" autocomplete="email" required placeholder="you@example.com" aria-describedby={form?.error ? "subscriber-email-error" : undefined} value={form?.email ?? ""} />
                        <Button type="submit">{text("Subscribe")}</Button>
                    </div>
                    {#if data.subscriptionNotice}<Alert.Root variant="inline" class="text-sm font-semibold text-wg-status-up-foreground" role="status" aria-live="polite">{text(data.subscriptionNotice)}</Alert.Root>{/if}
                    {#if form?.message}<Alert.Root variant="inline" class="text-sm font-semibold text-wg-status-up-foreground" role="status" aria-live="polite">{text(form.message)}</Alert.Root>{/if}
                    {#if form?.error}<Alert.Root id="subscriber-email-error" variant="destructive" role="alert" aria-live="assertive"><Alert.Description>{text(form.error)}</Alert.Description></Alert.Root>{/if}
                </form>
            </div>
        </Card.Root>

        {#if data.kind === "status_page" && data.footer_text}
            <footer class="mt-8 border-t border-wg-border py-5 text-sm leading-6 text-wg-text-muted">{text(data.footer_text)}</footer>
        {/if}
    </div>
</main>

{#snippet AvailabilityHistory(history: AvailabilityHistoryPresentation)}
    <div class="mt-3 sm:hidden">{@render AvailabilityRange(history.compact)}</div>
    <div class="mt-3 hidden sm:block">{@render AvailabilityRange(history.wide)}</div>
{/snippet}

{#snippet AvailabilityRange(range: AvailabilityRangePresentation)}
    <div class="flex items-start gap-4">
        <div class="min-w-0 flex-1">
            <AvailabilityRibbon class="h-7" points={range.points} pointLabels={range.pointLabels} ariaLabel={range.ariaLabel} startLabel={text(range.startLabel)} endLabel={text(range.endLabel)} />
        </div>
        <span class="flex h-11 min-w-18 shrink-0 items-center justify-end text-sm font-semibold tabular-nums">{percentage(range.uptime)}</span>
    </div>
{/snippet}

{#snippet IncidentEntry(incident: typeof data.incidents[number], heading: "h3" | "h4")}
    <li class="relative pb-6 last:pb-0">
        <span class={`absolute -start-[1.63rem] top-1.5 size-2.5 rounded-full ring-4 ring-wg-surface ${incident.up_at === null ? "bg-wg-status-down-solid" : "bg-wg-status-up-solid"}`} aria-hidden="true"></span>
        <article>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <svelte:element this={heading} class="font-semibold">{incident.monitoring_name}</svelte:element>
                <Badge class={incident.up_at === null ? "bg-wg-status-down text-wg-status-down-foreground" : "bg-wg-status-up text-wg-status-up-foreground"}>{text(incident.up_at === null ? "Ongoing" : "Resolved")}</Badge>
            </div>
            <p class="mt-2 text-sm text-wg-text-muted">{text("Started")} <time datetime={incident.down_at ?? undefined}>{dateTime(incident.down_at)}</time>{#if incident.up_at}{" · "}{text("Resolved")} <time datetime={incident.up_at}>{dateTime(incident.up_at)}</time>{/if}</p>
            <p class="mt-2 text-sm text-wg-text-muted">{text(incident.up_at === null ? "Running for" : "Duration")} {duration(incident.down_at, incident.up_at)}</p>
            {@render Updates(incident.updates)}
        </article>
    </li>
{/snippet}

{#snippet StatusIndicator(status: "up" | "down" | "unknown")}
    <Badge class={`inline-flex min-h-7 items-center gap-1.5 px-2.5 py-1 text-xs font-semibold ${stateClasses(status)}`}>
        {#if status === "up"}<CircleCheck class="size-4" aria-hidden="true" />{:else if status === "down"}<TriangleAlert class="size-4" aria-hidden="true" />{:else}<CircleHelp class="size-4" aria-hidden="true" />{/if}
        <span>{stateLabel(status)}</span>
    </Badge>
{/snippet}

{#snippet Updates(updates: typeof data.incidents[number]["updates"])}
    {#if updates.length > 0}
        <ol class="mt-4 border-s border-wg-border ps-4">
            {#each updates as update, updateIndex (`${update.published_at}-${updateIndex}`)}
                <li class="relative pb-4 last:pb-0">
                    <span class="absolute -start-[1.3rem] top-1.5 size-2 rounded-full bg-wg-surface-selected" aria-hidden="true"></span>
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-semibold">
                        <span>{updateStatusLabel(update.status)}</span>
                        {#if update.published_at}<time class="font-normal text-wg-text-muted" datetime={update.published_at}>{dateTime(update.published_at)}</time>{/if}
                    </p>
                    <p class="mt-1 leading-6 text-wg-text-muted">{update.message}</p>
                </li>
            {/each}
        </ol>
    {/if}
{/snippet}
