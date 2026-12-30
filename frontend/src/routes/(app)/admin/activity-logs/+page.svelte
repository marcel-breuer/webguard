<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import ChevronDown from "@lucide/svelte/icons/chevron-down";
    import * as Collapsible from "#lib/components/ui/collapsible/index.ts";
    import { Field as FilterField, FieldLabel } from "#lib/components/ui/field/index.ts";
    import { Button as ActionLink } from "#lib/components/ui/button/index.ts";
    import * as Table from "#lib/components/ui/table/index.ts";
    import { appRoutes } from "#lib/routes.ts";
    import { formatDateTime, formatNumber } from "#lib/i18n/format.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import Button from "#lib/components/Button.svelte";
    import DataTable from "#lib/components/DataTable.svelte";
    import Input from "#lib/components/Input.svelte";
    import Pagination from "#lib/components/Pagination.svelte";
    import Select from "#lib/components/Select.svelte";
    import { page } from "$app/state";
    import { localized, translate } from "#lib/i18n/localize.ts";
    import type { AdminActivityLog, Paginated } from "#lib/api/admin.ts";

    type SortKey = "description" | "event" | "created_at";
    type Direction = "asc" | "desc";
    interface Props { data: { filters: { direction: Direction; event: string; page: number; perPage: number; search: string; sort: SortKey }; logs: { data: Paginated<AdminActivityLog>; options: { events: string[] } } }; }
    const filterId = $props.id();
    let { data }: Props = $props();
    const logs = $derived(data.logs.data);
    const filters = $derived(data.filters);
    const t = (value: string): string => translate(value, page.data.locale, page.data.messages);

    function date(value: string | null): string { return formatDateTime(value, "—"); }
    function mcpTool(log: AdminActivityLog): string {
        const properties = log.changes.properties as { tool?: unknown } | undefined;

        return typeof properties?.tool === "string" ? properties.tool : "";
    }
    function changes(log: AdminActivityLog): string { return JSON.stringify(log.changes, null, 2); }
    function eventLabel(value: string | null): string {
        if (!value) return "—";
        const label = value.replaceAll("_", " ").replace(/\b\w/g, (letter) => letter.toUpperCase());
        return t(label);
    }
    function href(overrides: Partial<{ direction: Direction; event: string; page: number; perPage: number; search: string; sort: SortKey }> = {}): string {
        const values = { direction: filters.direction, event: filters.event, page: filters.page, perPage: filters.perPage, search: filters.search, sort: filters.sort, ...overrides };
        const params = new URLSearchParams();
        if (values.search !== "") params.set("search", values.search);
        if (values.event !== "") params.set("event", values.event);
        if (values.perPage !== 25) params.set("per_page", String(values.perPage));
        if (values.sort !== "created_at") params.set("sort", values.sort);
        if (values.direction !== "desc") params.set("direction", values.direction);
        if (values.page > 1) params.set("page", String(values.page));
        return params.size > 0 ? `${appRoutes.adminActivityLogs}?${params}` : appRoutes.adminActivityLogs;
    }
    function sortHref(sort: SortKey): string { return href({ direction: filters.sort === sort && filters.direction === "asc" ? "desc" : "asc", page: 1, sort }); }
    function sortLabel(sort: SortKey): string { return filters.sort === sort ? filters.direction === "asc" ? " ↑" : " ↓" : ""; }
</script>

