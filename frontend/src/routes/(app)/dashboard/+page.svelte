<script lang="ts">
    import { Button as LinkButton } from "#lib/components/ui/button/index.ts";
    import * as Empty from "#lib/components/ui/empty/index.ts";
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { Field, FieldLabel } from "#lib/components/ui/field/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { goto, invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { appRoutes } from "#lib/routes.ts";
    import { formatDateTime, formatNumber } from "#lib/i18n/format.ts";
    import { translate, type TranslationMessages } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import Card from "#lib/components/Card.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import Input from "#lib/components/Input.svelte";
    import FirstRunOnboarding from "#lib/components/FirstRunOnboarding.svelte";
    import AvailabilityRibbon from "#lib/components/AvailabilityRibbon.svelte";
    import MonitoringForm from "#lib/components/MonitoringForm.svelte";
    import Pagination from "#lib/components/Pagination.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import type { DashboardResponse, DashboardService, MonitoringFormOptions, MonitoringMutationResult } from "#lib/api/monitoring.ts";
    import type { FirstPartySession } from "#lib/api/models.ts";

    interface Props {
        data: {
            locale: string;
            messages: TranslationMessages;
            streamed: { dashboard: Promise<DashboardResponse | null> };
            session: FirstPartySession;
        };
    }

    let { data }: Props = $props();
    let dashboardResponse = $state<DashboardResponse | null>(null);
    const dashboard = $derived(dashboardResponse?.data ?? null);
    let dashboardLoadFailed = $state(false);
    let serviceQuery = $state("");
    let activeFilter = $state<"all" | "attention" | "maintenance" | "paused">("all");
    let createOpen = $state(false);
    let createForm = $state<MonitoringFormOptions | null>(null);
    let createdMonitoring = $state<MonitoringMutationResult | null>(null);
    let createLoading = $state(false);
    let createError = $state("");
    const pagination = $derived(dashboardResponse?.meta.service_pagination ?? { current_page: 1, last_page: 1, total: 0, from: null, to: null });
    const services = $derived(dashboard?.services.filter((service) => matchesService(service, serviceQuery, activeFilter)) ?? []);
    const onboardingVisible = $derived(data.session.user.role === "regular"
        && data.session.user.onboarding.completed_at === null
        && data.session.user.onboarding.dismissed_at === null);

    $effect(() => {
        let active = true;
        void data.streamed.dashboard.then((response) => {
            if (active) {
                dashboardResponse = response;
                dashboardLoadFailed = response === null;
            }
        });

        return () => { active = false; };
    });

    function matchesService(service: DashboardService, query: string, filter: typeof activeFilter): boolean {
        const normalizedQuery = query.trim().toLocaleLowerCase();
        const queryMatches = normalizedQuery === "" || `${service.name} ${service.target} ${service.group}`.toLocaleLowerCase().includes(normalizedQuery);
        const filterMatches = filter === "all"
            || (filter === "attention" && ["down", "unknown"].includes(service.status))
            || service.status === filter;

        return queryMatches && filterMatches;
    }

    function statusTone(status: string): "healthy" | "degraded" | "danger" | "neutral" | "paused" {
        if (status === "up") return "healthy";
        if (status === "down") return "danger";
        if (status === "unknown") return "degraded";
        if (status === "paused") return "paused";

        return "neutral";
    }

    function statusLabel(status: string): string {
        return status === "up" ? "Working"
            : status === "down" ? "Down"
                : status === "unknown" ? "Needs a check"
                    : status === "paused" ? "Paused"
                        : status === "maintenance" ? "Maintenance"
                            : status;
    }

    function healthMessage(): string {
        if (dashboard === null) return "Loading website health.";
        if (dashboard.summary.down > 0) return "Some websites are down";
        if (dashboard.summary.unknown > 0) return "Some websites need a recent check";
        if (dashboard.summary.healthy > 0) return "All checked websites are working";
        if (dashboard.summary.maintenance > 0) return "All your websites are under maintenance";

        return "All your websites are paused";
    }

    function healthTone(): "healthy" | "degraded" | "danger" | "neutral" {
        if (dashboard === null) return "neutral";
        if (dashboard.summary.down > 0) return "danger";
        if (dashboard.summary.unknown > 0) return "degraded";
        if (dashboard.summary.healthy > 0) return "healthy";

        return "neutral";
    }

    function healthBadgeLabel(): string {
        if (dashboard === null) return "Loading";
        if (dashboard.summary.down > 0) return "Action needed";
        if (dashboard.summary.unknown > 0) return "Needs a check";
        if (dashboard.summary.healthy > 0) return "Working";
        if (dashboard.summary.maintenance > 0) return "Maintenance";

        return "Paused";
    }

    function statusDotClass(status: string): string {
        if (status === "up") return "bg-wg-status-up-solid";
        if (status === "down") return "bg-wg-status-down-solid";
        if (status === "unknown") return "bg-wg-status-degraded-solid";
        if (status === "maintenance") return "bg-wg-status-maintenance-foreground";

        return "bg-slate-400";
    }

    function serviceRibbonPoint(status: string): "up" | "down" | "degraded" | "no-data" {
        if (status === "up") return "up";
        if (status === "down") return "down";
        if (status === "unknown") return "degraded";
        return "no-data";
    }

    function attentionStatusLabel(type: string): string {
        if (type === "down" || type === "incident") return "Website is down";
        if (type === "delivery") return "Notification delivery issue";

        return "No recent check";
    }

    function attentionTone(type: string): "danger" | "degraded" {
        return type === "down" || type === "incident" ? "danger" : "degraded";
    }

    function attentionBorderClass(type: string): string {
        return type === "down" || type === "incident" ? "border-wg-status-down border-wg-status-down" : "border-wg-status-degraded border-wg-status-degraded";
    }

    function dateTime(value: string | null): string {
        if (value === null) return "Not checked yet";

        return formatDateTime(value, "—");
    }

    function paginationHref(page: number): string {
        return page === 1 ? appRoutes.dashboard : `${appRoutes.dashboard}?service_page=${page}`;
    }

    async function openCreateModal(): Promise<void> {
        if (createLoading) return;

        createLoading = true;
        createError = "";
        createdMonitoring = null;

        try {
            createForm = (await requestFirstPartyApi<MonitoringFormOptions>("/api/monitorings/form-options")).data;
            createOpen = true;
        } catch (exception) {
            createError = exception instanceof FirstPartyApiError ? exception.message : "The monitoring form could not be loaded.";
        } finally {
            createLoading = false;
        }
    }

    function handleCreateSuccess(monitoring: MonitoringMutationResult): void {
        createdMonitoring = monitoring;
    }

    async function finishCreate(): Promise<void> {
        createOpen = false;
        createdMonitoring = null;
        await invalidateAll();
    }

    function handleCreateDialogClose(): void {
        if (createdMonitoring) {
            void finishCreate();
        }
    }
