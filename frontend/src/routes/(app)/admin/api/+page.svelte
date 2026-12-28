<script lang="ts">
    import { page } from "$app/state";
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { Field as FilterField, FieldLabel } from "#lib/components/ui/field/index.ts";
    import { Button as ActionLink } from "#lib/components/ui/button/index.ts";
    import * as Table from "#lib/components/ui/table/index.ts";
    import { appRoutes } from "#lib/routes.ts";
    import { localized, translate } from "#lib/i18n/localize.ts";
    import { formatDateTime, formatNumber } from "#lib/i18n/format.ts";
    import Button from "#lib/components/Button.svelte";
    import DataTable from "#lib/components/DataTable.svelte";
    import Input from "#lib/components/Input.svelte";
    import Pagination from "#lib/components/Pagination.svelte";
    import Select from "#lib/components/Select.svelte";
    import type { AdminApiLog, AdminApiLogUser, Paginated } from "#lib/api/admin.ts";

    type SortKey = "created_at" | "user_email" | "route";
    type Direction = "asc" | "desc";

    interface Props {
        data: {
            filters: { direction: string; page: number; perPage: number; search: string; sort: string; userId: string };
            logs: { data: Paginated<AdminApiLog>; options: { users: AdminApiLogUser[] } };
        };
    }

    const filterId = $props.id();
    let { data }: Props = $props();
    const t = (value: string): string => translate(value, page.data.locale, page.data.messages);
    const logs = $derived(data.logs.data);
    const filters = $derived(data.filters);

    function date(value: string | null): string {
        return formatDateTime(value, "—");
    }

    function href(overrides: Partial<{ direction: Direction; page: number; perPage: number; search: string; sort: SortKey; userId: string }> = {}): string {
        const values = {
            direction: filters.direction as Direction,
            page: filters.page,
            perPage: filters.perPage,
            search: filters.search,
            sort: filters.sort as SortKey,
            userId: filters.userId,
            ...overrides,
        };
        const params = new URLSearchParams();

        if (values.search !== "") params.set("search", values.search);
        if (values.userId !== "") params.set("user_id", values.userId);
        if (values.perPage !== 25) params.set("per_page", String(values.perPage));
        if (values.sort !== "created_at") params.set("sort", values.sort);
        if (values.direction !== "desc") params.set("direction", values.direction);
        if (values.page > 1) params.set("page", String(values.page));

        return params.size > 0 ? `${appRoutes.adminApi}?${params}` : appRoutes.adminApi;
    }

    function sortHref(sort: SortKey): string {
        const direction: Direction = filters.sort === sort && filters.direction === "asc" ? "desc" : "asc";

        return href({ direction, page: 1, sort });
    }

    function sortLabel(sort: SortKey): string {
        if (filters.sort !== sort) return "";

        return filters.direction === "asc" ? " ↑" : " ↓";
    }

    function paginationHref(page: number): string {
        return href({ page });
    }
</script>

<svelte:head><title>API access | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title="API access" description="Review recent authenticated API usage without exposing credentials." />

    <div class="mb-5 border-y border-wg-border py-4">
        <form class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_14rem_8rem_auto] sm:items-end" method="GET">

            <FilterField>
                <FieldLabel for={`${filterId}-search`} class="font-bold">Search</FieldLabel>
                <Input id={`${filterId}-search`} name="search" type="search" value={filters.search} placeholder="Search route or user email" />
            </FilterField>

            <FilterField>
                <FieldLabel for={`${filterId}-user_id`} class="font-bold">User</FieldLabel>
                <Select id={`${filterId}-user_id`} name="user_id" value={filters.userId}><option value="">All users</option>{#each data.logs.options.users as user}<option value={user.id}>{user.email}</option>{/each}</Select>
            </FilterField>

            <FilterField>
                <FieldLabel for={`${filterId}-per_page`} class="font-bold">Rows</FieldLabel>
                <Select id={`${filterId}-per_page`} name="per_page" value={String(filters.perPage)}><option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option></Select>
            </FilterField>

            <div class="flex flex-col gap-2 sm:flex-row sm:gap-3"><Button type="submit">Apply</Button><ActionLink variant="outline" class="no-underline" href={appRoutes.adminApi}>Reset</ActionLink></div>

            <input name="sort" type="hidden" value={filters.sort} /><input name="direction" type="hidden" value={filters.direction} />

        </form>
    </div>

    {#if logs.items.length === 0}
        <p class="py-8 text-center text-sm text-wg-text-muted">No API activity matches the selected filters.</p>
    {:else}
        <DataTable caption="API usage">
            <Table.Header><Table.Row><Table.Head aria-sort={filters.sort === "created_at" ? filters.direction === "asc" ? "ascending" : "descending" : "none"}><a class="font-bold text-wg-text-muted no-underline hover:text-wg-text" href={sortHref("created_at")}>{t("Time")}{sortLabel("created_at")}</a></Table.Head><Table.Head aria-sort={filters.sort === "user_email" ? filters.direction === "asc" ? "ascending" : "descending" : "none"}><a class="font-bold text-wg-text-muted no-underline hover:text-wg-text" href={sortHref("user_email")}>{t("User")}{sortLabel("user_email")}</a></Table.Head><Table.Head aria-sort={filters.sort === "route" ? filters.direction === "asc" ? "ascending" : "descending" : "none"}><a class="font-bold text-wg-text-muted no-underline hover:text-wg-text" href={sortHref("route")}>{t("Endpoint")}{sortLabel("route")}</a></Table.Head></Table.Row></Table.Header>
            <Table.Body>{#each logs.items as log (log.id)}<Table.Row><Table.Cell class="whitespace-nowrap">{date(log.created_at)}</Table.Cell><Table.Cell>{log.user_email ?? "Deleted user"}</Table.Cell><Table.Cell class="max-w-150 truncate" title={log.route ?? ""}>{log.route ?? "—"}</Table.Cell></Table.Row>{/each}</Table.Body>
        </DataTable>
        <div class="mt-4 flex flex-col gap-3 text-sm text-wg-text-muted sm:flex-row sm:items-center sm:justify-between"><p>{localized("Showing :count of :total entries", { count: formatNumber(logs.items.length), total: formatNumber(logs.pagination.total) }, page.data.locale, page.data.messages)}</p><Pagination page={logs.pagination.current_page} pages={logs.pagination.last_page} href={paginationHref} /></div>
    {/if}
</PageContainer>