<svelte:head><title>Activity logs | WebGuard</title></svelte:head>
<PageContainer width="wide">
    <PageHeader title="Activity logs" description="Review privileged and operational events for auditability." />
    <div class="mb-5 border-y border-wg-border py-4">
        <form class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_14rem_8rem_auto] sm:items-end" method="GET">
            <FilterField>
                <FieldLabel for={`${filterId}-search`} class="font-bold">Search</FieldLabel>
                <Input id={`${filterId}-search`} name="search" type="search" value={filters.search} placeholder="Search activity logs" />
            </FilterField>
            <FilterField>
                <FieldLabel for={`${filterId}-event`} class="font-bold">Event</FieldLabel>
                <Select id={`${filterId}-event`} name="event" value={filters.event}><option value="">All events</option>{#each data.logs.options.events as event}<option value={event}>{eventLabel(event)}</option>{/each}</Select>
            </FilterField>
            <FilterField>
                <FieldLabel for={`${filterId}-per_page`} class="font-bold">Rows</FieldLabel>
                <Select id={`${filterId}-per_page`} name="per_page" value={String(filters.perPage)}><option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option></Select>
            </FilterField>
            <div class="flex flex-col gap-2 sm:flex-row sm:gap-3"><Button type="submit">Apply</Button><ActionLink variant="outline" class="no-underline" href={appRoutes.adminActivityLogs}>Reset</ActionLink></div>
            <input name="sort" type="hidden" value={filters.sort} /><input name="direction" type="hidden" value={filters.direction} />
        </form>
    </div>
    {#if logs.items.length === 0}<p class="py-8 text-center text-sm text-wg-text-muted">{t("No activity matches the selected filters.")}</p>{:else}<DataTable caption="Activity logs"><Table.Header><Table.Row><Table.Head>Actor</Table.Head><Table.Head aria-sort={filters.sort === "description" ? filters.direction === "asc" ? "ascending" : "descending" : "none"}><a class="font-bold text-wg-text-muted no-underline hover:text-wg-text" href={sortHref("description")}>{t("Description")}{sortLabel("description")}</a></Table.Head><Table.Head aria-sort={filters.sort === "event" ? filters.direction === "asc" ? "ascending" : "descending" : "none"}><a class="font-bold text-wg-text-muted no-underline hover:text-wg-text" href={sortHref("event")}>{t("Event")}{sortLabel("event")}</a></Table.Head><Table.Head>Subject</Table.Head><Table.Head>Changes</Table.Head><Table.Head aria-sort={filters.sort === "created_at" ? filters.direction === "asc" ? "ascending" : "descending" : "none"}><a class="font-bold text-wg-text-muted no-underline hover:text-wg-text" href={sortHref("created_at")}>{t("Time")}{sortLabel("created_at")}</a></Table.Head></Table.Row></Table.Header><Table.Body>{#each logs.items as log (log.id)}<Table.Row><Table.Cell>{log.actor ?? "System"}</Table.Cell><Table.Cell>{log.description}{#if log.log_name === "mcp"} <Badge variant="secondary">{t("via MCP")}{mcpTool(log) ? ` · ${mcpTool(log)}` : ""}</Badge>{/if}</Table.Cell><Table.Cell>{eventLabel(log.event ?? log.log_name)}</Table.Cell><Table.Cell>{log.subject_id ?? "—"}</Table.Cell><Table.Cell class="min-w-56">{#if Object.keys(log.changes).length > 0}<Collapsible.Root><Collapsible.Trigger class="group flex min-h-6 cursor-pointer items-center gap-1 font-semibold text-wg-text hover:text-wg-text">Show changes<ChevronDown class="size-4 transition-transform group-data-[state=open]:rotate-180" aria-hidden="true" /></Collapsible.Trigger><Collapsible.Content><pre class="mt-3 max-h-72 overflow-auto rounded-lg bg-wg-surface-muted p-3 text-xs leading-5 text-wg-text">{changes(log)}</pre></Collapsible.Content></Collapsible.Root>{:else}<span class="text-wg-text-muted">No changes</span>{/if}</Table.Cell><Table.Cell class="whitespace-nowrap">{date(log.created_at)}</Table.Cell></Table.Row>{/each}</Table.Body></DataTable><div class="mt-4 flex flex-col gap-3 text-sm text-wg-text-muted sm:flex-row sm:items-center sm:justify-between"><p>{localized("Showing :count of :total entries", { count: formatNumber(logs.items.length), total: formatNumber(logs.pagination.total) }, page.data.locale, page.data.messages)}</p><Pagination page={logs.pagination.current_page} pages={logs.pagination.last_page} href={(page) => href({ page })} /></div>{/if}
</PageContainer>
