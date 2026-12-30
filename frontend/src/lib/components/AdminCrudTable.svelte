<script lang="ts">
    import { requestConfirmation, type ConfirmationRequest } from "#lib/confirmation.ts";
    import { Field as FilterField, FieldLabel } from "#lib/components/ui/field/index.ts";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import { Button as ActionLink } from "#lib/components/ui/button/index.ts";
    import * as Table from "#lib/components/ui/table/index.ts";
    import * as DropdownMenu from "#lib/components/ui/dropdown-menu/index.ts";
    import { page } from "$app/state";
    import { localized, translate } from "#lib/i18n/localize.ts";
    import { invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import type { Pagination } from "#lib/api/admin.ts";
    import Button from "#lib/components/Button.svelte";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import DataTable from "#lib/components/DataTable.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import PaginationControls from "#lib/components/Pagination.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import Select from "#lib/components/Select.svelte";
    import { formatNumber } from "#lib/i18n/format.ts";
    import MoreHorizontalIcon from "@lucide/svelte/icons/more-horizontal";
    import StatusBadge, { type StatusTone } from "#lib/components/StatusBadge.svelte";

    type Item = Record<string, unknown>;
    type QueryValue = string | number;
    interface Column { key: string; label: string; sortKey?: string; format?: (value: unknown, item: Item) => string; statusTone?: (value: unknown, item: Item) => StatusTone; }
    interface CrudField { name: string; label: string; type?: "text" | "email" | "password" | "number" | "select" | "checkbox"; required?: boolean; options?: Array<{ value: string; label: string }>; }
    interface TableFilter { name: string; label: string; value: string; options: Array<{ value: string; label: string }>; }
    interface TableQuery { search: string; perPage: number; sort: string; direction: "asc" | "desc"; [key: string]: QueryValue; }
    interface Props {
        title: string;
        description: string;
        singular: string;
        endpoint: string;
        pagePath: string;
        items: Item[];
        pagination: Pagination;
        query: TableQuery;
        columns: Column[];
        fields: CrudField[];
        tableFilters?: TableFilter[];
        createDefaults?: Item;
        itemLabel?: (item: Item) => string;
        extraActions?: (item: Item) => Array<{ label: string; endpoint: string; confirm?: ConfirmationRequest }>;
    }

    const filterId = $props.id();
    let { title, description, singular, endpoint, pagePath, items, pagination, query, columns, fields, tableFilters = [], createDefaults = {}, itemLabel = (item) => String(item.id), extraActions = () => [] }: Props = $props();
    let dialogOpen = $state(false);
    let editing = $state<Item | null>(null);
    let error = $state("");
    let saving = $state(false);
    const t = (value: string): string => translate(value, page.data.locale, page.data.messages);

    function openCreate(): void { editing = null; error = ""; dialogOpen = true; }
    function openEdit(item: Item): void { editing = item; error = ""; dialogOpen = true; }
    function value(item: Item | null, field: CrudField): string { const raw = item?.[field.name] ?? createDefaults[field.name] ?? ""; return String(raw); }
    function format(column: Column, item: Item): string {
        const value = item[column.key];

        if (column.format) return column.format(value, item);
        if (typeof value === "number") return formatNumber(value);

        return String(value ?? "—");
    }

    function statusTone(value: unknown): StatusTone {
        if (typeof value === "boolean") return value ? "healthy" : "neutral";
        const status = String(value ?? "").toLowerCase();
        if (["healthy", "active", "enabled", "available", "selectable"].includes(status)) return "healthy";
        if (["stale", "degraded", "warning"].includes(status)) return "degraded";
        if (["inactive", "never_seen", "unavailable", "disabled"].includes(status)) return "neutral";
        if (status === "suspended") return "danger";
        return "neutral";
    }

    function tone(column: Column, item: Item): StatusTone { return column.statusTone?.(item[column.key], item) ?? statusTone(item[column.key]); }

    function isStatus(value: unknown): boolean {
        return typeof value === "boolean" || (typeof value === "string" && ["yes", "no", "true", "false", "active", "inactive", "healthy", "stale", "never_seen", "available", "unavailable", "enabled", "disabled", "suspended"].includes(value.toLowerCase()));
    }

    function searchPlaceholder(): string {
        if (title === "Server instances") return t("Search server instances");
        if (title === "Packages") return t("Search packages");
        if (title === "Users") return t("Search users");
        return t("Search items");
    }

    function numericColumn(column: Column): boolean {
        return ["package_limit", "monitoring_limit", "price"].includes(column.key) && !(title === "Packages" && column.key === "monitoring_limit");
    }

    function href(overrides: Record<string, QueryValue> = {}): string {
        const values: Record<string, QueryValue> = { ...query, ...overrides };
        const params = new URLSearchParams();

        for (const [key, value] of Object.entries(values)) {
            if (value === "" || (key === "page" && value === 1)) continue;
            params.set(key === "perPage" ? "per_page" : key, String(value));
        }

        return params.size > 0 ? `${pagePath}?${params}` : pagePath;
    }

    function sortHref(sort: string): string {
        const direction: "asc" | "desc" = query.sort === sort && query.direction === "asc" ? "desc" : "asc";
        return href({ direction, page: 1, sort });
    }

    function sortLabel(sort: string): string {
        if (query.sort !== sort) return "";
        return query.direction === "asc" ? " ↑" : " ↓";
    }

    async function submit(event: SubmitEvent): Promise<void> {
        event.preventDefault();
        saving = true; error = "";
        const form = event.currentTarget as HTMLFormElement;
        const body = new FormData(form);
        for (const field of fields.filter((field) => field.type === "checkbox")) body.set(field.name, (form.elements.namedItem(field.name) as HTMLInputElement).checked ? "1" : "0");
        try {
            await requestFirstPartyApi(editing ? `${endpoint}/${editing.id}` : endpoint, { method: editing ? "PATCH" : "POST", body });
            dialogOpen = false; editing = null; await invalidateAll();
        } catch (exception) { error = exception instanceof FirstPartyApiError ? t(exception.message) : t("The item could not be saved."); } finally { saving = false; }
    }
    async function remove(item: Item): Promise<void> {
        if (!(await requestConfirmation({ title: "Delete item?", description: "The :name will be permanently deleted.", confirmLabel: "Delete", replacements: { name: itemLabel(item) } }))) return;
        error = "";
        try { await requestFirstPartyApi(`${endpoint}/${item.id}`, { method: "DELETE" }); await invalidateAll(); }
        catch (exception) { error = exception instanceof FirstPartyApiError ? t(exception.message) : t("The item could not be deleted."); }
    }
    async function action(item: Item, mutation: { label: string; endpoint: string; confirm?: ConfirmationRequest }): Promise<void> {
        if (mutation.confirm && !(await requestConfirmation(mutation.confirm))) return;
        error = "";
        try { await requestFirstPartyApi(mutation.endpoint, { method: "POST" }); await invalidateAll(); }
        catch (exception) { error = exception instanceof FirstPartyApiError ? t(exception.message) : t("The item could not be updated."); }
    }
</script>

<section>
    <PageHeader title={title} {description}>
        {#snippet actions()}<Button class="min-h-9" onclick={openCreate}>{t(`Create ${singular}`)}</Button>{/snippet}
    </PageHeader>
    {#if error}<Alert.Root variant="destructive" class="mb-5 font-bold" role="alert"><Alert.Description>{error}</Alert.Description></Alert.Root>{/if}

    <div class="mb-5 border-y border-wg-border py-4">
        <form class="grid items-end gap-3 sm:flex" method="GET">

            <FilterField class="min-w-0 flex-1">
                <FieldLabel for={`${filterId}-search`} class="font-medium">Search</FieldLabel>
                <Input id={`${filterId}-search`} name="search" type="search" value={query.search} placeholder={searchPlaceholder()} />
            </FilterField>

            {#each tableFilters as filter}
                <FilterField class="sm:w-56">
                    <FieldLabel for={`${filterId}-${filter.name}`} class="font-medium leading-5">{filter.label}</FieldLabel>
                    <Select id={`${filterId}-${filter.name}`} name={filter.name} value={filter.value}><option value="">{filter.label === "Status" ? t("All status") : filter.label === "Availability" ? t("All availability") : filter.label === "Role" ? t("All roles") : filter.label === "Event" ? t("All events") : t("All values")}</option>{#each filter.options as option}<option value={option.value}>{option.label}</option>{/each}</Select>
                </FilterField>
            {/each}

            <FilterField class="sm:w-28">
                <FieldLabel for={`${filterId}-per_page`} class="font-medium">Rows</FieldLabel>
                <Select id={`${filterId}-per_page`} name="per_page" value={String(query.perPage)}><option value="10">10</option><option value="20">20</option><option value="25">25</option><option value="50">50</option><option value="100">100</option></Select>
            </FilterField>

            <div class="flex gap-2"><Button type="submit">Apply</Button><ActionLink variant="outline" class="no-underline" href={pagePath}>Reset</ActionLink></div>

            <input name="sort" type="hidden" value={query.sort} /><input name="direction" type="hidden" value={query.direction} />

        </form>
    </div>

    {#if items.length === 0}<EmptyState title={t("No results match the selected filters")} description={t("Try a broader search or reset the table controls.")} />{:else}
        <div class="hidden sm:block"><DataTable caption={title}><Table.Header><Table.Row>{#each columns as column}<Table.Head class={numericColumn(column) ? "text-right tabular-nums" : ""} aria-sort={column.sortKey && query.sort === column.sortKey ? query.direction === "asc" ? "ascending" : "descending" : "none"}>{#if column.sortKey}<a class="font-medium text-wg-text-muted no-underline hover:text-wg-text" href={sortHref(column.sortKey)}>{t(column.label)}{sortLabel(column.sortKey)}</a>{:else}{t(column.label)}{/if}</Table.Head>{/each}<Table.Head class="w-12 text-right">{t("Actions")}</Table.Head></Table.Row></Table.Header><Table.Body>{#each items as item (String(item.id))}<Table.Row>{#each columns as column}<Table.Cell class={numericColumn(column) ? "text-right font-mono tabular-nums" : ""}>{#if isStatus(item[column.key])}<StatusBadge tone={tone(column, item)} label={t(format(column, item))} />{:else}{format(column, item)}{/if}</Table.Cell>{/each}<Table.Cell class="text-right"><DropdownMenu.Root><DropdownMenu.Trigger class="inline-flex size-9 items-center justify-center rounded-md text-wg-text-muted hover:bg-wg-surface-selected hover:text-wg-text focus-visible:outline-2 focus-visible:outline-wg-focus" aria-label={t("Actions for :name").replace(":name", itemLabel(item))}><MoreHorizontalIcon class="size-4" aria-hidden="true" /></DropdownMenu.Trigger><DropdownMenu.Content align="end" portalProps={{ to: "#localized-app" }} aria-label={t("Row actions")}><DropdownMenu.Item onSelect={() => openEdit(item)}>{t("Edit")}</DropdownMenu.Item>{#each extraActions(item) as mutation}<DropdownMenu.Item onSelect={() => action(item, mutation)}>{t(mutation.label)}</DropdownMenu.Item>{/each}<DropdownMenu.Separator /><DropdownMenu.Item variant="destructive" onSelect={() => remove(item)}>{t("Delete")}</DropdownMenu.Item></DropdownMenu.Content></DropdownMenu.Root></Table.Cell></Table.Row>{/each}</Table.Body></DataTable></div>
        <div class="divide-y divide-wg-border border-y border-wg-border sm:hidden">{#each items as item (String(item.id))}<article class="py-3"><div class="flex items-start justify-between gap-3"><div class="min-w-0"><p class="m-0 truncate font-semibold">{format(columns[0], item)}</p>{#each columns.slice(1) as column}<p class="mt-1 mb-0 text-sm text-wg-text-muted"><span class="font-medium text-wg-text">{t(column.label)}:</span> {#if isStatus(item[column.key])}<StatusBadge tone={tone(column, item)} label={t(format(column, item))} />{:else}{format(column, item)}{/if}</p>{/each}</div><DropdownMenu.Root><DropdownMenu.Trigger class="inline-flex size-9 shrink-0 items-center justify-center rounded-md text-wg-text-muted hover:bg-wg-surface-selected hover:text-wg-text focus-visible:outline-2 focus-visible:outline-wg-focus" aria-label={t("Actions for :name").replace(":name", itemLabel(item))}><MoreHorizontalIcon class="size-4" aria-hidden="true" /></DropdownMenu.Trigger><DropdownMenu.Content align="end" portalProps={{ to: "#localized-app" }} aria-label={t("Row actions")}><DropdownMenu.Item onSelect={() => openEdit(item)}>{t("Edit")}</DropdownMenu.Item>{#each extraActions(item) as mutation}<DropdownMenu.Item onSelect={() => action(item, mutation)}>{t(mutation.label)}</DropdownMenu.Item>{/each}<DropdownMenu.Separator /><DropdownMenu.Item variant="destructive" onSelect={() => remove(item)}>{t("Delete")}</DropdownMenu.Item></DropdownMenu.Content></DropdownMenu.Root></div></article>{/each}</div>
    {/if}

    <div class="mt-4 flex flex-col gap-3 text-sm text-wg-text-muted sm:flex-row sm:items-center sm:justify-between"><p>{localized("Showing :count of :total entries", { count: formatNumber(items.length), total: formatNumber(pagination.total) }, page.data.locale, page.data.messages)}</p><PaginationControls page={pagination.current_page} pages={pagination.last_page} href={(page) => href({ page })} /></div>
</section>

<Dialog bind:open={dialogOpen} title={t(editing ? `Edit ${singular}` : `Create ${singular}`)}><form class="grid gap-4" onsubmit={submit} aria-busy={saving}>{#each fields as field}<Field label={t(field.label)} required={field.required}>{#if field.type === "select"}<Select name={field.name} value={value(editing, field)} required={field.required && !editing}>{#each field.options ?? [] as option}<option value={option.value}>{t(option.label)}</option>{/each}</Select>{:else if field.type === "checkbox"}<Checkbox name={field.name} checked={value(editing, field) === "true" || value(editing, field) === "1"} />{:else}<Input name={field.name} type={field.type ?? "text"} value={value(editing, field)} required={field.required && (!editing || field.type !== "password")} />{/if}</Field>{/each}{#if error}<Alert.Root variant="destructive" class="font-bold" role="alert"><Alert.Description>{error}</Alert.Description></Alert.Root>{/if}<Button type="submit" loading={saving}>{editing ? t("Save changes") : t(`Create ${singular}`)}</Button></form></Dialog>