</script>

    {#snippet attentionCard(dashboardData: DashboardResponse["data"])}
            <Card title="Needs attention" titleId="attention-heading" description="Websites with an issue, or notification delivery problems.">
                {#if dashboardData.attention.length === 0}
                    <Empty.Description class="m-0 text-sm text-wg-text-muted">No websites need attention.</Empty.Description>
                {:else}
                    <ul class="m-0 grid list-none gap-3 p-0">
                        {#each dashboardData.attention as item}
                            <li>
                                <Surface variant="inset" class={`rounded-xl border bg-transparent p-3 shadow-none ${attentionBorderClass(item.type)}`}>
                                    {#if item.monitoring_id}
                                        <LinkButton variant="link" class="block min-h-0 border-0 p-0 text-left text-base leading-normal font-normal tracking-normal text-wg-text hover:no-underline active:translate-y-0" href={`/monitorings/${item.monitoring_id}`}>
                                            <div class="flex flex-wrap items-center justify-between gap-3">
                                                <p class="m-0 font-bold">{item.monitoring_name ?? "Website"}</p>
                                                <StatusBadge tone={attentionTone(item.type)} label={attentionStatusLabel(item.type)} />
                                            </div>
                                            <p class="mb-0 mt-1 text-sm text-wg-text-muted">{item.monitoring_target}</p>
                                            <span class="mt-2 inline-block text-sm font-semibold text-wg-text">View website details <span aria-hidden="true">→</span></span>
                                        </LinkButton>
                                    {:else}
                                        <div class="flex flex-wrap items-center justify-between gap-3">
                                            <p class="m-0 font-bold">{formatNumber(item.count ?? 0)} <span>notification deliveries</span></p>
                                            <StatusBadge tone={attentionTone(item.type)} label={attentionStatusLabel(item.type)} />
                                        </div>
                                        <p class="mb-0 mt-1 text-sm text-wg-text-muted">Review failed delivery configuration.</p>
                                    {/if}
                                </Surface>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </Card>
    {/snippet}

<svelte:head><title>Dashboard | WebGuard</title></svelte:head>

<main class="mx-auto w-[min(76rem,calc(100%_-_2rem))] py-6 sm:py-10">
    <header class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-[clamp(2rem,6vw,3rem)] leading-[1.1] font-semibold">Monitoring overview</h1>
            <p class="mt-3 max-w-2xl leading-6 text-wg-text-muted">Check which websites are working, which need attention, and when they were last checked.</p>
        </div>
        {#if dashboard?.capabilities.can_create_monitoring && dashboard.summary.total > 0 && !onboardingVisible}
            <Button type="button" loading={createLoading} onclick={openCreateModal}>Add your website</Button>
        {/if}
    </header>

    {#if createError}<Alert variant="destructive" class="mb-6 text-sm font-bold">{createError}</Alert>{/if}

    {#if dashboard === null}
        <Surface as="section" class="p-6 text-sm text-wg-text-muted" aria-busy={!dashboardLoadFailed}>
            <Alert variant="inline" role={dashboardLoadFailed ? "alert" : "status"} aria-live="polite">
                {dashboardLoadFailed ? "Dashboard data could not be loaded. Refresh to try again." : "Loading your website health and recent activity…"}
            </Alert>
        </Surface>
    {:else}
    {#if dashboard.on_call.on_call_now.length > 0 || dashboard.on_call.my_next_shift}
        <Card title={translate("On call", data.locale, data.messages)} description={translate("Current coverage across your teams", data.locale, data.messages)}>
            <div class="grid gap-5 sm:grid-cols-2">
                <section aria-labelledby="on-call-now-heading">
                    <h2 id="on-call-now-heading" class="text-sm font-semibold">{translate("On call now", data.locale, data.messages)}</h2>
                    {#if dashboard.on_call.on_call_now.length === 0}<p class="mt-2 text-sm text-wg-text-muted">{translate("No active on-call shifts", data.locale, data.messages)}</p>
                    {:else}<ul class="mt-2 grid gap-2 p-0">{#each dashboard.on_call.on_call_now as shift (`${shift.schedule_id}-${shift.user_id}`)}<li class="list-none rounded-lg border border-wg-border px-3 py-2"><p class="m-0 font-medium">{shift.user_name}</p><p class="mt-1 text-sm text-wg-text-muted">{shift.team_name} · {shift.schedule_name}</p></li>{/each}</ul>{/if}
                </section>
                <section aria-labelledby="my-next-shift-heading">
                    <h2 id="my-next-shift-heading" class="text-sm font-semibold">{translate("My next shift", data.locale, data.messages)}</h2>
                    {#if dashboard.on_call.my_next_shift}<LinkButton variant="link" class="mt-2 min-h-0 border-0 p-0 text-left" href={`/teams/${dashboard.on_call.my_next_shift.team_id}`}><span>{dashboard.on_call.my_next_shift.team_name} · {dashboard.on_call.my_next_shift.schedule_name}</span></LinkButton><p class="mt-1 text-sm text-wg-text-muted">{formatDateTime(dashboard.on_call.my_next_shift.starts_at, "—")} – {formatDateTime(dashboard.on_call.my_next_shift.ends_at, "—")}</p>
                    {:else}<p class="mt-2 text-sm text-wg-text-muted">{translate("No upcoming shifts assigned", data.locale, data.messages)}</p>{/if}
                </section>
            </div>
        </Card>
    {/if}
    {#if onboardingVisible}
        <FirstRunOnboarding
            onboarding={data.session.user.onboarding}
            hasActiveMonitoring={dashboard.summary.total > dashboard.summary.paused}
            firstMonitoringId={dashboard.services[0]?.id ?? null}
            onAddWebsite={openCreateModal}
        />
    {/if}

    {#if dashboard.summary.total === 0}
        {#if !onboardingVisible}
            <EmptyState title="No websites yet" description="Add your website and WebGuard will check it automatically.">
                {#snippet action()}<Button type="button" loading={createLoading} onclick={openCreateModal}>Add your website</Button>{/snippet}
            </EmptyState>
        {/if}
    {:else}
        {#if dashboard.attention.length > 0}<div class="mb-6">{@render attentionCard(dashboard)}</div>{/if}

        <Card title="Website health" titleId="health-heading" description={healthMessage()}>
            {#snippet actions()}<StatusBadge tone={healthTone()} label={healthBadgeLabel()} />{/snippet}
            <p class="mb-4 mt-0 text-sm font-semibold text-wg-text-muted" aria-live="polite"><span class="font-bold tabular-nums text-wg-text">{formatNumber(dashboard.summary.total)}</span> <span>websites</span></p>
            <dl class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                {#each [["healthy", "Working"], ["down", "Down"], ["unknown", "Needs a check"], ["paused", "Paused"], ["maintenance", "Maintenance"]] as [key, label]}
                    <Surface variant="inset" class={`rounded-xl border-0 bg-wg-surface-muted p-3 shadow-none ${key === "down" && dashboard.summary.down > 0 ? "ring-1 ring-wg-status-down-foreground/30" : key === "unknown" && dashboard.summary.unknown > 0 ? "ring-1 ring-wg-status-degraded-foreground/30" : ""}`}>
                        <dt class="text-xs font-bold text-wg-text-muted">{label}</dt>
                        <dd class={`mt-1 text-2xl font-bold tabular-nums ${key === "down" && dashboard.summary.down > 0 ? "text-wg-status-down-foreground" : key === "unknown" && dashboard.summary.unknown > 0 ? "text-wg-status-degraded-foreground" : "text-wg-text"}`}>{formatNumber(dashboard.summary[key as keyof typeof dashboard.summary])}</dd>
                    </Surface>
                {/each}
            </dl>
        </Card>

        {#if dashboard.attention.length === 0}<div class="mt-6">{@render attentionCard(dashboard)}</div>{/if}

        <div class="mt-6">
            <Card title={translate("Quick actions", data.locale, data.messages)} titleId="quick-actions-heading">
                <ul class="m-0 flex list-none flex-wrap gap-3 p-0">
                    {#if dashboard.capabilities.can_create_monitoring}<li><Button type="button" variant="secondary" loading={createLoading} onclick={openCreateModal}>{translate("Add website", data.locale, data.messages)}</Button></li>{/if}
                    {#if dashboard.capabilities.can_manage_maintenance}<li><LinkButton variant="outline" href={appRoutes.maintenance}>{translate("Schedule maintenance", data.locale, data.messages)}</LinkButton></li>{/if}
                    <li><LinkButton variant="outline" href={appRoutes.statusPages}>{translate("Post a status update", data.locale, data.messages)}</LinkButton></li>
                    <li><LinkButton variant="outline" href={appRoutes.incidents}>{translate("Review incidents", data.locale, data.messages)}</LinkButton></li>
                    <li><LinkButton variant="outline" href={appRoutes.profile}>{translate("Connect an AI assistant", data.locale, data.messages)}</LinkButton></li>
                </ul>
            </Card>
        </div>

        <div class="mt-6">
            <Card title="Your websites" titleId="services-heading" description="Current status and last check for each website.">
                <div class="mb-4 grid gap-3 lg:grid-cols-[minmax(14rem,1fr)_auto] lg:items-end">
                    <Field class="min-w-0">
                        <FieldLabel for="dashboard-website-search">Search websites</FieldLabel>
                        <Input id="dashboard-website-search" bind:value={serviceQuery} type="search" placeholder="Search by name or address" />
                    </Field>
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Website status filters">
                    {#each [["all", "All"], ["attention", "Needs attention"], ["maintenance", "Maintenance"], ["paused", "Paused"]] as [filter, label]}
                        <Button class={`min-h-11 rounded-full px-4 py-2 text-sm ${activeFilter === filter ? "" : "border-wg-border bg-wg-surface text-wg-text hover:bg-wg-surface-muted"}`} variant={activeFilter === filter ? "primary" : "secondary"} aria-pressed={activeFilter === filter} type="button" onclick={() => (activeFilter = filter as typeof activeFilter)}>{label}</Button>
                    {/each}
                    </div>
                </div>
                <p class="sr-only" role="status" aria-live="polite">{formatNumber(services.length)} websites shown</p>
                {#if services.length === 0}
                    <Empty.Root class="mt-5 items-start border-0 p-0 text-left [text-wrap:wrap]"><Empty.Description class="text-sm text-wg-text-muted">No websites match your search or filters.</Empty.Description></Empty.Root>
                {:else}
                    <div class="mt-5 divide-y divide-wg-border border-y border-wg-border">
                        {#each services as service (service.id)}
                            <LinkButton variant="ghost" class="flex min-h-0 flex-col items-stretch justify-start gap-3 rounded-none border-0 px-0 py-4 text-base leading-normal font-normal tracking-normal text-wg-text no-underline transition hover:bg-wg-surface-muted active:translate-y-0 sm:flex-row sm:items-center sm:justify-between" href={`/monitorings/${service.id}`}>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class={`size-2.5 shrink-0 rounded-full ${statusDotClass(service.status)}`} aria-hidden="true"></span>
                                        <span class="sr-only">Current status: {statusLabel(service.status)}</span>
                                        <h3 class="truncate text-base font-bold">{service.name}</h3>
                                        <StatusBadge tone={statusTone(service.status)} label={statusLabel(service.status)} />
                                        {#if service.open_incident}<StatusBadge tone="danger" label="Incident" />{/if}
                                    </div>
                                    <p class="mt-1 truncate text-sm text-wg-text-muted">{service.target} · {service.group}</p>
                                    <AvailabilityRibbon class="mt-2 max-w-7" points={[serviceRibbonPoint(service.status)]} ariaLabel={`${translate("Current status:", data.locale, data.messages)} ${translate(statusLabel(service.status), data.locale, data.messages)} · ${service.name}`} />
                                </div>
                                <div class="shrink-0 text-sm text-wg-text-muted sm:text-right">
                                    <p>{service.response_time_ms === null ? "—" : `${formatNumber(Math.round(service.response_time_ms))} ms`}</p>
                                    <p class="mt-1 text-xs">{dateTime(service.last_checked_at)}</p>
                                </div>
                            </LinkButton>
                        {/each}
                    </div>
                {/if}
                <div class="mt-4"><Pagination page={pagination.current_page} pages={pagination.last_page} href={paginationHref} /></div>
            </Card>
        </div>

        <section class="mt-6 grid gap-6 lg:grid-cols-2">
            <Card title="Maintenance" description="Scheduled and active maintenance windows.">
                {#if dashboard.maintenance.length === 0}
                    <Empty.Description class="text-sm text-wg-text-muted">No maintenance windows are scheduled.</Empty.Description>
                {:else}
                    <ul class="m-0 grid list-none gap-3 p-0">
                        {#each dashboard.maintenance as maintenance}
                            <li>
                                <Surface variant="inset" class="rounded-xl border-wg-border bg-transparent p-3 shadow-none">
                                    <div class="flex items-center justify-between gap-3"><p class="font-bold">{maintenance.monitoring_name}</p><StatusBadge tone="neutral" label={maintenance.status === "active" ? "Active" : "Upcoming"} /></div>
                                    <p class="mt-1 text-sm text-wg-text-muted">Starts {dateTime(maintenance.starts_at)}</p>
                                </Surface>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </Card>

            <Card title="Recent incidents" description="Latest incidents for monitorings you can access.">
                {#if dashboard.recent_incidents.length === 0}
                    <Empty.Description class="text-sm text-wg-text-muted">No recent incidents.</Empty.Description>
                {:else}
                    <ul class="m-0 grid list-none gap-3 p-0">
                        {#each dashboard.recent_incidents as incident}
                            <li><Surface variant="inset" class="rounded-xl border-wg-border bg-transparent p-3 shadow-none"><p class="font-bold">{incident.monitoring_name ?? "Monitoring"}</p><p class="mt-1 text-sm text-wg-text-muted">Started {dateTime(incident.down_at)} · {incident.resolved ? "Resolved incident" : "Open incident"}</p>{#if incident.monitoring_id}<a class="mt-2 inline-flex text-sm font-semibold text-wg-text underline-offset-4 hover:underline" href={`/incidents/${encodeURIComponent(incident.id)}`}>{translate("Incident details", data.locale, data.messages)}</a>{/if}</Surface></li>
                        {/each}
                    </ul>
                {/if}
            </Card>

        </section>
    {/if}
    {/if}
</main>

<Dialog bind:open={createOpen} onclose={handleCreateDialogClose} title={createdMonitoring ? (createdMonitoring.lifecycle_status === "active" ? "Website monitoring started" : "Website saved") : "Add your website"} description={createdMonitoring ? (createdMonitoring.lifecycle_status === "active" ? "WebGuard is checking your website. The first results may take a few minutes." : "Monitoring is paused. Start it from the website details page to receive checks.") : "Enter a website address to start a standard availability check."} size="wide">
    {#if createdMonitoring}
        {@const createdMonitoringId = createdMonitoring.id}
        {@const createdLifecycleStatus = createdMonitoring.lifecycle_status}
        <div class="grid gap-5">
            <Card title={createdMonitoring.name} description={createdLifecycleStatus === "active" ? "WebGuard is monitoring this website." : "Monitoring is paused. Start it from the website details page to receive checks."}>
                {#snippet actions()}<StatusBadge tone={createdLifecycleStatus === "active" ? "healthy" : "paused"} label={createdLifecycleStatus === "active" ? "Monitoring is active" : "Paused"} />{/snippet}
            </Card>
            <div class="flex flex-wrap justify-end gap-3">
                <Button variant="secondary" type="button" onclick={finishCreate}>Done</Button>
                <Button type="button" onclick={() => goto(`/monitorings/${createdMonitoringId}`)}>View website details</Button>
            </div>
        </div>
    {:else if createForm}
        <MonitoringForm options={createForm} action="/api/monitorings" method="POST" presentation="first-website" onSuccess={handleCreateSuccess} onCancel={() => (createOpen = false)} />
    {/if}
</Dialog>
