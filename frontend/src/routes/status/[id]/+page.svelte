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
    import Button from "#lib/components/Button.svelte";
    import Input from "#lib/components/Input.svelte";
    import AppearanceSelector from "#lib/components/AppearanceSelector.svelte";
    import LocaleSelector from "#lib/components/LocaleSelector.svelte";
    import AvailabilityRibbon from "#lib/components/AvailabilityRibbon.svelte";
    import type { PublicStatusPayload } from "#lib/api/public-status.ts";

    interface FormState {
        email?: string;
        error?: string;
        message?: string;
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

    function text(value: string): string {
        return translate(value, data.locale, data.messages);
    }

    const statusLabel = $derived(text(data.status === "up" ? "All systems operational" : data.status === "down" ? "Major service outage" : data.status === "unknown" ? "Status unavailable" : "Partial service disruption"));
    const statusClasses = $derived(data.status === "up" ? "border-wg-status-up bg-wg-status-up text-wg-status-up-foreground" : data.status === "down" ? "border-wg-status-down bg-wg-status-down text-wg-status-down-foreground" : data.status === "unknown" ? "border-wg-border bg-wg-surface-muted text-wg-text" : "border-wg-status-degraded bg-wg-status-degraded text-wg-status-degraded-foreground");
    const maintenanceComponents = $derived((data.components ?? []).filter((component) => component.has_maintenance));
    const activeIncidents = $derived(data.incidents.filter((incident) => incident.up_at === null));
    const resolvedIncidents = $derived(data.incidents.filter((incident) => incident.up_at !== null));
    const stateLabel = (status: string) => text(status === "up" ? "Operational" : status === "down" ? "Down" : "Unknown");
    const uptime90 = $derived(data.monitoring?.uptime["90"]?.uptime.percentage ?? null);
    const calendarDays = $derived(Object.values(data.uptime_calendar ?? {}).flatMap((month) => month.days).filter((day) => day.date.slice(0, 10) <= new Date().toISOString().slice(0, 10)).slice(-30));
    const calendarPoints = $derived(calendarDays.map((day) => day.uptime_percentage === null ? "no-data" as const : day.uptime_percentage >= 97.5 ? "up" as const : day.uptime_percentage >= 90 ? "degraded" as const : "down" as const));
    const calendarPointLabels = $derived(calendarDays.map((day) => `${calendarDayLabel(day.date)}: ${percentage(day.uptime_percentage)} ${text("Uptime")}`));
    function dateTime(value: string | null): string {
        return formatDateTime(value, text("Not recorded"));
    }

    function updateStatusLabel(status: string): string {
        return text(status.charAt(0).toUpperCase() + status.slice(1));
    }

    function monitoringTypeLabel(type: string): string {
        const labels: Record<string, string> = {
            http: "HTTP",
            keyword: "Keyword",
            ping: "Ping",
            port: "Port",
            heartbeat: "Heartbeat",
            server_health: "Server health",
            dns_record: "DNS record",
            domain_expiration: "Domain expiration",
        };

        return text(labels[type] ?? type);
    }

    function percentage(value: number | null): string {
        return value === null ? text("No data") : formatPercentage(value);
    }

    function stateClasses(status: "up" | "down" | "unknown"): string {
        return status === "up" ? "bg-wg-status-up text-wg-status-up-foreground" : status === "down" ? "bg-wg-status-down text-wg-status-down-foreground" : "bg-wg-surface-muted text-wg-text-muted";
    }

    function calendarDayLabel(value: string): string {
        return formatDateTime(value, "Not recorded", {
            month: "short", day: "numeric", year: "numeric",
        });
    }

</script>

<svelte:head><title>{text(data.name)} | WebGuard Status</title><meta name="description" content={text(data.description ?? `Current status for ${data.name}.`)} /><meta name="robots" content={data.kind === "status_page" ? "index, follow" : "noindex, nofollow"} /></svelte:head>

<a class="status-skip-link" href="#status-content">{text("Skip to status content")}</a>
<main id="status-content" class="min-h-screen px-4 py-8 sm:px-6 sm:py-14" style:--wg-accent={data.kind === "status_page" ? data.accent_color ?? undefined : undefined}>
    <div class="mx-auto w-full max-w-4xl">
        <header><div class="flex items-center justify-between gap-4"><a class="flex min-w-0 items-center gap-3 text-wg-text no-underline" href="/" aria-label="WebGuard">{#if data.kind === "status_page" && data.logo_url}<img class="size-10 shrink-0 object-contain" src={data.logo_url} alt="" />{:else}<img class="size-10 shrink-0 rounded-xl bg-white object-contain p-0.5" src="/brand/webguard-logo-128.webp" alt="" />{/if}<span class="font-extrabold tracking-tight">WebGuard</span></a><div class="flex gap-2" aria-label={text("Page preferences")}><AppearanceSelector endpoint={null} menuAlign="right" menuPlacement="below" variant="surface" /><LocaleSelector initialLocale={data.locale} endpoint={null} menuAlign="right" menuPlacement="below" variant="surface" /></div></div><h1 class="mt-5 text-[1.75rem] leading-9 font-semibold">{text(data.name)}</h1>{#if data.description}<p class="mt-4 max-w-2xl leading-7 text-wg-text-muted">{text(data.description)}</p>{/if}{#if data.kind === "monitoring" && data.monitoring?.target}<a class="mt-4 inline-block break-all text-sm font-bold text-wg-text" href={data.monitoring.target} target="_blank" rel="noreferrer">{data.monitoring.target}</a>{/if}{#if data.kind === "status_page" && data.footer_text}<p class="mx-auto mt-4 max-w-2xl text-sm text-wg-text-muted">{data.footer_text}</p>{/if}</header>

        <Alert.Root role="region" class={`mt-8 rounded-panel border px-5 py-4 shadow-none ${statusClasses}`} aria-label={text("Overall service status")}>
            <div class="flex items-center gap-4">
                {#if data.status === "up"}<CircleCheck class="size-6 shrink-0" aria-hidden="true" />{:else if data.status === "down"}<TriangleAlert class="size-6 shrink-0" aria-hidden="true" />{:else}<CircleHelp class="size-6 shrink-0" aria-hidden="true" />{/if}
                <h2 class="text-lg font-semibold">{statusLabel}</h2>
            </div>
        </Alert.Root>

        {#if activeIncidents.length > 0}<section class="mt-6" aria-labelledby="active-incidents-heading"><Card.Root class="border-wg-status-down p-5 sm:p-6"><h2 id="active-incidents-heading" class="text-base font-semibold">{text("Active incidents")}</h2><ul class="mt-3 divide-y divide-wg-border">{#each activeIncidents as incident, index (`active-${incident.monitoring_name}-${index}`)}<li class="py-3 first:pt-0 last:pb-0"><div class="flex flex-wrap items-center justify-between gap-2"><span class="font-semibold">{incident.monitoring_name}</span><span class="text-sm text-wg-text-muted">{text("Ongoing")} · {text("Started")} <time datetime={incident.down_at}>{dateTime(incident.down_at)}</time></span></div>{@render Updates(incident.updates)}</li>{/each}</ul></Card.Root></section>{/if}

        {#if data.kind === "status_page" && maintenanceComponents.length > 0}<section class="mt-6" aria-labelledby="maintenance-heading"><Card.Root class="border-wg-border p-5 sm:p-6"><h2 id="maintenance-heading" class="text-base font-semibold">{text("Scheduled maintenance")}</h2><ul class="mt-4 grid gap-2">{#each maintenanceComponents as component (component.id)}<li class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-wg-surface-muted px-4 py-3"><span class="font-semibold">{component.name}</span><Badge class="bg-wg-status-maintenance text-wg-status-maintenance-foreground">{text("Maintenance")}</Badge></li>{/each}</ul></Card.Root></section>{/if}

        {#if data.kind === "status_page" && data.announcement}<Alert.Root role="region" class="mt-6 rounded-panel border border-wg-border bg-wg-surface p-5 text-wg-text sm:p-6" aria-labelledby="status-page-announcement"><p class="text-xs font-medium text-wg-text-muted">{text("Announcement")}</p><h2 id="status-page-announcement" class="mt-2 text-base font-semibold">{text(data.announcement.title)}</h2><p class="mt-3 whitespace-pre-line leading-6">{text(data.announcement.message)}</p>{#if data.announcement.published_at}<p class="mt-4 text-xs text-wg-text-muted ">{text("Published")} {dateTime(data.announcement.published_at)}</p>{/if}</Alert.Root>{/if}

        {#if data.kind === "status_page"}<section class="mt-8 grid gap-4" aria-label={text("Service components")}>{#each data.components ?? [] as component (component.id)}<Card.Root as="section" class="p-5 sm:p-6"><div class="flex flex-wrap items-start justify-between gap-3"><div class="min-w-0"><h2 class="text-base font-semibold">{text(component.name)}</h2>{#if component.description}<p class="mt-2 text-sm leading-6 text-wg-text-muted">{text(component.description)}</p>{/if}</div>{@render StatusIndicator(component.status)}</div><div class="mt-4 divide-y divide-wg-border">{#each component.monitorings as monitoring (monitoring.id)}<div class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between"><div class="min-w-0"><p class="font-semibold">{monitoring.name}</p><p class="mt-1 text-sm text-wg-text-muted">{monitoringTypeLabel(monitoring.type)}{#if monitoring.last_checked_at}{" · "}{text("Last checked")} {dateTime(monitoring.last_checked_at)}{/if}</p></div><div class="flex shrink-0 flex-wrap items-center gap-2">{#if monitoring.is_under_maintenance}<Badge class="gap-1.5 bg-wg-status-maintenance text-wg-status-maintenance-foreground"><TriangleAlert class="size-4" aria-hidden="true" />{text("Maintenance")}</Badge>{/if}{@render StatusIndicator(monitoring.status)}</div></div>{/each}</div></Card.Root>{/each}</section>{:else if data.monitoring}<Card.Root as="section" class="mt-6 p-5 sm:p-6"><div class="flex flex-wrap items-start justify-between gap-4"><div><h2 class="text-base font-semibold">{text(data.name)}</h2><p class="mt-2 text-sm text-wg-text-muted">{monitoringTypeLabel(data.monitoring.type)}{#if data.monitoring.last_checked_at} · {text("Last checked")} {dateTime(data.monitoring.last_checked_at)}{/if}</p></div><div class="flex flex-wrap gap-2">{#if data.monitoring.is_under_maintenance}<Badge class="gap-1.5 bg-wg-status-maintenance text-wg-status-maintenance-foreground"><TriangleAlert class="size-4" aria-hidden="true" />{text("Maintenance")}</Badge>{/if}{@render StatusIndicator(data.status)}</div></div>{#if data.monitoring.maintenance_window}<Alert.Root variant="inline" role="note" class="mt-5 rounded-xl bg-wg-status-maintenance p-4 text-sm text-wg-status-maintenance-foreground"><Alert.Title class="font-bold">{text(data.monitoring.maintenance_window.active ? "Maintenance in progress" : "Upcoming maintenance")}</Alert.Title><Alert.Description class="mt-1 text-inherit [text-wrap:wrap]">{dateTime(data.monitoring.maintenance_window.starts_at)} · {data.monitoring.maintenance_window.ends_at ? dateTime(data.monitoring.maintenance_window.ends_at) : text("Open-ended")}</Alert.Description></Alert.Root>{/if}{#if data.monitoring.http_status_code}<p class="mt-5 text-sm text-wg-text-muted">HTTP {data.monitoring.http_status_code}</p>{/if}</Card.Root>{/if}

        {#if calendarDays.length > 0}<Card.Root as="section" class="mt-8 p-5 sm:p-6">
            <h2 class="text-base font-semibold">{text("30-day uptime")}</h2>
            <p class="mt-2 text-sm text-wg-text-muted">{text("Each bar represents a day of aggregated availability.")}</p>
            <AvailabilityRibbon class="mt-5 h-8 w-full" points={calendarPoints} pointLabels={calendarPointLabels} ariaLabel={text("Daily availability over the last 30 days")} />
        </Card.Root>{/if}

        {#if data.kind === "monitoring" && data.monitoring}<section class="mt-8"><h2 class="text-base font-semibold">{text("Uptime")}</h2><div class="mt-4 grid gap-4 sm:grid-cols-3">{#each [7, 30, 90] as days}<Card.Root class="p-5"><p class="font-bold">{text("Last")} {formatNumber(days)} {text("days")}</p><p class="mt-3 text-3xl font-bold text-wg-text">{percentage(data.monitoring.uptime[String(days)]?.uptime.percentage ?? null)}</p>{#if days === 90 && uptime90 !== null}<div class="mt-4"><svg class="h-2 w-full overflow-hidden rounded-full" role="progressbar" aria-label={text("Last 90 days")} aria-valuemin="0" aria-valuemax="100" aria-valuenow={Math.min(100, Math.max(0, uptime90))}><rect width="100%" height="100%" class="fill-wg-surface-muted" /><rect width={`${Math.min(100, Math.max(0, uptime90))}%`} height="100%" class="fill-wg-status-up-foreground" /></svg></div>{/if}<p class="mt-2 text-sm text-wg-text-muted">{formatNumber(data.monitoring.uptime[String(days)]?.downtime.incidents_count ?? 0)} {text("incidents")}</p></Card.Root>{/each}</div></section>{/if}

        <Card.Root as="section" class="mt-8 p-5 sm:p-6"><div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between"><div><h2 class="text-base font-semibold">{text("Subscribe to updates")}</h2><p class="mt-2 text-sm leading-6 text-wg-text-muted">{text("Receive email notifications when this status changes.")}</p></div><form method="POST" class="grid w-full gap-3 md:max-w-md" use:enhance novalidate><Label class="sr-only" for="subscriber-email">{text("Email address")}</Label><div class="flex flex-col gap-3 sm:flex-row"><Input id="subscriber-email" class="min-w-0 flex-1" name="email" type="email" autocomplete="email" required placeholder="you@example.com" aria-describedby={form?.error ? "subscriber-email-error" : undefined} value={form?.email ?? ""} /><Button type="submit">{text("Subscribe")}</Button></div>{#if data.subscriptionNotice}<Alert.Root variant="inline" class="text-sm font-bold text-wg-status-up-foreground" role="status" aria-live="polite">{text(data.subscriptionNotice)}</Alert.Root>{/if}{#if form?.message}<Alert.Root variant="inline" class="text-sm font-bold text-wg-status-up-foreground" role="status" aria-live="polite">{text(form.message)}</Alert.Root>{/if}{#if form?.error}<Alert.Root id="subscriber-email-error" variant="destructive" role="alert" aria-live="assertive"><Alert.Description>{text(form.error)}</Alert.Description></Alert.Root>{/if}</form></div></Card.Root>

        <Card.Root as="section" class="mt-8 p-5 sm:p-6"><h2 class="text-base font-semibold">{text("Recent incidents")}</h2>{#if resolvedIncidents.length === 0}<Empty.Root class="mt-4 items-start border-0 p-0 text-left"><Empty.Description>{text("No resolved incidents have been recorded.")}</Empty.Description></Empty.Root>{:else}<div class="mt-4 divide-y divide-wg-border">{#each resolvedIncidents as incident, index (`${incident.monitoring_name}-${index}`)}<article class="py-5 first:pt-0 last:pb-0"><div class="flex flex-wrap items-center justify-between gap-3"><h3 class="font-bold">{incident.monitoring_name}</h3><Badge class="bg-wg-status-up text-wg-status-up-foreground">{text("Resolved")}</Badge></div><p class="mt-2 text-sm text-wg-text-muted">{text("Started")} <time datetime={incident.down_at}>{dateTime(incident.down_at)}</time> · {text("Resolved")} <time datetime={incident.up_at}>{dateTime(incident.up_at)}</time></p>{@render Updates(incident.updates)}</article>{/each}</div>{/if}</Card.Root>
    </div>
</main>

{#snippet StatusIndicator(status: "up" | "down" | "unknown")}
    <Badge class={`inline-flex min-h-7 items-center gap-1.5 px-2.5 py-1 text-xs font-semibold ${stateClasses(status)}`}>
        {#if status === "up"}<CircleCheck class="size-4" aria-hidden="true" />{:else if status === "down"}<TriangleAlert class="size-4" aria-hidden="true" />{:else}<CircleHelp class="size-4" aria-hidden="true" />{/if}
        <span>{stateLabel(status)}</span>
    </Badge>
{/snippet}

{#snippet Updates(updates: typeof data.incidents[number]["updates"])}{#if updates.length > 0}<ul class="mt-3 grid gap-3">{#each updates as update, updateIndex (`${update.published_at}-${updateIndex}`)}<li class="rounded-lg bg-wg-surface-muted p-3"><p class="flex items-center gap-2 text-sm font-semibold"><span class="size-2 shrink-0 rounded-full bg-wg-surface-selected" aria-hidden="true"></span>{updateStatusLabel(update.status)}</p><p class="mt-1 text-sm leading-6 text-wg-text-muted">{update.message}</p><p class="mt-1 text-xs text-wg-text-muted"><time datetime={update.published_at}>{dateTime(update.published_at)}</time></p></li>{/each}</ul>{/if}{/snippet}
