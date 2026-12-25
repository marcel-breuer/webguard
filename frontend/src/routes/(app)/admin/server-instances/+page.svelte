<script lang="ts">
    import { page } from "$app/state";
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { appRoutes } from "#lib/routes.ts";
    import AdminCrudTable from "#lib/components/AdminCrudTable.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import { translate } from "#lib/i18n/localize.ts";

    const healthLabels: Record<string, string> = { healthy: "Healthy", inactive: "Inactive", never_seen: "Not seen yet", stale: "Stale" };
    function healthLabel(value: unknown): string {
        const key = String(value ?? "").toLowerCase();
        const label = healthLabels[key] ?? key.replaceAll("_", " ").replace(/\b\w/g, (letter) => letter.toUpperCase());

        return translate(label, page.data.locale, page.data.messages);
    }
    function healthTone(value: unknown): "healthy" | "degraded" | "neutral" {
        const status = String(value ?? "").toLowerCase();
        return status === "healthy" ? "healthy" : status === "stale" ? "degraded" : "neutral";
    }

    interface Props { data: { query: { active: string; direction: "asc" | "desc"; page: number; perPage: number; search: string; sort: string }; instances: { data: { items: Array<Record<string, unknown>>; pagination: { current_page: number; last_page: number; total: number } } } }; }
    let { data }: Props = $props();
</script>

<svelte:head><title>Server instances | WebGuard</title></svelte:head>
<PageContainer width="wide"><AdminCrudTable title="Server instances" description="Maintain the regional instances that perform monitoring work." singular="server instance" endpoint="/api/admin/server-instances" pagePath={appRoutes.adminInstances} items={data.instances.data.items} pagination={data.instances.data.pagination} query={data.query} tableFilters={[{ name: "active", label: "Status", value: data.query.active, options: [{ value: "yes", label: "Active" }, { value: "no", label: "Inactive" }] }]} itemLabel={(item) => String(item.display_name)} columns={[{ key: "display_name", label: "Name", sortKey: "display_name" }, { key: "code", label: "Code", sortKey: "code" }, { key: "country_code", label: "Country", sortKey: "country_code" }, { key: "ip_address", label: "IP address", sortKey: "ip_address" }, { key: "health", label: "Health", format: healthLabel, statusTone: healthTone }, { key: "is_active", label: "Active", sortKey: "is_active", format: (value) => value ? "Yes" : "No" }]} fields={[{ name: "code", label: "Code", required: true }, { name: "display_name", label: "Display name", required: true }, { name: "country_code", label: "Country code", required: true }, { name: "region", label: "Region" }, { name: "ip_address", label: "IPv4 address", required: true }, { name: "api_key", label: "API key", type: "password", required: true }, { name: "is_active", label: "Active", type: "checkbox" }]} createDefaults={{ is_active: true }} /></PageContainer>
