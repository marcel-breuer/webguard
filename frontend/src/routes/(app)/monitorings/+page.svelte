<script lang="ts">
    import CheckIcon from "@lucide/svelte/icons/check";
    import XIcon from "@lucide/svelte/icons/x";
    import SearchIcon from "@lucide/svelte/icons/search";
    import SlidersHorizontalIcon from "@lucide/svelte/icons/sliders-horizontal";
    import MoreHorizontalIcon from "@lucide/svelte/icons/ellipsis";
    import CheckCircle2Icon from "@lucide/svelte/icons/circle-check";
    import CircleXIcon from "@lucide/svelte/icons/circle-x";
    import CircleHelpIcon from "@lucide/svelte/icons/circle-help";
    import TriangleAlertIcon from "@lucide/svelte/icons/triangle-alert";
    import CirclePauseIcon from "@lucide/svelte/icons/circle-pause";
    import WrenchIcon from "@lucide/svelte/icons/wrench";
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";
    import { Separator } from "#lib/components/ui/separator/index.ts";
    import * as Card from "#lib/components/ui/card/index.ts";
    import * as Empty from "#lib/components/ui/empty/index.ts";
    import DataTable from "#lib/components/DataTable.svelte";
    import { availabilityState, type AvailabilityState } from "#lib/availability.ts";
    import AvailabilityRibbon from "#lib/components/AvailabilityRibbon.svelte";
    import * as Table from "#lib/components/ui/table/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { Checkbox } from "#lib/components/ui/checkbox/index.ts";
    import * as Popover from "#lib/components/ui/popover/index.ts";
    import * as DropdownMenu from "#lib/components/ui/dropdown-menu/index.ts";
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
    import { Button as LinkButton } from "#lib/components/ui/button/index.ts";
    import Pagination from "#lib/components/Pagination.svelte";
    import Select from "#lib/components/Select.svelte";
    import type { DashboardResponse, MonitoringCardsResponse, MonitoringFormOptions, MonitoringHeatmapPoint, MonitoringListResponse, MonitoringMutationResult, MonitoringSummary } from "#lib/api/monitoring.ts";
    import type { MonitoringTag } from "#lib/api/monitoring.ts";
    import { page } from "$app/state";
    import { goto } from "$app/navigation";
    import { localized, translate } from "#lib/i18n/localize.ts";
    import { monitoringTypeName } from "#lib/monitoring-type.ts";
    import { fleetHourMetrics } from "#lib/fleet-health.ts";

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
    let cards = $state<MonitoringCardsResponse["data"]>({});
    let quickView = $state<QuickView>("all");
    let selectedTypes = $state<string[]>([]);
    let selectedGroup = $state("");
    let sortOrder = $state<SortOrder>("name_asc");
    let searchText = $state("");
    let selectedTag = $state("");
    let lifecycleStatus = $state("");
    let groupingEnabled = $state(true);
    let filterOpen = $state(false);
    let viewOpen = $state(false);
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
    $effect(() => { density = localStorage.getItem("monitorings-density") === "compact" ? "compact" : "comfortable"; });
    function setDensity(value: "comfortable" | "compact"): void { density = value; localStorage.setItem("monitorings-density", value); }
    $effect(() => { groupingEnabled = localStorage.getItem("monitorings-grouping") !== "off"; });
    function setGrouping(value: boolean): void { groupingEnabled = value; localStorage.setItem("monitorings-grouping", value ? "on" : "off"); }
    const text = (value: string): string => translate(value, page.data.locale, page.data.messages);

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
    const allVisibleSelected = $derived(visibleMonitorings.length > 0 && visibleMonitorings.every((item) => selectedIds.includes(item.id)));
    const monitoringSections = $derived.by(() => {
        const attention = visibleMonitorings.filter((monitoring) => statusTone(monitoring) === "danger");
        const remaining = visibleMonitorings.filter((monitoring) => statusTone(monitoring) !== "danger");
        if (!groupingEnabled) return [{ id: "all", name: "", items: [...attention, ...remaining] }];
        const sections = attention.length ? [{ id: "attention", name: text("Needs attention"), items: attention }] : [];
        for (const group of groupOptions) {
            const items = remaining.filter((monitoring) => monitoring.groups[0]?.id === group.id);
            if (items.length) sections.push({ id: group.id, name: group.name, items });
        }
        const ungrouped = remaining.filter((monitoring) => monitoring.groups.length === 0);
        if (ungrouped.length) sections.push({ id: "ungrouped", name: text("Ungrouped"), items: ungrouped });
        return sections;
    });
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
                searchText = data.filters.search;
                selectedTag = data.filters.tag;
                lifecycleStatus = data.filters.lifecycleStatus;
            }
        });
        void data.streamed.dashboard.then((response) => {
            if (active) {
                dashboard = response?.data ?? null;
            }
        });
        void data.streamed.cards.then((response) => {
            if (active) cards = response.data;
        });

        return () => { active = false; };
    });

    function card(monitoring: MonitoringSummary) { return cards[monitoring.id]; }
    function monitoringStatus(monitoring: MonitoringSummary): "up" | "down" | "unknown" | null { return card(monitoring)?.status ?? monitoring.latest_check?.status ?? null; }
    function inMaintenance(monitoring: MonitoringSummary): boolean {
        const { starts_at: start, ends_at: end } = monitoring.maintenance;
        return start !== null && new Date(start).getTime() <= Date.now() && (end === null || new Date(end).getTime() >= Date.now());
    }
    function statusTone(monitoring: MonitoringSummary): "healthy" | "degraded" | "danger" | "neutral" | "paused" | "maintenance" {
        if (monitoring.lifecycle_status === "paused") return "paused";
        if (inMaintenance(monitoring)) return "maintenance";
        if (monitoringStatus(monitoring) === "up") return "healthy";
        if (monitoringStatus(monitoring) === "down") return "danger";
        if (monitoringStatus(monitoring) === "unknown") return "degraded";
        return "neutral";
    }
    function statusLabel(monitoring: MonitoringSummary): string {
        if (monitoring.lifecycle_status === "paused") return "Paused";
        if (inMaintenance(monitoring)) return "In maintenance";
        if (monitoring.latest_check === null) return "Waiting for results";
        return monitoringStatus(monitoring) === "up" ? "Operational" : monitoringStatus(monitoring) === "down" ? "Down" : "Unknown";
    }
    function heatmapPoints(monitoring: MonitoringSummary): Array<MonitoringHeatmapPoint | null> {
        const points = card(monitoring)?.heatmap ?? [];
        return [...points.slice(0, 24), ...Array<MonitoringHeatmapPoint | null>(Math.max(0, 24 - points.length)).fill(null)];
    }
    function uptimePercentage(monitoring: MonitoringSummary): string {
        const points = card(monitoring)?.heatmap ?? [];
        const uptime = points.reduce((total, point) => total + point.uptime, 0);
        const downtime = points.reduce((total, point) => total + point.downtime, 0);

        return uptime + downtime === 0 ? text("No data") : formatPercentage((uptime / (uptime + downtime)) * 100, 2);
    }
    function ribbonPoints(monitoring: MonitoringSummary): AvailabilityState[] {
        return heatmapPoints(monitoring).map((point) => point === null ? "no-data" : availabilityState(point));
    }
    function paginationHref(page: number): string {
        const params = new URLSearchParams();
        if (page > 1) params.set("page", String(page));
        addListFilters(params);
        return params.size === 0 ? appRoutes.monitorings : `${appRoutes.monitorings}?${params}`;
    }

    function addListFilters(params: URLSearchParams): void {
        if (searchText.trim() !== "") params.set("search", searchText.trim().slice(0, 120));
        if (lifecycleStatus !== "") params.set("lifecycle_status", lifecycleStatus);
        if (selectedTag !== "") params.set("tag", selectedTag);
        if (quickView !== "all") params.set("quick_view", quickView);
        for (const type of selectedTypes) params.append("types[]", type);
        if (selectedGroup !== "") params.set("group", selectedGroup);
        if (sortOrder !== "name_asc") params.set("sort", sortOrder);
    }

    function updateListUrl(): void {
        const params = new URLSearchParams();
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
    function clearFilters(): void {
        quickView = "all";
        selectedTypes = [];
        selectedGroup = "";
        selectedTag = "";
        lifecycleStatus = "";
        searchText = "";
        sortOrder = "name_asc";
        updateListUrl();
    }
    function typeLabel(type: string | null): string {
        return text(monitoringTypeName(type));
    }
    function relativeCheck(monitoring: MonitoringSummary): string {
        const checkedAtValue = monitoring.latest_check?.checked_at;
        if (!checkedAtValue) return text("No result yet");
        const seconds = Math.max(0, Math.floor((Date.now() - new Date(checkedAtValue).getTime()) / 1000));
        if (seconds < 60) return text(":count s ago").replace(":count", String(seconds));
        if (seconds < 3600) return text(":count min ago").replace(":count", String(Math.floor(seconds / 60)));
        return text(":count h ago").replace(":count", String(Math.floor(seconds / 3600)));
    }
    function rowStatusIcon(monitoring: MonitoringSummary) {
        if (statusTone(monitoring) === "paused") return CirclePauseIcon;
        if (statusTone(monitoring) === "maintenance") return WrenchIcon;
        if (statusTone(monitoring) === "danger") return CircleXIcon;
        if (statusTone(monitoring) === "degraded") return TriangleAlertIcon;
        if (statusTone(monitoring) === "neutral") return CircleHelpIcon;
        return CheckCircle2Icon;
    }
    function removeFilter(key: "quick_view" | "type" | "group" | "tag" | "lifecycle_status" | "search"): void {
        if (key === "quick_view") quickView = "all";
        if (key === "type") selectedTypes = [];
        if (key === "group") selectedGroup = "";
        if (key === "tag") selectedTag = "";
        if (key === "lifecycle_status") lifecycleStatus = "";
        if (key === "search") searchText = "";
        updateListUrl();
    }
    function applySearch(): void { updateListUrl(); }
    function quickViewKeydown(event: KeyboardEvent): void {
        if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;
        event.preventDefault();
        const views: QuickView[] = ["all", "attention", "paused", "maintenance"];
        const next = Math.max(0, Math.min(views.length - 1, views.indexOf(quickView) + (event.key === "ArrowRight" ? 1 : -1)));
        setQuickView(views[next]);
        document.querySelector<HTMLButtonElement>(`[data-quick-view="${views[next]}"]`)?.focus();
    }
    function fleetTimelineLabel(point: { date: string; uptime: number; downtime: number; unknown: number }): string {
        const metrics = fleetHourMetrics(point);
        const parts = [formatDateTime(point.date, "—")];

        if (metrics.state === "no-data") return `${parts[0]} · ${text("No data")}`;
        if (metrics.uptimePercent !== null) {
            parts.push(`${text("Uptime")}: ${formatPercentage(metrics.uptimePercent, 2)}`);
        }
        if (point.downtime > 0) {
            parts.push(`${text("Downtime")}: ${localized(":minutes min", { minutes: formatNumber(point.downtime) }, page.data.locale, page.data.messages)}`);
        }
        if (point.unknown > 0) {
            parts.push(`${text("Unknown")}: ${localized(":minutes min", { minutes: formatNumber(point.unknown) }, page.data.locale, page.data.messages)}`);
        }

        return parts.join(" · ");
    }
    function fleetUptime(points: Array<{ uptime: number; downtime: number }>): string {
        const total = points.reduce((sum, point) => sum + point.uptime + point.downtime, 0);
        if (total === 0) return text("No fleet availability data");
        const uptime = points.reduce((sum, point) => sum + point.uptime, 0);
        return formatPercentage((uptime / total) * 100, 2);
    }
    function fleetHeadline(counts: { attention: number }, points: Array<{ uptime: number; downtime: number }>): string {
        if (counts.attention === 1) return text("1 service needs attention");
        if (counts.attention > 1) return text(":count services need attention").replace(":count", formatNumber(counts.attention));
        if (points.every((point) => point.uptime + point.downtime === 0)) return text("No fleet availability data");
        return text("All systems operational");
    }

    async function saveView(): Promise<void> {
        const name = savedViewName.trim();
        if (!name) return;
        try {
            const response = await requestFirstPartyApi<SavedView>("/api/monitoring-saved-views", { method: "POST", body: JSON.stringify({ name, filters: { search: searchText, lifecycle_status: lifecycleStatus, tag: selectedTag, quick_view: quickView, types: selectedTypes.join(","), group: selectedGroup, sort: sortOrder } }) });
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
        searchText = filters.search || "";
        lifecycleStatus = filters.lifecycle_status || "";
        selectedTag = filters.tag || "";
        addListFilters(params);
        void goto(params.size === 0 ? appRoutes.monitorings : `${appRoutes.monitorings}?${params}`);
    }
    async function deleteView(view: SavedView): Promise<void> {
        try { await requestFirstPartyApi(`/api/monitoring-saved-views/${view.id}`, { method: "DELETE" }); savedViews = savedViews.filter((item) => item.id !== view.id); savedViewNotice = text("View deleted"); }
        catch { savedViewNotice = text("Could not delete view"); }
    }

    function toggleSelected(id: string): void { selectedIds = selectedIds.includes(id) ? selectedIds.filter((selected) => selected !== id) : [...selectedIds, id]; }
    function selectVisible(checked: boolean): void { selectedIds = checked ? [...new Set([...selectedIds, ...visibleMonitorings.map((item) => item.id)])] : selectedIds.filter((id) => !visibleMonitorings.some((item) => item.id === id)); }
    async function runBulk(action: string, ids: string[] = selectedIds): Promise<void> {
        if (!ids.length) return;
        bulkAction = action; bulkError = ""; bulkResults = [];
        try {
            const body: Record<string, unknown> = { monitoring_ids: ids, action };
            if (action === "set_tags") body.tag_ids = bulkTagIds;
            if (action === "move_to_group") body.group_id = bulkGroupId;
            const result = await requestFirstPartyApi<Array<{id:string;success:boolean;message?:string}>>("/api/monitorings/bulk", { method: "POST", body: JSON.stringify(body) });
            bulkResults = result.data;
            selectedIds = selectedIds.filter((id) => !result.data.find((item) => item.id === id)?.success);
            await invalidateAll();
        } catch (exception) { bulkError = exception instanceof FirstPartyApiError ? exception.message : text("Bulk action failed"); }
        finally { bulkAction = ""; }
    }

    async function runRowAction(monitoring: MonitoringSummary, action: "pause" | "resume" | "delete"): Promise<void> {
        if (action === "delete") {
            await confirmBulkDelete([monitoring.id]);
            return;
        }
        await runBulk(action, [monitoring.id]);
    }

    async function confirmBulkDelete(ids: string[] = selectedIds): Promise<boolean> {
        const names = visibleMonitorings.filter((monitoring) => ids.includes(monitoring.id)).map((monitoring) => monitoring.name);
        if (!ids.length) return false;
        const visibleNames = names.slice(0, 3).join(", ");
        // The selection can span pages, so count every selected monitoring and not only the visible ones.
        const unnamed = ids.length - Math.min(names.length, 3);
        const andMore = unnamed > 0 ? ` ${text("and :count more").replace(":count", String(unnamed))}` : "";
        const confirmed = await requestConfirmation({
            title: "Delete :count selected monitorings?",
            description: "Selected monitorings: :names:andMore. This action cannot be undone.",
            confirmLabel: "Delete",
            replacements: { count: String(ids.length), names: visibleNames, andMore },
        });
        if (!confirmed) return false;
        await runBulk("delete", ids);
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
    <PageHeader title="Monitorings" description="">
        {#snippet actions()}
            {#if dashboard?.capabilities.can_create_monitoring}
                <Button class="min-h-9 w-full sm:w-auto" variant="secondary" type="button" onclick={() => (importOpen = true)}>{text("Import")}</Button>
                <Button class="min-h-9 w-full sm:w-auto" type="button" loading={createLoading} onclick={openCreateModal}>{text("Create monitoring")}</Button>
            {/if}
        {/snippet}
    </PageHeader>

    {#if createError}<Alert variant="destructive" class="mb-5 text-sm font-bold">{createError}</Alert>{/if}

    {#if monitorings === null}
        <Card.Root class="p-6 text-sm text-wg-text-muted" role={monitoringsLoadFailed ? "alert" : "status"} aria-live="polite" aria-busy={!monitoringsLoadFailed}>
            {#if monitoringsLoadFailed}<p>{text("Monitorings could not be loaded.")}</p><Button class="mt-3" variant="secondary" type="button" onclick={() => invalidateAll()}>{text("Retry")}</Button>{:else}{text("Loading your monitorings…")}{/if}
        </Card.Root>
    {:else}
    {@const counts = monitorings.meta.counts ?? { all: monitorings.meta.total, attention: 0, paused: 0, maintenance: 0 }}
    {@const timeline = monitorings.meta.timeline ?? []}
    <section class="wg-panel mb-4 px-4 py-4 sm:px-5" aria-label={text("Fleet summary")}>
        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
            <div><h2 class="text-2xl font-semibold">{fleetHeadline(counts, timeline)}</h2><p class="mt-1 text-sm text-wg-text-muted">{text("Fleet status over the last 24 hours")}</p></div>
            <div class="sm:text-right"><p class="font-mono text-4xl font-semibold tabular-nums">{fleetUptime(timeline)}</p><p class="text-xs text-wg-text-muted">{text("Fleet uptime, last 24 hours")}</p></div>
        </div>
        <ol class="mt-4 grid h-14 grid-cols-[repeat(24,minmax(0,1fr))] gap-1 p-0" aria-label={text("Aggregated fleet availability for the last 24 hours")}>
            {#each timeline as point (point.date)}
                <li class="relative min-w-0 overflow-hidden rounded-[4px]" aria-label={fleetTimelineLabel(point)} title={fleetTimelineLabel(point)}>
                    {#if fleetHourMetrics(point).state === "no-data"}
                        <svg class="absolute inset-0 h-full w-full" viewBox="0 0 100 56" preserveAspectRatio="none" aria-hidden="true">
                            <rect class="fill-wg-surface-muted stroke-wg-border" x="0.5" y="0.5" width="99" height="55" rx="4" stroke-dasharray="3 2" />
                        </svg>
                    {:else}
                        <svg class="absolute inset-0 h-full w-full" viewBox="0 0 100 56" preserveAspectRatio="none" aria-hidden="true">
                            <rect class="fill-wg-status-up-solid" x="0" y="0" width="100" height="56" rx="4" />
                            {#if fleetHourMetrics(point).unknownHeight > 0}<rect class="fill-wg-status-no-data-solid" x="0" y="0" width="100" height={fleetHourMetrics(point).unknownHeight} />{/if}
                            {#if fleetHourMetrics(point).downtimeHeight > 0}<rect class={fleetHourMetrics(point).state === "down" ? "fill-wg-status-down-solid" : "fill-wg-status-degraded-solid"} x="0" y={56 - fleetHourMetrics(point).downtimeHeight} width="100" height={fleetHourMetrics(point).downtimeHeight} />{/if}
                        </svg>
                    {/if}
                </li>
            {/each}
        </ol>
        <div class="mt-2 flex items-center justify-between font-mono text-[11px] tabular-nums text-wg-text-muted"><span>{timeline[0] ? formatDateTime(timeline[0].date, "—") : "—"}</span><span>{timeline.at(-1) ? formatDateTime(timeline.at(-1)!.date, "—") : "—"}</span></div>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-wg-text-muted">{#if timeline.some((point) => point.uptime + point.downtime + point.unknown === 0)}{text("No data means no recorded checks for that hour.")}{/if}</p>
            <nav class="flex flex-wrap items-center gap-2">
                <LinkButton variant="outline" href={appRoutes.incidents} class="min-h-11">{text("Incidents")}<span class="font-mono tabular-nums">{dashboard?.recent_incidents.filter((incident) => !incident.resolved).length ?? 0}</span></LinkButton>
                <LinkButton variant="outline" href={appRoutes.statusPages} class="min-h-11">{text("Status pages")}</LinkButton>
            </nav>
        </div>
    </section>

    <section class="mb-3 grid min-w-0 grid-cols-2 gap-2 lg:grid-cols-[auto_minmax(10rem,1fr)_auto_auto] lg:items-center" aria-label={text("Monitoring filters")}>
        <div class="wg-inset col-span-2 flex max-w-full gap-0.5 overflow-x-auto p-1 lg:col-span-1" role="group" aria-label={text("Quick views")}>
            {#each [["all", "All", counts.all], ["attention", "Needs attention", counts.attention], ["paused", "Paused", counts.paused], ["maintenance", "Maintenance", counts.maintenance]] as [view, label, count]}
                <button data-quick-view={view} type="button" aria-pressed={quickView === view} class={`flex min-h-8 shrink-0 items-center gap-1.5 rounded-control px-2 text-[11px] font-medium focus-visible:outline-2 focus-visible:outline-wg-focus sm:text-xs lg:px-2.5 ${quickView === view ? "bg-wg-surface text-wg-text shadow-sm dark:bg-wg-surface-selected" : "text-wg-text-muted hover:bg-wg-surface-muted"}`} onkeydown={quickViewKeydown} onclick={() => setQuickView(view as QuickView)}>{text(String(label))}<span class="font-mono text-[11px] tabular-nums">{formatNumber(Number(count))}</span></button>
            {/each}
        </div>
        <form class="relative col-span-2 min-w-0 lg:col-span-1" onsubmit={(event) => { event.preventDefault(); applySearch(); }}>
            <SearchIcon class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-wg-text-muted" aria-hidden="true" />
            <Input aria-label={text("Search by name, target or port")} bind:value={searchText} placeholder={text("Name, target or port")} class="min-h-9 pl-9" />
        </form>
        <Popover.Root bind:open={filterOpen}>
            <Popover.Trigger variant="control" class="wg-control wg-button-secondary flex min-h-9 items-center justify-center gap-2 rounded-control border border-wg-border px-3 text-sm font-medium hover:bg-wg-surface-muted"><SlidersHorizontalIcon class="size-4" />{text("Filter")}</Popover.Trigger>
            <Popover.Content variant="default" class="w-[min(22rem,calc(100vw-2rem))] p-4" align="end" portalProps={{ to: "#localized-app" }}>
                <div class="grid gap-3"><h2 class="text-sm font-semibold">{text("Filters")}</h2>
                    <fieldset><legend class="mb-1 text-xs font-medium text-wg-text-muted">{text("Type")}</legend><div class="flex flex-wrap gap-1">{#each monitoringTypes as [type, label]}<button type="button" aria-pressed={selectedTypes.includes(type)} class={`min-h-8 rounded-control border px-2 text-xs ${selectedTypes.includes(type) ? "border-wg-accent bg-wg-surface-selected text-wg-text" : "border-wg-control-border text-wg-text-muted"}`} onclick={() => toggleType(type)}>{text(label)}</button>{/each}</div></fieldset>
                    <label class="grid gap-1 text-xs text-wg-text-muted">{text("Group")}<Select value={selectedGroup} onchange={(event) => setGroup(event.currentTarget.value)}><option value="">{text("All groups")}</option>{#each groupOptions as group}<option value={group.id}>{group.name}</option>{/each}</Select></label>
                    <label class="grid gap-1 text-xs text-wg-text-muted">{text("Tag")}<Select value={selectedTag} onchange={(event) => { selectedTag = event.currentTarget.value; updateListUrl(); }}><option value="">{text("All tags")}</option>{#each tags as tag}<option value={tag.id}>{tag.name}</option>{/each}</Select></label>
                    <label class="grid gap-1 text-xs text-wg-text-muted">{text("Lifecycle")}<Select value={lifecycleStatus} onchange={(event) => { lifecycleStatus = event.currentTarget.value; updateListUrl(); }}><option value="">{text("All monitorings")}</option><option value="active">{text("Active")}</option><option value="paused">{text("Paused")}</option></Select></label>
                </div>
            </Popover.Content>
        </Popover.Root>
        <Popover.Root bind:open={viewOpen}>
            <Popover.Trigger variant="control" class="wg-control wg-button-secondary flex min-h-9 items-center justify-center gap-2 rounded-control border border-wg-border px-3 text-sm font-medium hover:bg-wg-surface-muted">{text("View")}<ChevronDownIcon class="size-4" /></Popover.Trigger>
            <Popover.Content variant="default" class="w-72 p-3" align="end" portalProps={{ to: "#localized-app" }}>
                <div class="grid gap-3"><label class="grid gap-1 text-xs text-wg-text-muted">{text("Sort")}<Select value={sortOrder} onchange={(event) => setSort(event.currentTarget.value as SortOrder)}><option value="name_asc">{text("Name (A–Z)")}</option><option value="name_desc">{text("Name (Z–A)")}</option><option value="status">{text("Status")}</option></Select></label>
                    <div class="flex items-center justify-between gap-3"><span class="text-sm">{text("Density")}</span><div class="flex gap-1">{#each ["comfortable", "compact"] as option}<button type="button" aria-pressed={density === option} class={`rounded-md px-2 py-1 text-xs ${density === option ? "bg-wg-surface-selected text-wg-text" : "text-wg-text-muted"}`} onclick={() => setDensity(option as "comfortable" | "compact")}>{text(option === "compact" ? "Compact" : "Comfortable")}</button>{/each}</div></div>
                    <label class="flex items-center gap-2 text-sm"><Checkbox checked={groupingEnabled} onchange={(event) => setGrouping(event.currentTarget.checked)} />{text("Group by monitoring group")}</label>
                    <div class="border-t border-wg-border pt-3"><p class="mb-2 text-xs font-medium text-wg-text-muted">{text("Saved views")}</p><div class="flex gap-2"><Input aria-label={text("View name")} bind:value={savedViewName} maxlength={64} placeholder={text("View name")} class="min-h-8" /><Button class="min-h-8 px-2" type="button" disabled={!savedViewName.trim()} onclick={saveView}>{text("Save")}</Button></div>
                        {#if savedViews.length}<ul class="mt-2 grid gap-1">{#each savedViews as view (view.id)}<li class="flex items-center gap-1"><button type="button" class="min-h-8 min-w-0 flex-1 truncate rounded px-2 text-left text-sm hover:bg-wg-surface-muted" onclick={() => { applyView(view); viewOpen = false; }}>{view.name}</button><button type="button" class="min-h-8 rounded px-2 text-xs text-wg-text-muted hover:bg-wg-surface-muted" aria-label={`${text("Delete")} ${view.name}`} onclick={() => deleteView(view)}>{text("Delete")}</button></li>{/each}</ul>{/if}
                        {#if savedViewNotice}<p class="mt-2 text-xs" role="status">{savedViewNotice}</p>{/if}
                    </div>
                </div>
            </Popover.Content>
        </Popover.Root>
    </section>

    {#if data.filters.search || selectedTypes.length || selectedGroup || selectedTag || lifecycleStatus || quickView !== "all"}
        <div class="mb-3 flex flex-wrap items-center gap-1.5" aria-label={text("Active filters")}>
            {#if data.filters.search}<button type="button" class="rounded-md border border-wg-border bg-wg-surface-muted px-2 py-1 text-xs" onclick={() => removeFilter("search")}>{text("Search")}: {data.filters.search} <span aria-hidden="true">×</span></button>{/if}
            {#if quickView !== "all"}<button type="button" class="rounded-md border border-wg-border bg-wg-surface-muted px-2 py-1 text-xs" onclick={() => removeFilter("quick_view")}>{text(quickView === "attention" ? "Needs attention" : quickView === "paused" ? "Paused" : "Maintenance")} ×</button>{/if}
            {#if selectedTypes.length}<button type="button" class="rounded-md border border-wg-border bg-wg-surface-muted px-2 py-1 text-xs" onclick={() => removeFilter("type")}>{selectedTypes.map(typeLabel).join(", ")} ×</button>{/if}
            {#if selectedGroup}<button type="button" class="rounded-md border border-wg-border bg-wg-surface-muted px-2 py-1 text-xs" onclick={() => removeFilter("group")}>{groupOptions.find((group) => group.id === selectedGroup)?.name ?? text("Group")} ×</button>{/if}
            {#if selectedTag}<button type="button" class="rounded-md border border-wg-border bg-wg-surface-muted px-2 py-1 text-xs" onclick={() => removeFilter("tag")}>{tags.find((tag) => tag.id === selectedTag)?.name ?? text("Tag")} ×</button>{/if}
            {#if lifecycleStatus}<button type="button" class="rounded-md border border-wg-border bg-wg-surface-muted px-2 py-1 text-xs" onclick={() => removeFilter("lifecycle_status")}>{text(lifecycleStatus === "active" ? "Active" : "Paused")} ×</button>{/if}
            <button type="button" class="min-h-7 px-2 text-xs text-wg-text-muted underline underline-offset-2" onclick={clearFilters}>{text("Clear all")}</button>
        </div>
    {/if}

    {#if monitorings.data.length === 0 && (monitorings.meta.counts?.all ?? monitorings.meta.total) === 0}
        {#if dashboard?.capabilities.can_create_monitoring}
            <EmptyState title="No monitorings found" description="Adjust your filters or create a monitoring to start collecting availability data.">
                {#snippet action()}<Button type="button" loading={createLoading} onclick={openCreateModal}>Create monitoring</Button>{/snippet}
            </EmptyState>
        {:else}
            <EmptyState title="No monitorings found" description="Adjust your filters or create a monitoring to start collecting availability data." />
        {/if}
    {:else}
        <Card.Root as="section" class={`min-w-0 overflow-hidden ${selectedIds.length ? "pb-32 sm:pb-20" : ""}`} aria-labelledby="active-monitorings-heading">
                <Card.Header class="gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5"><Card.Title id="active-monitorings-heading" class="text-base">{text("Monitorings")}</Card.Title><p class="text-xs font-medium tabular-nums text-wg-text-muted" aria-live="polite">{localized("Showing :shown of :total monitorings", { shown: formatNumber(visibleMonitorings.length), total: formatNumber(monitorings.meta.total) }, page.data.locale, page.data.messages)}</p></Card.Header>
                {#if visibleMonitorings.length === 0}
                    <Empty.Root class="items-start gap-0 rounded-none border-0 p-6 text-left text-sm text-wg-text-muted md:p-6">{text("No monitorings match the selected filters.")}</Empty.Root>
                {:else}
                    {#if selectedIds.length}
                        <section class={`fixed bottom-3 z-40 flex w-[calc(100vw-1.5rem)] flex-wrap items-center gap-1.5 rounded-xl border border-wg-border bg-wg-surface p-2 shadow-lg sm:bottom-4 sm:w-max sm:flex-nowrap sm:max-w-[calc(100vw-2rem)] sm:gap-2 sm:p-2.5 ${bulkBarCenter === "expanded" ? "left-[calc(50%+7.5rem)]" : bulkBarCenter === "collapsed" ? "left-[calc(50%+2.75rem)]" : "left-1/2"} max-[54rem]:left-1/2 -translate-x-1/2`} aria-label={text("Bulk actions")}>
                            <span aria-live="polite" class="flex-1 px-1 text-sm font-semibold whitespace-nowrap tabular-nums">{selectedIds.length} {text("selected")}</span>
                            <div class="order-last flex w-full gap-1.5 overflow-x-auto p-0.5 sm:order-none sm:w-auto sm:gap-2 sm:overflow-visible">
                            <Button variant="secondary" class="h-9 min-h-9 shrink-0 px-2.5 whitespace-nowrap" type="button" disabled={bulkAction !== ""} onclick={() => runBulk("pause")}>{text("Pause")}</Button>
                            <Button variant="secondary" class="h-9 min-h-9 shrink-0 px-2.5 whitespace-nowrap" type="button" disabled={bulkAction !== ""} onclick={() => runBulk("resume")}>{text("Resume")}</Button>
                            <Popover.Root bind:open={tagsPopoverOpen} onOpenChange={(value) => { tagsPopoverOpen = value; if (!value) tagsQuery = ""; }}>
                                <Popover.Trigger variant="control" class="wg-control h-9 min-h-9 shrink-0 rounded-control border border-wg-border px-2.5 text-sm whitespace-nowrap font-medium hover:bg-wg-surface-muted disabled:pointer-events-none disabled:opacity-60" disabled={bulkAction !== ""}>{text("Tags")}</Popover.Trigger>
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
                                <Popover.Trigger variant="control" class="wg-control h-9 min-h-9 shrink-0 rounded-control border border-wg-border px-2.5 text-sm whitespace-nowrap font-medium hover:bg-wg-surface-muted disabled:pointer-events-none disabled:opacity-60" disabled={bulkAction !== ""}>{text("Move to group")}</Popover.Trigger>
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
                    <div class="divide-y divide-wg-border border-t border-wg-border min-[80rem]:hidden">
                        <label class="flex items-center gap-2 px-3 py-2 text-xs text-wg-text-muted"><Checkbox checked={allVisibleSelected} indeterminate={!allVisibleSelected && visibleMonitorings.some((item) => selectedIds.includes(item.id))} onchange={(event) => selectVisible(event.currentTarget.checked)} />{text("Select all monitorings on this page")}</label>
                        {#each monitoringSections as section (section.id)}
                            {#if section.name}<div class="bg-wg-surface-muted px-3 py-1.5 text-xs font-medium text-wg-text-muted">{section.name}<span class="ml-2 font-mono tabular-nums">{section.items.length}</span></div>{/if}
                            {#each section.items as monitoring (monitoring.id)}
                                {@const RowIcon = rowStatusIcon(monitoring)}
                                <article class={`grid grid-cols-[auto_auto_minmax(0,1fr)_auto] items-center gap-x-2 gap-y-1 px-3 ${density === "compact" ? "py-2" : "py-3"} ${selectedIds.includes(monitoring.id) ? "bg-wg-surface-selected" : statusTone(monitoring) === "danger" ? "bg-wg-status-down/5" : "hover:bg-wg-surface-muted/50"}`}>
                                    <Checkbox aria-label={`${text("Select")} ${monitoring.name}`} checked={selectedIds.includes(monitoring.id)} onchange={() => toggleSelected(monitoring.id)} />
                                    <RowIcon class={`size-4 ${statusTone(monitoring) === "healthy" ? "text-wg-status-up-solid" : statusTone(monitoring) === "danger" ? "text-wg-status-down-solid" : statusTone(monitoring) === "degraded" ? "text-wg-status-degraded-solid" : "text-wg-text-muted"}`} aria-hidden="true" /><span class="sr-only">{text(statusLabel(monitoring))}</span>
                                    <a class="min-w-0 text-wg-text no-underline focus-visible:outline-2 focus-visible:outline-wg-focus" href={`/monitorings/${monitoring.id}`}><span class="block truncate text-sm font-medium">{monitoring.name}</span><span class="block truncate text-xs text-wg-text-muted">{typeLabel(monitoring.type)}{#each monitoring.tags ?? [] as tag (tag.id)}{" · "}#{tag.name}{/each}</span></a>
                                    {#if monitoring.can_manage}<DropdownMenu.Root><DropdownMenu.Trigger class="grid size-8 place-items-center rounded-control text-wg-text-muted hover:bg-wg-surface-muted focus-visible:outline-2 focus-visible:outline-wg-focus" aria-label={`${text("Actions for")} ${monitoring.name}`}><MoreHorizontalIcon class="size-4" /></DropdownMenu.Trigger><DropdownMenu.Content align="end" portalProps={{ to: "#localized-app" }}><DropdownMenu.Item onclick={() => goto(`/monitorings/${monitoring.id}`)}>{text("Open")}</DropdownMenu.Item><DropdownMenu.Item onclick={() => goto(`/monitorings/${monitoring.id}/edit`)}>{text("Edit")}</DropdownMenu.Item><DropdownMenu.Item onclick={() => runRowAction(monitoring, monitoring.lifecycle_status === "paused" ? "resume" : "pause")}>{text(monitoring.lifecycle_status === "paused" ? "Resume" : "Pause")}</DropdownMenu.Item><DropdownMenu.Item variant="destructive" onclick={() => runRowAction(monitoring, "delete")}>{text("Delete")}</DropdownMenu.Item></DropdownMenu.Content></DropdownMenu.Root>{:else}<span></span>{/if}
                                    <div class="col-start-3 col-end-5 grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-2"><span class="truncate text-xs text-wg-text-muted">{monitoring.target}</span><span class="font-mono text-xs tabular-nums text-wg-text-muted">{uptimePercentage(monitoring)}</span><AvailabilityRibbon class="col-span-2 h-2" points={ribbonPoints(monitoring)} ariaLabel={`${text("Last 24 hours availability")}: ${monitoring.name}`} /><span class="truncate text-[11px] text-wg-text-muted">{relativeCheck(monitoring)}</span><span class="text-right font-mono text-[11px] tabular-nums text-wg-text-muted">{monitoring.latest_check?.response_time_ms == null ? "—" : `${formatNumber(Math.round(monitoring.latest_check.response_time_ms))} ms`}</span></div>
                                </article>
                            {/each}
                        {/each}
                    </div>
                    <div class="hidden border-t border-wg-border min-[80rem]:block [&_[data-slot=card]]:rounded-none [&_[data-slot=card]]:border-0">
                        <DataTable caption="Monitorings">
                            <Table.Header><Table.Row><Table.Head scope="col"><Checkbox aria-label={text("Select all monitorings on this page")} checked={allVisibleSelected} indeterminate={!allVisibleSelected && visibleMonitorings.some((item) => selectedIds.includes(item.id))} onchange={(event) => selectVisible(event.currentTarget.checked)} /></Table.Head><Table.Head scope="col">{text("Name")}</Table.Head><Table.Head scope="col">{text("Last 24 hours")}</Table.Head><Table.Head scope="col" class="text-right">{text("Uptime")}</Table.Head><Table.Head scope="col" class="text-right">{text("Response")}</Table.Head><Table.Head scope="col" class="text-right">{text("Checked")}</Table.Head><Table.Head scope="col"></Table.Head></Table.Row></Table.Header>
                            <Table.Body>{#each monitoringSections as section (section.id)}
                                {#if section.name}<Table.Row><Table.Cell colspan={7} class="bg-wg-surface-muted py-2 text-xs font-medium text-wg-text-muted">{section.name}<span class="ml-2 font-mono tabular-nums">{section.items.length}</span></Table.Cell></Table.Row>{/if}
                                {#each section.items as monitoring (monitoring.id)}
                                    {@const RowIcon = rowStatusIcon(monitoring)}
                                    <Table.Row class={`${selectedIds.includes(monitoring.id) ? "bg-wg-surface-selected" : statusTone(monitoring) === "danger" ? "bg-wg-status-down/5" : "hover:bg-wg-surface-muted/50"} ${density === "compact" ? "[&>td]:py-2" : "[&>td]:py-3"}`}>
                                        <Table.Cell><Checkbox aria-label={`${text("Select")} ${monitoring.name}`} checked={selectedIds.includes(monitoring.id)} onchange={() => toggleSelected(monitoring.id)} /></Table.Cell>
                                        <Table.Cell class="min-w-56"><a class="flex min-w-0 items-center gap-2 text-wg-text no-underline" href={`/monitorings/${monitoring.id}`}><RowIcon class={`size-4 shrink-0 ${statusTone(monitoring) === "healthy" ? "text-wg-status-up-solid" : statusTone(monitoring) === "danger" ? "text-wg-status-down-solid" : statusTone(monitoring) === "degraded" ? "text-wg-status-degraded-solid" : "text-wg-text-muted"}`} aria-hidden="true" /><span class="sr-only">{text(statusLabel(monitoring))}</span><span class="min-w-0"><span class="block truncate font-medium">{monitoring.name}</span><span class="block truncate text-xs text-wg-text-muted">{monitoring.target} · {typeLabel(monitoring.type)}{#each monitoring.tags ?? [] as tag (tag.id)}{" · "}#{tag.name}{/each}</span></span></a></Table.Cell>
                                        <Table.Cell class="min-w-48"><AvailabilityRibbon points={ribbonPoints(monitoring)} ariaLabel={`${text("Last 24 hours availability")}: ${monitoring.name}`} /><span class="sr-only">{text("No data segments mean no recorded checks.")}</span></Table.Cell>
                                        <Table.Cell class="text-right font-mono text-xs tabular-nums">{uptimePercentage(monitoring)}</Table.Cell>
                                        <Table.Cell class="text-right font-mono text-xs tabular-nums">{monitoring.latest_check?.response_time_ms == null ? "—" : `${formatNumber(Math.round(monitoring.latest_check.response_time_ms))} ms`}</Table.Cell>
                                        <Table.Cell class="text-right font-mono text-xs tabular-nums text-wg-text-muted">{relativeCheck(monitoring)}</Table.Cell>
                                        <Table.Cell class="text-right">{#if monitoring.can_manage}<DropdownMenu.Root><DropdownMenu.Trigger class="grid size-8 place-items-center rounded-control text-wg-text-muted hover:bg-wg-surface-muted focus-visible:outline-2 focus-visible:outline-wg-focus" aria-label={`${text("Actions for")} ${monitoring.name}`}><MoreHorizontalIcon class="size-4" /></DropdownMenu.Trigger><DropdownMenu.Content align="end" portalProps={{ to: "#localized-app" }}><DropdownMenu.Item onclick={() => goto(`/monitorings/${monitoring.id}`)}>{text("Open")}</DropdownMenu.Item><DropdownMenu.Item onclick={() => goto(`/monitorings/${monitoring.id}/edit`)}>{text("Edit")}</DropdownMenu.Item><DropdownMenu.Item onclick={() => runRowAction(monitoring, monitoring.lifecycle_status === "paused" ? "resume" : "pause")}>{text(monitoring.lifecycle_status === "paused" ? "Resume" : "Pause")}</DropdownMenu.Item><DropdownMenu.Item variant="destructive" onclick={() => runRowAction(monitoring, "delete")}>{text("Delete")}</DropdownMenu.Item></DropdownMenu.Content></DropdownMenu.Root>{/if}</Table.Cell>
                                    </Table.Row>
                                {/each}
                            {/each}</Table.Body>
                        </DataTable>
                    </div>
                {/if}
                {#if monitorings.meta.last_page > 1}<Separator class="bg-wg-border" /><div class="px-5 py-4 sm:px-6"><Pagination page={monitorings.meta.current_page} pages={monitorings.meta.last_page} href={paginationHref} /></div>{/if}
            </Card.Root>
    {/if}
    {/if}
</PageContainer>

<Dialog bind:open={createOpen} title="Create monitoring" description="Configure a monitoring and start collecting results." size="wide">{#if createForm}<label class="mb-4 block text-sm font-medium">{text("Start from a template")}<Select class="mt-1" bind:value={selectedTemplate}><option value="">{text("Blank monitoring")}</option><option value="website">{text("Website HTTP and SSL")}</option><option value="heartbeat">{text("Heartbeat cron job")}</option><option value="api-keyword">{text("API health with keyword")}</option></Select></label>{#key selectedTemplate}<MonitoringForm options={createForm} template={selectedTemplate} action="/api/monitorings" method="POST" presentation="guided-create" onSuccess={handleCreateSuccess} onCancel={() => (createOpen = false)} />{/key}{/if}</Dialog>
<Dialog bind:open={importOpen} title="Import monitorings" description="Review imported checks before applying them." size="wide"><MonitoringImportWizard /></Dialog>
