<script lang="ts">
    import CheckIcon from "@lucide/svelte/icons/check";
    import XIcon from "@lucide/svelte/icons/x";
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";
    import { Separator } from "#lib/components/ui/separator/index.ts";
    import * as Card from "#lib/components/ui/card/index.ts";
    import { Field as FormField, FieldLabel } from "#lib/components/ui/field/index.ts";
    import * as Empty from "#lib/components/ui/empty/index.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import DataTable from "#lib/components/DataTable.svelte";
    import AvailabilityRibbon from "#lib/components/AvailabilityRibbon.svelte";
    import * as Table from "#lib/components/ui/table/index.ts";
    import * as Collapsible from "#lib/components/ui/collapsible/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { Checkbox } from "#lib/components/ui/checkbox/index.ts";
    import * as Popover from "#lib/components/ui/popover/index.ts";
    import { invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { appRoutes } from "#lib/routes.ts";
    import { formatDateTime, formatNumber, formatPercentage } from "#lib/i18n/format.ts";
    import Button from "#lib/components/Button.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import { requestConfirmation } from "#lib/confirmation.ts";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import Input from "#lib/components/Input.svelte";
    import MonitoringForm from "#lib/components/MonitoringForm.svelte";
    import MonitoringImportWizard from "#lib/components/MonitoringImportWizard.svelte";
    import Pagination from "#lib/components/Pagination.svelte";
    import Select from "#lib/components/Select.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import type { DashboardResponse, MonitoringCardsResponse, MonitoringFormOptions, MonitoringHeatmapPoint, MonitoringListResponse, MonitoringMutationResult, MonitoringSummary } from "#lib/api/monitoring.ts";
    import type { MonitoringTag } from "#lib/api/monitoring.ts";
    import { page } from "$app/state";
    import { goto } from "$app/navigation";
    import { translate } from "#lib/i18n/localize.ts";

    type QuickView = "all" | "attention" | "paused" | "maintenance";
    type SortOrder = "name_asc" | "name_desc" | "status";

    interface Props {
        data: {
            filters: { lifecycleStatus: string; search: string; tag: string; quickView: string; types: string[]; group: string; sort: string };
            streamed: {
                monitorings: Promise<MonitoringListResponse | null>;
                dashboard: Promise<DashboardResponse | null>;
                cards: Promise<MonitoringCardsResponse>;
            };
        };
    }

    let { data }: Props = $props();
    let monitorings = $state<MonitoringListResponse | null>(null);
    let monitoringsLoadFailed = $state(false);
    let dashboard = $state<DashboardResponse["data"] | null>(null);
    let dashboardLoadFailed = $state(false);
    let cards = $state<MonitoringCardsResponse["data"]>({});
    let quickView = $state<QuickView>("all");
    let selectedTypes = $state<string[]>([]);
    let selectedGroup = $state("");
    let sortOrder = $state<SortOrder>("name_asc");
    let createOpen = $state(false);
    let importOpen = $state(false);
    let createForm = $state<MonitoringFormOptions | null>(null);
    let selectedTemplate = $state("");
    let createLoading = $state(false);
    let createError = $state("");
    let tags = $state<MonitoringTag[]>([]);
    let selectedIds = $state<string[]>([]);
    let bulkAction = $state("");
    let bulkError = $state("");
    let bulkResults = $state<Array<{id:string;success:boolean;message?:string}>>([]);
    let bulkTagIds = $state<string[]>([]);
    let bulkGroupId = $state("");
    let tagsPopoverOpen = $state(false);
    let groupPopoverOpen = $state(false);
    let tagsQuery = $state("");
    let groupQuery = $state("");
    let bulkBarCenter = $state<"viewport" | "expanded" | "collapsed">("viewport");
    type SavedView = { id: string; name: string; filters: Record<string, string> };
    let savedViews = $state<SavedView[]>([]);
    let savedViewName = $state("");
    let savedViewNotice = $state("");
    let density = $state<"comfortable" | "compact">("comfortable");
    let advancedFiltersOpen = $state(false);
    $effect(() => { density = localStorage.getItem("monitorings-density") === "compact" ? "compact" : "comfortable"; });
    function setDensity(value: "comfortable" | "compact"): void { density = value; localStorage.setItem("monitorings-density", value); }
    const text = (value: string): string => translate(value, page.data.locale, page.data.messages);

    const allSystemsOperational = $derived(dashboard?.overall_state === "healthy");
    const openIncidents = $derived(dashboard?.recent_incidents.filter((incident) => !incident.resolved) ?? []);
    const monitoringTypes = [
        ["http", "HTTP"], ["ping", "Ping"], ["keyword", "Keyword"], ["port", "Port"],
        ["heartbeat", "Heartbeat"], ["server_health", "Server health"],
        ["domain_expiration", "Domain expiration"], ["dns_record", "DNS record"],
    ] as const;
    const groupOptions = $derived(
        [...new Map([...(monitorings?.meta.groups ?? []), ...(monitorings?.data ?? []).flatMap((monitoring) => monitoring.groups)].map((group) => [group.id, group])).values()]
            .sort((left, right) => left.name.localeCompare(right.name)),
    );
    const visibleMonitorings = $derived(monitorings?.data ?? []);
    $effect(() => {
        if (typeof window === "undefined") return;
        const shell = document.querySelector<HTMLElement>("#main-content")?.parentElement;
        if (!shell) return;
        const updateCenter = (): void => {
            if (window.matchMedia("(max-width: 54rem)").matches) {
                bulkBarCenter = "viewport";
                return;
            }
            bulkBarCenter = Number.parseFloat(getComputedStyle(shell).paddingLeft) >= 200 ? "expanded" : "collapsed";
        };
        updateCenter();
        const observer = new ResizeObserver(updateCenter);
        observer.observe(shell);
        window.addEventListener("resize", updateCenter);
        return () => { observer.disconnect(); window.removeEventListener("resize", updateCenter); };
    });
    $effect(() => {
        void requestFirstPartyApi<MonitoringTag[]>("/api/monitoring-tags").then((response) => { tags = response.data; }).catch(() => { tags = []; });
        void requestFirstPartyApi<SavedView[]>("/api/monitoring-saved-views").then((response) => { savedViews = response.data; }).catch(() => { savedViews = []; });
        let active = true;
        void data.streamed.monitorings.then((response) => {
            if (active) {
                monitorings = response;
                monitoringsLoadFailed = response === null;
                quickView = data.filters.quickView as QuickView;
                selectedTypes = [...data.filters.types];
                selectedGroup = data.filters.group;
                sortOrder = data.filters.sort as SortOrder;
            }
        });
        void data.streamed.dashboard.then((response) => {
            if (active) {
                dashboard = response?.data ?? null;
                dashboardLoadFailed = response === null;
            }
        });
        void data.streamed.cards.then((response) => {
            if (active) cards = response.data;
        });

        return () => { active = false; };
    });

    function card(monitoring: MonitoringSummary) { return cards[monitoring.id]; }
    function monitoringStatus(monitoring: MonitoringSummary): "up" | "down" | "unknown" | null { return card(monitoring)?.status ?? monitoring.latest_check?.status ?? null; }
    function statusTone(monitoring: MonitoringSummary): "healthy" | "degraded" | "danger" | "neutral" | "paused" {
        if (monitoring.lifecycle_status === "paused") return "paused";
        if (monitoringStatus(monitoring) === "up") return "healthy";
        if (monitoringStatus(monitoring) === "down") return "danger";
        if (monitoringStatus(monitoring) === "unknown") return "degraded";
        return "neutral";
    }
    function statusLabel(monitoring: MonitoringSummary): string {
        if (monitoring.lifecycle_status === "paused") return "Paused";
        if (monitoring.latest_check === null) return "Waiting for results";
        return monitoringStatus(monitoring) === "up" ? "Operational" : monitoringStatus(monitoring) === "down" ? "Down" : "Unknown";
    }
    function checkedAt(monitoring: MonitoringSummary): string {
        if (monitoring.latest_check?.checked_at === null || monitoring.latest_check === null) return "No result yet";
        return formatDateTime(monitoring.latest_check.checked_at, "No result yet");
    }
    function heatmapPoints(monitoring: MonitoringSummary): Array<MonitoringHeatmapPoint | null> {
        const points = card(monitoring)?.heatmap ?? [];
        return [...points.slice(0, 24), ...Array<MonitoringHeatmapPoint | null>(Math.max(0, 24 - points.length)).fill(null)];
    }
    function uptimePercentage(monitoring: MonitoringSummary): string {
        const points = card(monitoring)?.heatmap ?? [];
        const uptime = points.reduce((total, point) => total + point.uptime, 0);
        const downtime = points.reduce((total, point) => total + point.downtime, 0);

        return uptime + downtime === 0 ? "—" : formatPercentage((uptime / (uptime + downtime)) * 100, 1);
    }
    function heatmapClass(point: MonitoringHeatmapPoint | null): string {
        if (point === null || point.uptime === point.downtime) return "bg-wg-surface-muted";
        return point.uptime > point.downtime ? "bg-wg-status-up-solid" : "bg-wg-status-down-solid";
    }
    function ribbonPoints(monitoring: MonitoringSummary): Array<"up" | "down" | "no-data"> {
        return heatmapPoints(monitoring).map((point) => point === null || point.uptime === point.downtime ? "no-data" : point.uptime > point.downtime ? "up" : "down");
    }
    function paginationHref(page: number): string {
        const params = new URLSearchParams();
        if (page > 1) params.set("page", String(page));
        if (data.filters.search !== "") params.set("search", data.filters.search);
        if (data.filters.lifecycleStatus !== "") params.set("lifecycle_status", data.filters.lifecycleStatus);
        if (data.filters.tag !== "") params.set("tag", data.filters.tag);
        addListFilters(params);
        return params.size === 0 ? appRoutes.monitorings : `${appRoutes.monitorings}?${params}`;
    }

    function addListFilters(params: URLSearchParams): void {
        if (quickView !== "all") params.set("quick_view", quickView);
        for (const type of selectedTypes) params.append("types[]", type);
        if (selectedGroup !== "") params.set("group", selectedGroup);
        if (sortOrder !== "name_asc") params.set("sort", sortOrder);
    }

    function updateListUrl(): void {
        const params = new URLSearchParams();
        if (data.filters.search !== "") params.set("search", data.filters.search);
        if (data.filters.lifecycleStatus !== "") params.set("lifecycle_status", data.filters.lifecycleStatus);
        if (data.filters.tag !== "") params.set("tag", data.filters.tag);
        addListFilters(params);
        void goto(params.size === 0 ? appRoutes.monitorings : `${appRoutes.monitorings}?${params}`);
    }

    function setQuickView(view: QuickView): void { quickView = view; updateListUrl(); }
    function toggleType(type: string): void {
        selectedTypes = selectedTypes.includes(type) ? selectedTypes.filter((selectedType) => selectedType !== type) : [...selectedTypes, type];
        updateListUrl();
    }
    function setGroup(group: string): void { selectedGroup = group; updateListUrl(); }
    function setSort(sort: SortOrder): void { sortOrder = sort; updateListUrl(); }

    async function saveView(): Promise<void> {
        const name = savedViewName.trim();
        if (!name) return;
        try {
            const response = await requestFirstPartyApi<SavedView>("/api/monitoring-saved-views", { method: "POST", body: JSON.stringify({ name, filters: { search: data.filters.search, lifecycle_status: data.filters.lifecycleStatus, tag: data.filters.tag, quick_view: quickView, types: selectedTypes.join(","), group: selectedGroup, sort: sortOrder } }) });
            savedViews = [...savedViews, response.data]; savedViewName = ""; savedViewNotice = text("View saved");
        } catch (exception) { savedViewNotice = exception instanceof FirstPartyApiError ? exception.message : text("Could not save view"); }
    }
    function applyView(view: SavedView): void {
        const filters = view.filters;
        quickView = (["all", "attention", "paused", "maintenance"].includes(filters.quick_view) ? filters.quick_view : "all") as QuickView;
        selectedTypes = filters.types ? filters.types.split(",").filter(Boolean) : [];
        selectedGroup = filters.group || "";
        sortOrder = (["name_asc", "name_desc", "status"].includes(filters.sort) ? filters.sort : "name_asc") as SortOrder;
        const params = new URLSearchParams();
        if (filters.search) params.set("search", filters.search);
        if (filters.lifecycle_status) params.set("lifecycle_status", filters.lifecycle_status);
        if (filters.tag) params.set("tag", filters.tag);
        addListFilters(params);
        void goto(params.size === 0 ? appRoutes.monitorings : `${appRoutes.monitorings}?${params}`);
    }
    async function deleteView(view: SavedView): Promise<void> {
        try { await requestFirstPartyApi(`/api/monitoring-saved-views/${view.id}`, { method: "DELETE" }); savedViews = savedViews.filter((item) => item.id !== view.id); savedViewNotice = text("View deleted"); }
        catch { savedViewNotice = text("Could not delete view"); }
    }

    function toggleSelected(id: string): void { selectedIds = selectedIds.includes(id) ? selectedIds.filter((selected) => selected !== id) : [...selectedIds, id]; }
    function selectVisible(checked: boolean): void { selectedIds = checked ? [...new Set([...selectedIds, ...visibleMonitorings.map((item) => item.id)])] : selectedIds.filter((id) => !visibleMonitorings.some((item) => item.id === id)); }
    async function runBulk(action: string): Promise<void> {
        if (!selectedIds.length) return;
        bulkAction = action; bulkError = ""; bulkResults = [];
        try {
            const body: Record<string, unknown> = { monitoring_ids: selectedIds, action };
            if (action === "set_tags") body.tag_ids = bulkTagIds;
            if (action === "move_to_group") body.group_id = bulkGroupId;
            const result = await requestFirstPartyApi<Array<{id:string;success:boolean;message?:string}>>("/api/monitorings/bulk", { method: "POST", body: JSON.stringify(body) });
            bulkResults = result.data;
            selectedIds = selectedIds.filter((id) => !result.data.find((item) => item.id === id)?.success);
            await invalidateAll();
        } catch (exception) { bulkError = exception instanceof FirstPartyApiError ? exception.message : text("Bulk action failed"); }
        finally { bulkAction = ""; }
    }

    async function confirmBulkDelete(): Promise<boolean> {
        const names = visibleMonitorings.filter((monitoring) => selectedIds.includes(monitoring.id)).map((monitoring) => monitoring.name);
        if (!selectedIds.length) return false;
        const visibleNames = names.slice(0, 3).join(", ");
        // The selection can span pages, so count every selected monitoring and not only the visible ones.
        const unnamed = selectedIds.length - Math.min(names.length, 3);
        const andMore = unnamed > 0 ? ` ${text("and :count more").replace(":count", String(unnamed))}` : "";
        const confirmed = await requestConfirmation({
            title: "Delete :count selected monitorings?",
            description: "Selected monitorings: :names:andMore. This action cannot be undone.",
            confirmLabel: "Delete",
            replacements: { count: String(selectedIds.length), names: visibleNames, andMore },
        });
        if (!confirmed) return false;
        await runBulk("delete");
        return bulkError === "";
    }

    async function handleCreateSuccess(_monitoring: MonitoringMutationResult): Promise<void> {
        createOpen = false;
        await invalidateAll();
    }

    async function openCreateModal(): Promise<void> {
        if (createLoading) return;

        createLoading = true;
        createError = "";

        try {
            createForm = (await requestFirstPartyApi<MonitoringFormOptions>("/api/monitorings/form-options")).data;
            createOpen = true;
        } catch (exception) {
            createError = exception instanceof FirstPartyApiError ? exception.message : "The monitoring form could not be loaded.";
        } finally {
            createLoading = false;
        }
    }

</script>

<svelte:head><title>Monitorings | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title="Monitorings" description="Keep system health, monitoring groups, status pages, and incident patterns in one operational view.">
        {#snippet actions()}
            {#if dashboard?.capabilities.can_create_monitoring}
                <Button class="min-h-9 w-full sm:w-auto" variant="secondary" type="button" onclick={() => (importOpen = true)}>Import</Button>
                <Button class="min-h-9 w-full sm:w-auto" type="button" loading={createLoading} onclick={openCreateModal}>Create</Button>
            {/if}
        {/snippet}
    </PageHeader>

    {#if createError}<Alert variant="destructive" class="mb-5 text-sm font-bold">{createError}</Alert>{/if}

    {#if monitorings === null}
        <Card.Root class="p-6 text-sm text-wg-text-muted" role={monitoringsLoadFailed ? "alert" : "status"} aria-live="polite" aria-busy={!monitoringsLoadFailed}>
            {monitoringsLoadFailed ? "Monitorings could not be loaded. Refresh to try again." : "Loading your monitorings…"}
        </Card.Root>
    {:else}
    <Card.Root as="section" class="mb-5 p-4 sm:p-5" aria-labelledby="filters-heading">
        <div class="grid gap-4">
        <fieldset class="min-w-0">
        <legend id="filters-heading" class="text-sm font-semibold">Quick views</legend>
        <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="filters-heading">
            {#each [["all", "All"], ["attention", "Needs attention"], ["paused", "Paused"], ["maintenance", "In maintenance"]] as [view, label]}
                <Button class={`min-h-10 rounded-lg px-3 py-2 text-sm normal-case ${quickView === view ? "" : "border-wg-border bg-wg-surface-muted text-wg-text hover:bg-wg-surface"}`} variant={quickView === view ? "primary" : "secondary"} aria-pressed={quickView === view} type="button" onclick={() => setQuickView(view as QuickView)}>{label}</Button>
            {/each}
        </div>
        </fieldset>
        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
            <form class="grid min-w-0 gap-3 sm:grid-cols-[minmax(0,1.5fr)_minmax(9rem,1fr)]" method="GET">
                <FormField class="min-w-0"><FieldLabel for="monitoring-filter-search">Search monitorings</FieldLabel><Input id="monitoring-filter-search" name="search" type="search" value={data.filters.search} placeholder="Search by name, target, port or keyword" /></FormField>
                <FormField class="min-w-0"><FieldLabel for="tag-filter">Tag</FieldLabel><Select id="tag-filter" name="tag" value={data.filters.tag} onchange={(event) => event.currentTarget.form?.requestSubmit()}><option value="">All tags</option>{#each tags as tag}<option value={tag.id}>{tag.name}</option>{/each}</Select></FormField>
                <input name="lifecycle_status" type="hidden" value={data.filters.lifecycleStatus} />
                <input name="quick_view" type="hidden" value={quickView} />
                {#each selectedTypes as type}<input name="types[]" type="hidden" value={type} />{/each}
                <input name="group" type="hidden" value={selectedGroup} /><input name="sort" type="hidden" value={sortOrder} />
            </form>
            <div class="grid gap-2"><span class="text-sm font-medium" aria-hidden="true">{text("Density")}</span><div class="flex gap-2" role="group" aria-label={text("Density")}>{#each ["comfortable", "compact"] as const as option (option)}<Button class="min-h-10" type="button" variant={density === option ? "primary" : "secondary"} aria-pressed={density === option} onclick={() => setDensity(option)}>{option === "compact" ? text("Compact") : text("Comfortable")}</Button>{/each}</div></div>
        </div>
        <fieldset class="min-w-0">
            <legend class="mb-2 text-sm font-semibold">{text("Saved views")}</legend>
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end">
                <label class="grid min-w-0 gap-1 text-sm sm:w-72"><span>{text("View name")}</span><Input bind:value={savedViewName} maxlength={64} /></label><Button class="min-h-10 w-full sm:w-auto" type="button" onclick={saveView} disabled={!savedViewName.trim()}>{text("Save view")}</Button>
            </div>
            {#if savedViewNotice}<p class="mt-2 text-sm" role="status" aria-live="polite">{savedViewNotice}</p>{/if}
            {#if savedViews.length}<ul class="mt-3 flex flex-wrap gap-2">{#each savedViews as view (view.id)}<li class="flex flex-wrap items-center gap-1 rounded-lg border border-wg-border px-2 py-1"><span class="px-1 text-sm">{view.name}</span><Button class="min-h-9" type="button" variant="quiet" onclick={() => applyView(view)}>{text("Apply")}</Button><Button class="min-h-9" type="button" variant="quiet" onclick={() => deleteView(view)} aria-label={`${text("Delete")} ${view.name}`}>{text("Delete")}</Button></li>{/each}</ul>{/if}
        </fieldset>
        <Card.Root variant="inset" class="rounded-lg p-3">
            <Collapsible.Root class="group" bind:open={advancedFiltersOpen}>
                <Collapsible.Trigger aria-expanded={advancedFiltersOpen} class="flex min-h-11 w-full cursor-pointer items-center justify-between gap-3 rounded-md px-2 text-left text-sm font-semibold hover:bg-wg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>Advanced filters</span><ChevronDownIcon class="size-4 shrink-0 transition-transform group-data-[state=open]:rotate-180" aria-hidden="true" /></Collapsible.Trigger>
                <Collapsible.Content>
                    <div class="mt-3 grid gap-4">
                        <fieldset><legend class="text-sm font-medium">Monitoring type</legend><div class="mt-2 flex flex-wrap gap-2" role="group" aria-label="Monitoring type filters">{#each monitoringTypes as [type, label]}<Button class={`min-h-10 rounded-lg px-3 py-2 text-sm normal-case ${selectedTypes.includes(type) ? "" : "border-transparent bg-wg-surface-muted text-wg-text hover:bg-wg-surface"}`} variant={selectedTypes.includes(type) ? "primary" : "quiet"} aria-pressed={selectedTypes.includes(type)} type="button" onclick={() => toggleType(type)}>{label}</Button>{/each}</div></fieldset>
                        <div class="grid gap-3 sm:grid-cols-2 lg:flex lg:flex-wrap">
                            <form method="GET"><input name="search" type="hidden" value={data.filters.search} /><input name="tag" type="hidden" value={data.filters.tag} /><input name="quick_view" type="hidden" value={quickView} />{#each selectedTypes as type}<input name="types[]" type="hidden" value={type} />{/each}<input name="group" type="hidden" value={selectedGroup} /><input name="sort" type="hidden" value={sortOrder} /><FormField class="gap-1"><FieldLabel for="monitoring-filter-lifecycle" class="text-xs font-semibold text-wg-text-muted">Lifecycle</FieldLabel><Select id="monitoring-filter-lifecycle" name="lifecycle_status" value={data.filters.lifecycleStatus} onchange={(event) => event.currentTarget.form?.requestSubmit()}><option value="">All monitorings</option><option value="active">Active</option><option value="paused">Paused</option></Select></FormField></form>
                            <FormField class="gap-1"><FieldLabel for="monitoring-filter-group" class="text-xs font-semibold text-wg-text-muted">Group</FieldLabel><Select id="monitoring-filter-group" value={selectedGroup} onchange={(event) => setGroup(event.currentTarget.value)}><option value="">All groups</option>{#each groupOptions as group}<option value={group.id}>{group.name}</option>{/each}</Select></FormField>
                            <FormField class="gap-1"><FieldLabel for="monitoring-filter-sort" class="text-xs font-semibold text-wg-text-muted">Sort</FieldLabel><Select id="monitoring-filter-sort" value={sortOrder} onchange={(event) => setSort(event.currentTarget.value as SortOrder)}><option value="name_asc">Name (A–Z)</option><option value="name_desc">Name (Z–A)</option><option value="status">Status (needs attention first)</option></Select></FormField>
                        </div>
                    </div>
                </Collapsible.Content>
            </Collapsible.Root>
        </Card.Root>
        </div>
    </Card.Root>

    {#if monitorings.data.length === 0}
        {#if dashboard?.capabilities.can_create_monitoring}
            <EmptyState title="No monitorings found" description="Adjust your filters or create a monitoring to start collecting availability data.">
                {#snippet action()}<Button type="button" loading={createLoading} onclick={openCreateModal}>Create monitoring</Button>{/snippet}
            </EmptyState>
        {:else}
            <EmptyState title="No monitorings found" description="Adjust your filters or create a monitoring to start collecting availability data." />
        {/if}
    {:else}
        <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_18rem] xl:items-start">
                <Card.Root as="section" class={`order-2 min-w-0 xl:order-1 ${selectedIds.length ? "pb-32 sm:pb-20" : ""}`} aria-labelledby="active-monitorings-heading">
                <Card.Header class="gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5"><div><Card.Title id="active-monitorings-heading" class="text-xl">Monitorings</Card.Title><Card.Description class="mt-1">Status, recent availability, response time, and last check.</Card.Description></div><p class="text-sm font-medium tabular-nums text-wg-text-muted" aria-live="polite">{text("Showing :shown of :total monitorings").replace(":shown", formatNumber(visibleMonitorings.length)).replace(":total", formatNumber(monitorings.meta.total))}</p></Card.Header>
                {#if visibleMonitorings.length === 0}
                    <Empty.Root class="items-start gap-0 rounded-none border-0 p-6 text-left text-sm text-wg-text-muted md:p-6">No monitorings match the selected quick view and filters.</Empty.Root>
                {:else}
                    {#if selectedIds.length}
                        <section class={`fixed bottom-3 z-40 flex w-[calc(100vw-1.5rem)] flex-wrap items-center gap-1.5 rounded-xl border border-wg-control-border bg-wg-surface p-2 shadow-lg sm:bottom-4 sm:w-max sm:flex-nowrap sm:max-w-[calc(100vw-2rem)] sm:gap-2 sm:p-2.5 ${bulkBarCenter === "expanded" ? "left-[calc(50%+7.5rem)]" : bulkBarCenter === "collapsed" ? "left-[calc(50%+2.75rem)]" : "left-1/2"} max-[54rem]:left-1/2 -translate-x-1/2`} aria-label={text("Bulk actions")}>
                            <span aria-live="polite" class="flex-1 px-1 text-sm font-semibold whitespace-nowrap tabular-nums">{selectedIds.length} {text("selected")}</span>
                            <div class="order-last flex w-full gap-1.5 overflow-x-auto p-0.5 sm:order-none sm:w-auto sm:gap-2 sm:overflow-visible">
                            <Button variant="secondary" class="h-9 min-h-9 shrink-0 px-2.5 whitespace-nowrap" type="button" disabled={bulkAction !== ""} onclick={() => runBulk("pause")}>{text("Pause")}</Button>
                            <Button variant="secondary" class="h-9 min-h-9 shrink-0 px-2.5 whitespace-nowrap" type="button" disabled={bulkAction !== ""} onclick={() => runBulk("resume")}>{text("Resume")}</Button>
                            <Popover.Root bind:open={tagsPopoverOpen} onOpenChange={(value) => { tagsPopoverOpen = value; if (!value) tagsQuery = ""; }}>
                                <Popover.Trigger variant="control" class="wg-control h-9 min-h-9 shrink-0 rounded-control border border-wg-control-border px-2.5 text-sm whitespace-nowrap font-medium hover:bg-wg-surface-muted disabled:pointer-events-none disabled:opacity-60" disabled={bulkAction !== ""}>{text("Tags")}</Popover.Trigger>
                                <Popover.Content variant="default" class="w-64 p-3" side="top" sideOffset={8} portalProps={{ to: "#localized-app" }}>
                                    <div class="grid gap-3"><p class="text-sm font-semibold">{text("Set tags")}</p>
                                        {#if tags.length > 8}<Input bind:value={tagsQuery} aria-label={text("Search tags")} placeholder={text("Search tags")} class="min-h-9" />{/if}
                                        {#if tags.length === 0}<p class="text-sm text-wg-text-muted">{text("No tags available.")}</p>
                                        {:else if tags.filter((tag) => tag.name.toLocaleLowerCase().includes(tagsQuery.trim().toLocaleLowerCase())).length === 0}<p class="text-sm text-wg-text-muted">{text("No matching tags found.")}</p>
                                        {:else}<div class="max-h-56 overflow-y-auto" role="group" aria-label={text("Tags")}>{#each tags.filter((tag) => tag.name.toLocaleLowerCase().includes(tagsQuery.trim().toLocaleLowerCase())) as tag (tag.id)}<button type="button" role="checkbox" aria-checked={bulkTagIds.includes(tag.id)} class="flex min-h-9 w-full items-center gap-2 rounded-md px-2 text-left text-sm hover:bg-wg-surface-muted focus-visible:outline-2 focus-visible:outline-wg-focus" onclick={() => { bulkTagIds = bulkTagIds.includes(tag.id) ? bulkTagIds.filter((id) => id !== tag.id) : [...bulkTagIds, tag.id]; }}><span class={`grid size-4 shrink-0 place-items-center rounded border ${bulkTagIds.includes(tag.id) ? "border-wg-accent bg-wg-accent text-wg-accent-contrast" : "border-wg-control-border"}`} aria-hidden="true">{#if bulkTagIds.includes(tag.id)}<CheckIcon class="size-3" />{/if}</span><span class="truncate">{tag.name}</span></button>{/each}</div>{/if}
                                        <Button variant="secondary" class="h-9 min-h-9 w-full" type="button" disabled={bulkAction !== ""} onclick={() => { tagsPopoverOpen = false; void runBulk("set_tags"); }}>{text("Apply tags")}</Button>
                                    </div>
                                </Popover.Content>
                            </Popover.Root>
                            <Popover.Root bind:open={groupPopoverOpen} onOpenChange={(value) => { groupPopoverOpen = value; if (!value) groupQuery = ""; }}>
                                <Popover.Trigger variant="control" class="wg-control h-9 min-h-9 shrink-0 rounded-control border border-wg-control-border px-2.5 text-sm whitespace-nowrap font-medium hover:bg-wg-surface-muted disabled:pointer-events-none disabled:opacity-60" disabled={bulkAction !== ""}>{text("Move to group")}</Popover.Trigger>
                                <Popover.Content variant="default" class="w-64 p-3" side="top" sideOffset={8} portalProps={{ to: "#localized-app" }}>
                                    <div class="grid gap-3"><p class="text-sm font-semibold">{text("Move to group")}</p>
                                        {#if groupOptions.length > 8}<Input bind:value={groupQuery} aria-label={text("Search groups")} placeholder={text("Search groups")} class="min-h-9" />{/if}
                                        {#if groupOptions.length === 0}<p class="text-sm text-wg-text-muted">{text("No groups available.")}</p>
                                        {:else if groupOptions.filter((group) => group.name.toLocaleLowerCase().includes(groupQuery.trim().toLocaleLowerCase())).length === 0}<p class="text-sm text-wg-text-muted">{text("No matching groups found.")}</p>
                                        {:else}<div class="max-h-56 overflow-y-auto" role="radiogroup" aria-label={text("Groups")}>{#each groupOptions.filter((group) => group.name.toLocaleLowerCase().includes(groupQuery.trim().toLocaleLowerCase())) as group (group.id)}<button type="button" role="radio" aria-checked={bulkGroupId === group.id} class="flex min-h-9 w-full items-center gap-2 rounded-md px-2 text-left text-sm hover:bg-wg-surface-muted focus-visible:outline-2 focus-visible:outline-wg-focus" onclick={() => (bulkGroupId = group.id)}><span class={`grid size-4 shrink-0 place-items-center rounded-full border ${bulkGroupId === group.id ? "border-wg-accent bg-wg-accent text-wg-accent-contrast" : "border-wg-control-border"}`} aria-hidden="true">{#if bulkGroupId === group.id}<span class="size-1.5 rounded-full bg-current"></span>{/if}</span><span class="truncate">{group.name}</span></button>{/each}</div>{/if}
                                        <Button variant="secondary" class="h-9 min-h-9 w-full" type="button" disabled={bulkAction !== "" || !bulkGroupId} onclick={() => { groupPopoverOpen = false; void runBulk("move_to_group"); }}>{text("Move")}</Button>
                                    </div>
                                </Popover.Content>
                            </Popover.Root>
                            <Button variant="secondary" class="h-9 min-h-9 shrink-0 px-2.5 whitespace-nowrap text-wg-status-down-solid" type="button" disabled={bulkAction !== ""} onclick={() => void confirmBulkDelete()}>{text("Delete")}</Button>
                            </div>
                            <Button variant="quiet" class="grid size-9 min-h-9 shrink-0 place-items-center border-0 p-0" type="button" aria-label={text("Clear selection")} title={text("Clear selection")} onclick={() => (selectedIds = [])}><XIcon class="size-4" /></Button>
                        </section>
                    {/if}
                    {#if bulkError}<Alert variant="destructive" role="alert">{bulkError}</Alert>{/if}
                    {#if bulkResults.length}<ul class="mb-3 text-sm" aria-live="polite">{#each bulkResults as result (result.id)}<li class={result.success ? "text-wg-text" : "text-wg-status-down-foreground"}>{monitorings.data.find((item) => item.id === result.id)?.name ?? result.id}: {result.success ? text("Succeeded") : result.message ?? text("Failed")}</li>{/each}</ul>{/if}
                    <DataTable caption="Monitorings">
                        <Table.Header><Table.Row><Table.Head scope="col"><Checkbox aria-label={text("Select all monitorings on this page")} checked={visibleMonitorings.length > 0 && visibleMonitorings.every((item) => selectedIds.includes(item.id))} indeterminate={visibleMonitorings.some((item) => selectedIds.includes(item.id)) && !visibleMonitorings.every((item) => selectedIds.includes(item.id))} onchange={(event) => selectVisible(event.currentTarget.checked)} /></Table.Head><Table.Head scope="col">Name</Table.Head><Table.Head scope="col">Target and last check</Table.Head><Table.Head scope="col">24-hour uptime</Table.Head><Table.Head scope="col">Response time</Table.Head><Table.Head scope="col">Status</Table.Head></Table.Row></Table.Header>
                        <Table.Body>{#each visibleMonitorings as monitoring (monitoring.id)}<Table.Row class={`${selectedIds.includes(monitoring.id) ? "bg-wg-surface-selected hover:bg-wg-surface-selected" : "hover:bg-wg-surface-muted/50"} transition-colors`}>
                            <Table.Cell><Checkbox aria-label={`${text("Select")} ${monitoring.name}`} checked={selectedIds.includes(monitoring.id)} onchange={() => toggleSelected(monitoring.id)} /></Table.Cell><Table.Cell class="!p-0"><a class={`block h-full px-4 ${density === "compact" ? "py-2" : "py-3.5"} text-wg-text no-underline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-wg-focus`} href={`/monitorings/${monitoring.id}`}><div class="flex min-w-40 items-center gap-2"><Badge variant="dot" class={`size-2.5 ${statusTone(monitoring) === "healthy" ? "bg-wg-status-up-solid" : statusTone(monitoring) === "danger" ? "bg-wg-status-down-solid" : statusTone(monitoring) === "degraded" ? "bg-wg-status-degraded-solid" : "bg-wg-text-muted"}`} aria-hidden="true" /><span class="truncate font-bold transition-colors hover:text-wg-text">{monitoring.name}</span></div><div class="mt-2 flex flex-wrap items-center gap-2"><Badge variant="neutral" class="px-2 py-0.5">{monitoring.type ?? "Monitoring"}</Badge>{#each monitoring.tags ?? [] as tag}<Badge variant="neutral" class="px-2 py-0.5">{tag.name}</Badge>{/each}{#if monitoring.groups.length > 0}<span class="max-w-36 truncate text-xs text-wg-text-muted" title={monitoring.groups.map((group) => group.name).join(", ")}>{monitoring.groups.map((group) => group.name).join(", ")}</span>{/if}</div></a></Table.Cell>
                            <Table.Cell class="!p-0"><a class={`block h-full px-4 ${density === "compact" ? "py-2" : "py-3.5"} text-wg-text no-underline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-wg-focus`} href={`/monitorings/${monitoring.id}`} tabindex="-1" aria-hidden="true"><span class="block max-w-52 truncate text-sm" title={monitoring.target}>{monitoring.target}</span><p class="mt-1 text-xs text-wg-text-muted">{checkedAt(monitoring)}</p></a></Table.Cell>
                            <Table.Cell class="!p-0"><a class={`block h-full px-4 ${density === "compact" ? "py-2" : "py-3.5"} text-wg-text no-underline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-wg-focus`} href={`/monitorings/${monitoring.id}`} tabindex="-1" aria-hidden="true"><span class="text-sm font-medium tabular-nums">{uptimePercentage(monitoring)}</span><AvailabilityRibbon class="mt-2 min-w-36" points={ribbonPoints(monitoring)} ariaLabel={`${text("Last 24 hours availability")}: ${monitoring.name}`} /></a></Table.Cell>
                            <Table.Cell class="!p-0"><a class={`block h-full px-4 ${density === "compact" ? "py-2" : "py-3.5"} text-wg-text no-underline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-wg-focus`} href={`/monitorings/${monitoring.id}`} tabindex="-1" aria-hidden="true"><span class="whitespace-nowrap text-sm tabular-nums">{monitoring.latest_check?.response_time_ms === null || monitoring.latest_check === null ? "—" : `${formatNumber(Math.round(monitoring.latest_check.response_time_ms))} ms`}</span></a></Table.Cell>
                            <Table.Cell class="!p-0"><a class={`block h-full px-4 ${density === "compact" ? "py-2" : "py-3.5"} text-wg-text no-underline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-wg-focus`} href={`/monitorings/${monitoring.id}`} tabindex="-1" aria-hidden="true"><div class="flex flex-wrap gap-1"><StatusBadge tone={statusTone(monitoring)} label={statusLabel(monitoring)} />{#if monitoring.open_incident}<StatusBadge tone="danger" label="Incident" />{/if}{#if monitoring.maintenance.has_recurring_window}<StatusBadge tone="neutral" label="Maintenance" />{/if}</div></a></Table.Cell>
                        </Table.Row>{/each}</Table.Body>
                    </DataTable>
                {/if}
                <Separator class="bg-wg-border" /><div class="px-5 py-4 sm:px-6"><Pagination page={monitorings.meta.current_page} pages={monitorings.meta.last_page} href={paginationHref} /></div>
            </Card.Root>
            {#if dashboard}
            <aside class="order-1 grid gap-4 xl:order-2" aria-label="Operational summary">
                <Card.Root as="section" class="p-5"><p class="text-sm font-medium text-wg-text-muted">All systems</p><h2 class="mt-3 text-lg font-semibold">{allSystemsOperational ? "All systems operational" : "Service attention required"}</h2><dl class="mt-5 grid grid-cols-2 gap-3 border-t border-wg-border pt-4"><div><dt class="text-2xl font-semibold tabular-nums text-wg-status-up-foreground">{formatNumber(dashboard.summary.healthy)}</dt><dd class="mt-1 text-xs text-wg-text-muted">Healthy</dd></div><div><dt class="text-2xl font-semibold tabular-nums text-wg-status-down-foreground">{formatNumber(dashboard.summary.down + dashboard.summary.unknown)}</dt><dd class="mt-1 text-xs text-wg-text-muted">Needs attention</dd></div></dl></Card.Root>
                <Card.Root as="section" class="p-5"><div class="flex items-start justify-between gap-3"><h2 class="text-base font-bold">Open incidents</h2><Badge variant="danger" class="rounded-full bg-wg-status-down px-2 py-1 font-bold text-wg-status-down-foreground bg-wg-status-down">{formatNumber(openIncidents.length)}</Badge></div><p class="mt-3 text-sm leading-5 text-wg-text-muted">Review current service disruptions and recent incident activity.</p><a class="mt-4 inline-flex text-sm font-bold text-wg-text no-underline hover:text-wg-text" href={appRoutes.incidents}>Open incidents →</a></Card.Root>
                <Card.Root as="section" class="p-5"><h2 class="text-base font-bold">Status pages</h2><p class="mt-3 text-sm leading-5 text-wg-text-muted">Publish service availability for your customers and teams.</p><a class="mt-4 inline-flex text-sm font-bold text-wg-text no-underline hover:text-wg-text" href={appRoutes.statusPages}>Manage →</a></Card.Root>
            </aside>
            {:else}
            <Card.Root role="complementary" class="order-1 p-5 text-sm text-wg-text-muted xl:order-2" aria-label="Operational summary" aria-live="polite" aria-busy={!dashboardLoadFailed}>
                {dashboardLoadFailed ? "Operational summary could not be loaded." : "Loading operational summary…"}
            </Card.Root>
            {/if}
        </div>
    {/if}
    {/if}
</PageContainer>

<Dialog bind:open={createOpen} title="Create monitoring" description="Configure a monitoring and start collecting results." size="wide">{#if createForm}<label class="mb-4 block text-sm font-medium">{text("Start from a template")}<Select class="mt-1" bind:value={selectedTemplate}><option value="">{text("Blank monitoring")}</option><option value="website">{text("Website HTTP and SSL")}</option><option value="heartbeat">{text("Heartbeat cron job")}</option><option value="api-keyword">{text("API health with keyword")}</option></Select></label>{#key selectedTemplate}<MonitoringForm options={createForm} template={selectedTemplate} action="/api/monitorings" method="POST" presentation="guided-create" onSuccess={handleCreateSuccess} onCancel={() => (createOpen = false)} />{/key}{/if}</Dialog>
<Dialog bind:open={importOpen} title="Import monitorings" description="Review imported checks before applying them." size="wide"><MonitoringImportWizard /></Dialog>
