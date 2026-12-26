<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { requestConfirmation } from "#lib/confirmation.ts";
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";
    import { Separator } from "#lib/components/ui/separator/index.ts";
    import { EmptyDescription } from "#lib/components/ui/empty/index.ts";
    import * as Card from "#lib/components/ui/card/index.ts";
    import * as DropdownMenu from "#lib/components/ui/dropdown-menu/index.ts";
    import { Button, buttonVariants } from "#lib/components/ui/button/index.ts";
    import { cn } from "#lib/utils.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { Textarea } from "#lib/components/ui/textarea/index.ts";
    import { goto, invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { appRoutes } from "#lib/routes.ts";
    import { formatDateTime, formatNumber, formatPercentage } from "#lib/i18n/format.ts";
    import { translate, type TranslationMessages } from "#lib/i18n/localize.ts";
    import { availabilityState } from "#lib/availability.ts";
    import Dialog from "#lib/components/Dialog.svelte";
    import MonitoringAnalytics from "#lib/components/MonitoringAnalytics.svelte";
    import MonitoringTypeResults from "#lib/components/MonitoringTypeResults.svelte";
    import MonitoringForm from "#lib/components/MonitoringForm.svelte";
    import ServerHealthOverview from "#lib/components/ServerHealthOverview.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import NavIcon from "#lib/components/NavIcon.svelte";
    import { notificationChannelLabel } from "#lib/notification-channels.ts";
    import type { MonitoringDetailData, MonitoringFormOptions, MonitoringMutationResult, MonitoringSummary } from "#lib/api/monitoring.ts";
    import { monitoringTypeName } from "#lib/monitoring-type.ts";

    interface Props {
        data: {
            locale: string;
            messages: TranslationMessages;
            monitoring: MonitoringSummary & { is_flapping?: boolean };
            detail: MonitoringDetailData;
            incidentsMeta: { limit: number; offset: number; has_more: boolean; next_offset: number | null };
            recentChecksMeta: { limit: number; has_more: boolean; next_offset: number | null };
            uptimeCalendarMeta: { oldest_available_month: string | null };
        };
    }
    let { data }: Props = $props();
    const monitoringIsFlapping = $derived(Boolean(data.monitoring.is_flapping));
    let deleting = $state(false);
    let resettingResults = $state(false);
    let editForm = $state<MonitoringFormOptions | null>(null);
    let editLoading = $state(false);
    let editOpen = $state(false);
    let error = $state("");
    let badgeCopied = $state(false);
    let slaBadgeOpen = $state(false);
    let lifecyclePending = $state(false);

    const slaBadgeSnippet = $derived(
        `<div data-webguard-sla-badge data-monitoring="${data.detail.summary.id}" data-range="90" data-theme="auto" data-size="compact"></div>\n\u003cscript src="${data.detail.summary.sla_badge_script_url}" async\u003e\u003c/script\u003e`,
    );

    function text(value: string): string {
        return translate(value, data.locale, data.messages);
    }

    async function copySlaBadgeSnippet(event: MouseEvent): Promise<void> {
        try {
            await navigator.clipboard.writeText(slaBadgeSnippet);
            badgeCopied = true;
            window.setTimeout(() => (badgeCopied = false), 2000);
        } catch {
            // Clipboard blocked: select the snippet so the user can copy it manually.
            (event.currentTarget as HTMLElement).closest("section")?.querySelector("textarea")?.select();
        }
    }

    const linkedTarget = $derived(targetUrl(data.monitoring.target));
    const hasResponseTimes = $derived(data.detail.type_results.type !== "domain_expiration" && (data.detail.type_results.type !== "heartbeat" || data.detail.response_times.data.some((point) => point.avg !== null)));
    // `valid` is null until a certificate was checked, and stays null for types without one.
    const certificate = $derived(data.detail.ssl?.valid == null ? null : data.detail.ssl);
    const availabilityPeriods = $derived(data.detail.availability_periods);
    const checkLocations = $derived(data.monitoring.check_locations ?? data.detail.summary.check_regions.map((code) => ({ code, name: code })));
    const availabilityRibbonPoints = $derived(data.detail.heatmap.slice(0, 24).map(availabilityState));

    function statusTone(): "healthy" | "degraded" | "danger" | "neutral" | "paused" {
        if (data.monitoring.lifecycle_status === "paused") return "paused";
        if (data.detail.current_check.status === "up") return "healthy";
        if (data.detail.current_check.status === "down") return "danger";
        if (data.detail.current_check.status === "unknown") return "degraded";
        return "neutral";
    }

    function statusLabel(): string {
        if (data.monitoring.lifecycle_status === "paused") return text("Paused");
        return data.detail.current_check.status === "up" ? text("Up") : data.detail.current_check.status === "down" ? text("Down") : text("Unknown");
    }

    function timestamp(value: string | null): string {
        return formatDateTime(value, "—", {
            month: "short", day: "numeric", year: "numeric",
            hour: "numeric", minute: "2-digit",
        });
    }

    function intervalLabel(seconds: number | null): string {
        if (seconds === null || seconds <= 0) return text("Waiting for the first result");
        return seconds % 60 === 0
            ? translate("Checked every :value minutes", data.locale, data.messages).replace(":value", formatNumber(seconds / 60))
            : translate("Checked every :value seconds", data.locale, data.messages).replace(":value", formatNumber(seconds));
    }

    function targetUrl(target: string): string | null {
        try {
            const url = new URL(target);
            return ["http:", "https:"].includes(url.protocol) ? url.toString() : null;
        } catch {
            return null;
        }
    }

    function availability(days: "7" | "30" | "90"): string {
        const percentage = availabilityPeriods[days]?.uptime.percentage;
        return percentage === null || percentage === undefined ? "—" : formatPercentage(percentage);
    }

    async function remove(): Promise<void> {
        if (deleting || !(await requestConfirmation({ title: text("Delete monitoring?"), description: text("Monitoring :name will be permanently deleted.").replace(":name", data.monitoring.name), confirmLabel: text("Delete") }))) return;

        deleting = true;
        error = "";

        try {
            await requestFirstPartyApi(`/api/monitorings/${data.monitoring.id}`, { method: "DELETE" });
            await goto(appRoutes.monitorings);
        } catch (exception) {
            error = exception instanceof FirstPartyApiError ? exception.message : text("The monitoring could not be deleted.");
        } finally {
            deleting = false;
        }
    }

    async function resetResults(): Promise<void> {
        if (resettingResults || !(await requestConfirmation({ title: text("Reset monitoring results?"), description: text("Reset all results for :name? This also removes its check history and incidents.").replace(":name", data.monitoring.name), confirmLabel: text("Reset results") }))) return;

        resettingResults = true;
        error = "";

        try {
            await requestFirstPartyApi(`/api/monitorings/${data.monitoring.id}/results`, { method: "DELETE" });
            await invalidateAll();
        } catch (exception) {
            error = exception instanceof FirstPartyApiError ? exception.message : translate("The monitoring results could not be reset.", data.locale, data.messages);
        } finally {
            resettingResults = false;
        }
    }

    async function toggleLifecycle(): Promise<void> {
        if (lifecyclePending) return;

        lifecyclePending = true;
        error = "";

        try {
            const { data: results } = await requestFirstPartyApi<Array<{ id: string; success: boolean; message?: string }>>("/api/monitorings/bulk", {
                method: "POST",
                body: JSON.stringify({ monitoring_ids: [data.monitoring.id], action: data.monitoring.lifecycle_status === "paused" ? "resume" : "pause" }),
            });
            if (!results.every((result) => result.success)) {
                error = text(results.find((result) => !result.success)?.message ?? "The monitoring status could not be updated.");
                return;
            }
            await invalidateAll();
        } catch (exception) {
            error = exception instanceof FirstPartyApiError ? exception.message : text("The monitoring status could not be updated.");
        } finally {
            lifecyclePending = false;
        }
    }

    async function openEdit(): Promise<void> {
        if (editLoading) return;

        editLoading = true;
        error = "";

        try {
            editForm = (await requestFirstPartyApi<MonitoringFormOptions>(`/api/monitorings/${data.monitoring.id}/form-options`)).data;
            editOpen = true;
        } catch (exception) {
            error = exception instanceof FirstPartyApiError ? exception.message : text("The monitoring editor could not be loaded.");
        } finally {
            editLoading = false;
        }
    }

    function closeEdit(): void {
        editOpen = false;
        editForm = null;
    }

    async function handleEditSuccess(_monitoring: MonitoringMutationResult): Promise<void> {
        closeEdit();
        await invalidateAll();
    }
</script>

<svelte:head><title>{data.monitoring.name} | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title={data.monitoring.name} back={{ href: appRoutes.monitorings, label: translate("Back to monitorings", data.locale, data.messages) }}>
        {#snippet meta()}
            <Badge variant="neutral" class="rounded-lg px-2.5 py-1 text-xs font-medium">{translate(monitoringTypeName(data.monitoring.type), data.locale, data.messages)}</Badge>
        {/snippet}
        {#snippet details()}
            <div class="mt-1 flex min-w-0 items-center gap-1.5 text-xs text-wg-text-muted">
                {#if linkedTarget}
                    <a class="inline-flex min-w-0 items-center gap-1.5 break-all font-mono text-wg-text-muted underline-offset-2 hover:text-wg-text hover:underline" href={linkedTarget} target="_blank" rel="noreferrer">
                        {data.monitoring.target}<NavIcon name="external" size={13} />
                    </a>
                {:else}
                    <span class="break-all font-mono">{data.monitoring.target}</span>
                {/if}
            </div>
        {/snippet}
        {#snippet actions()}
            <Button variant="outline" class="min-h-9" onclick={() => (slaBadgeOpen = true)}>{text("Share badge")}</Button>
            {#if data.monitoring.can_manage}
                <Button variant="outline" class="min-h-9" disabled={lifecyclePending} onclick={toggleLifecycle}>{text(data.monitoring.lifecycle_status === "paused" ? "Resume" : "Pause")}</Button>
                <Button class="min-h-9" disabled={editLoading} onclick={openEdit}>{text("Edit")}</Button>
                <DropdownMenu.Root>
                    <DropdownMenu.Trigger class={cn(buttonVariants({ variant: "outline", size: "icon" }), "size-9 min-h-0 cursor-pointer border-wg-focus p-0")} aria-label={text("More monitoring actions")} title={text("More monitoring actions")}><NavIcon name="ellipsis" size={18} /><ChevronDownIcon class="size-4" aria-hidden="true" /></DropdownMenu.Trigger>
                    <DropdownMenu.Content variant="raised" class="w-48 p-1.5 text-wg-text" sideOffset={8} portalProps={{ to: "#localized-app" }}>
                        <DropdownMenu.Group>
                            <DropdownMenu.Item class="cursor-pointer px-3 py-2" disabled={resettingResults} onSelect={resetResults}>{translate("Reset results", data.locale, data.messages)}</DropdownMenu.Item>
                            <DropdownMenu.Item variant="destructive" class="cursor-pointer px-3 py-2" disabled={deleting} onSelect={remove}>{text("Delete monitoring")}</DropdownMenu.Item>
                        </DropdownMenu.Group>
                    </DropdownMenu.Content>
                </DropdownMenu.Root>
            {/if}
        {/snippet}
    </PageHeader>

        {#if data.monitoring.latest_check === null && data.monitoring.initial_results_wait_minutes !== null && data.monitoring.initial_results_wait_minutes !== undefined}
            <Alert role="note" class="mb-6 rounded-xl border-wg-border bg-wg-surface-muted p-4 leading-6 text-wg-text dark:border-wg-border dark:bg-wg-surface-muted ">{text(data.monitoring.initial_results_wait_minutes === 1 ? "The first check is scheduled on the next monitoring poll and usually starts within about :minutes minute. Queue pressure can delay it." : "The first check is scheduled on the next monitoring poll and usually starts within about :minutes minutes. Queue pressure can delay it.").replace(":minutes", formatNumber(data.monitoring.initial_results_wait_minutes))}</Alert>
        {/if}

        <Card.Root as="section" class="mt-5 overflow-hidden" aria-label={text("Monitoring summary")}>
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-wg-border px-5 py-4 sm:px-6">
                <div>
                    <p class="text-xs text-wg-text-muted">{text("Status")}</p>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <StatusBadge tone={statusTone()} label={statusLabel()} />
                        {#if data.detail.current_check.status_code !== null}<span class="font-mono text-xs tabular-nums text-wg-text-muted">HTTP {data.detail.current_check.status_code}</span>{/if}
                    </div>
                </div>
                {#if monitoringIsFlapping}<span class="text-xs font-medium text-wg-status-degraded-foreground">{text("Flapping detected")}</span>{/if}
            </div>
            <dl class={`grid grid-cols-2 ${hasResponseTimes ? "md:grid-cols-3" : "md:grid-cols-2"}`}>
                <div class="min-w-0 border-b border-r border-wg-border px-5 py-4 md:border-b-0 md:px-6"><dt class="text-xs text-wg-text-muted">{text("Uptime")} · {text("Last 90 days")}</dt><dd class="mt-1 font-mono text-xl font-semibold tabular-nums">{availability("90")}</dd></div>
                {#if hasResponseTimes}<div class="min-w-0 border-b border-wg-border px-5 py-4 md:border-r md:border-b-0 md:px-6"><dt class="text-xs text-wg-text-muted">{text("Average response time")}</dt><dd class="mt-1 font-mono text-xl font-semibold tabular-nums">{data.detail.response_times.aggregated.avg === null ? "—" : `${formatNumber(Math.round(data.detail.response_times.aggregated.avg))} ms`}</dd></div>{/if}
                <div class="min-w-0 border-b border-wg-border px-5 py-4 md:border-b-0 md:px-6"><dt class="text-xs text-wg-text-muted">{text("Last check")}</dt><dd class="mt-1 break-words font-mono text-sm font-medium tabular-nums">{timestamp(data.detail.current_check.checked_at)}</dd><p class="mt-1 text-xs text-wg-text-muted">{intervalLabel(data.detail.current_check.interval)}</p></div>
            </dl>
            <div class="px-5 pb-4 pt-3 sm:px-6">
                <p class="text-xs text-wg-text-muted">{text("Last 7 days")}: <span class="font-mono tabular-nums text-wg-text">{availability("7")}</span><span class="px-2">·</span>{text("Last 30 days")}: <span class="font-mono tabular-nums text-wg-text">{availability("30")}</span></p>
                {#if data.detail.maintenance.active}<p class="mt-3 text-sm text-wg-status-degraded-foreground">{text("Maintenance in progress")}</p>{/if}
                {#if monitoringIsFlapping}<p class="mt-2 text-sm text-wg-text-muted">{text("Repeated status alerts are grouped until this monitoring remains stable.")}</p>{/if}
                <MonitoringTypeResults detail={data.detail} locationLabels={checkLocations} />
            </div>
        </Card.Root>
        <div class="mt-4 min-w-0">
            {#if data.detail.server_health_telemetry}
                <ServerHealthOverview detail={data.detail} monitoringId={data.monitoring.id} />
            {/if}
            <MonitoringAnalytics detail={data.detail} monitoringId={data.monitoring.id} incidentsMeta={data.incidentsMeta} recentChecksMeta={data.recentChecksMeta} uptimeCalendarMeta={data.uptimeCalendarMeta} availabilityPoints={availabilityRibbonPoints} locationLabels={checkLocations} />
            {#if error}<Alert variant="destructive" class="mt-4 text-sm">{error}</Alert>{/if}
            {#if data.monitoring.can_manage || certificate}
            <section class="mt-8 border-t border-wg-border pt-5" aria-labelledby="monitoring-context-heading">
                <h2 id="monitoring-context-heading" class="text-lg font-medium">{text("Monitoring details")}</h2>
                <div class="mt-3 grid gap-3 md:grid-cols-2">
                {#if data.monitoring.can_manage}<Card.Root as="section"><Card.Header class="block px-6 py-5"><Card.Title class="font-extrabold">{text("Ownership and groups")}</Card.Title><p class="mt-1 text-sm text-wg-text-muted">{text("Understand where this monitoring belongs.")}</p></Card.Header><Card.Content class="grid gap-5 p-6 text-sm"><div><p class="text-[0.6875rem] font-extrabold text-wg-text-muted">{text("Owner")}</p><p class="mt-1 font-extrabold">{data.detail.summary.ownership.name ?? text("Private monitoring")}</p><p class="mt-1 text-wg-text-muted">{text(data.detail.summary.ownership.type === "team" ? "Team" : "Private")}</p></div><div><p class="text-[0.6875rem] font-extrabold text-wg-text-muted">{text("Groups")}</p>{#if data.detail.summary.groups.length > 0}<div class="mt-3 flex flex-wrap gap-2">{#each data.detail.summary.groups as group}<Badge variant="outline" class="rounded-full bg-wg-surface-muted px-2.5 py-1 text-xs font-bold text-wg-text">{group.name}</Badge>{/each}</div>{:else}<p class="mt-2 text-wg-text-muted">{text("No groups")}</p>{/if}</div></Card.Content></Card.Root>{/if}
                {#if certificate}<Card.Root as="section"><Card.Header class="block px-6 py-5"><Card.Title class="font-extrabold">{text("SSL certificate")}</Card.Title></Card.Header><Card.Content class="p-6"><div class="flex items-start justify-between gap-3"><p class="text-sm text-wg-text-muted">{certificate.valid ? text("Valid until :time").replace(":time", timestamp(certificate.expiration)) : text("Certificate validation failed")}</p><Badge variant="dot" class={`mt-1 size-2.5 ${certificate.valid ? "bg-wg-status-up-solid" : "bg-wg-status-down-solid"}`} aria-hidden="true" /></div>{#if certificate.issuer}<p class="mt-3 text-[0.6875rem] font-extrabold text-wg-text-muted">{text("Issuer")}</p><p class="mt-1 break-words text-sm font-bold">{certificate.issuer}</p>{/if}</Card.Content></Card.Root>{/if}
                {#if data.monitoring.can_manage}<Card.Root as="section"><Card.Header class="block px-6 py-5"><Card.Title class="font-extrabold">{text("Next maintenance")}</Card.Title></Card.Header><Card.Content class="p-6">{#if data.detail.maintenance.starts_at}<p class="text-sm font-extrabold">{text(data.detail.maintenance.active ? "Maintenance active" : "Maintenance scheduled")}</p><p class="mt-1 text-sm text-wg-text-muted">{text("Starts :time").replace(":time", timestamp(data.detail.maintenance.starts_at))}</p>{:else if data.detail.maintenance.has_recurring_window}<p class="text-sm text-wg-text-muted">{text("A recurring maintenance window is configured.")}</p>{:else}<EmptyDescription class="text-sm text-wg-text-muted">{text("No maintenance planned.")}</EmptyDescription>{/if}</Card.Content></Card.Root>
                <Card.Root as="section"><Card.Header class="block px-6 py-5"><Card.Title class="font-extrabold">{text("Notifications")}</Card.Title></Card.Header><Card.Content class="p-6">{#if data.detail.summary.notification_channels.length > 0}<p class="text-[0.6875rem] font-extrabold text-wg-text-muted">{text("Channels")}</p><div class="mt-3 flex flex-wrap gap-2">{#each data.detail.summary.notification_channels as channel}<Badge variant="neutral" class="rounded-full px-2.5 py-1 font-bold text-wg-text">{notificationChannelLabel(channel)}</Badge>{/each}</div>{:else}<EmptyDescription class="text-sm text-wg-text-muted">{text("No channels enabled.")}</EmptyDescription>{/if}</Card.Content></Card.Root>
                <Card.Root as="section"><Card.Header class="block px-6 py-5"><Card.Title class="font-extrabold">{text("Status pages")}</Card.Title></Card.Header><Card.Content class="p-6">{#if data.detail.summary.status_pages.length > 0}<ul class="m-0 grid list-none gap-2 p-0">{#each data.detail.summary.status_pages as statusPage}<li><a class="text-sm font-bold text-wg-text no-underline hover:text-wg-text" href={appRoutes.statusPages}>{statusPage.name}</a></li>{/each}</ul>{:else}<p class="text-sm text-wg-text-muted">{text("Not published on a status page.")}</p>{/if}</Card.Content></Card.Root>{/if}
                </div>
            </section>
            {/if}
        </div>
</PageContainer>

<Dialog bind:open={slaBadgeOpen} title={text("Share badge")} description={text("SLA badge embed code")} size="wide">
    <div class="grid gap-4">
        <p class="text-sm text-wg-text-muted">{data.detail.summary.public_status_enabled ? text("Place this snippet on your website, footer, customer portal, or status overview. The badge is public only while public status is enabled.") : text("Enable Public Status in the monitoring settings to embed the badge.")}</p>
        {#if data.detail.summary.public_status_enabled}
            <p class="text-sm text-wg-text-muted">{text('Add data-language="de" to force German. Otherwise, the badge follows the page language and defaults to English.')}</p>
            <div class="grid gap-2">
                <div class="flex items-center justify-between gap-3"><span id="sla-badge-snippet-label" class="text-sm font-medium">{text("SLA badge embed code")}</span><Button type="button" variant="outline" onclick={copySlaBadgeSnippet}>{badgeCopied ? text("Copied") : text("Copy")}</Button></div>
                <Textarea value={slaBadgeSnippet} readonly rows={2} wrap="off" aria-labelledby="sla-badge-snippet-label" class="resize-none overflow-x-auto font-mono text-xs leading-6" />
                <span class="sr-only" aria-live="polite">{badgeCopied ? text("Copied") : ""}</span>
            </div>
        {/if}
    </div>
</Dialog>

{#if editForm}
    <Dialog bind:open={editOpen} title={text("Monitoring")} description={text("Basics")} size="wide" onclose={closeEdit}>
        <MonitoringForm
            options={editForm}
            action={`/api/monitorings/${editForm.monitoring?.id}`}
            method="PATCH"
            presentation="edit-modal"
            onSuccess={handleEditSuccess}
            onCancel={closeEdit}
        />
    </Dialog>
{/if}
