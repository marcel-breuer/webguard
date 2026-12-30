<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { appRoutes } from "#lib/routes.ts";
    import AdminCrudTable from "#lib/components/AdminCrudTable.svelte";
    import { adminUserActions } from "#lib/admin-users.ts";
    import type { FirstPartySession } from "#lib/api/models.ts";
    import { page } from "$app/state";
    import { localized, translate } from "#lib/i18n/localize.ts";

    interface Props { data: { query: { direction: "asc" | "desc"; page: number; perPage: number; role: string; search: string; sort: string }; session: FirstPartySession; users: { data: { items: Array<Record<string, unknown>>; pagination: { current_page: number; last_page: number; total: number } }; options: { packages: Array<{ id: string; monitoring_limit: number }>; roles: string[] } } }; }
    let { data }: Props = $props();
    // The table renders badges from the raw cell value, so the timestamp becomes a status.
    const items = $derived(data.users.data.items.map((user) => ({ ...user, status: user.suspended_at ? "suspended" : "active" })));
    function roleLabel(value: string): string {
        const label = value === "admin" ? "Admin" : value === "regular" ? "Regular user" : value === "demo" ? "Demo account" : value;
        return translate(label, page.data.locale, page.data.messages);
    }
</script>

<svelte:head><title>Users | WebGuard</title></svelte:head>
<PageContainer width="wide"><AdminCrudTable title="Users" description="Manage user accounts, roles, packages, and verification state." singular="user" endpoint="/api/admin/users" pagePath={appRoutes.adminUsers} {items} pagination={data.users.data.pagination} query={data.query} tableFilters={[{ name: "role", label: "Role", value: data.query.role, options: data.users.options.roles.map((role) => ({ value: role, label: roleLabel(role) })) }]} itemLabel={(item) => String(item.email)} columns={[{ key: "name", label: "Name", sortKey: "name" }, { key: "email", label: "Email", sortKey: "email" }, { key: "role", label: "Role", sortKey: "role", format: (value) => roleLabel(String(value ?? "")) }, { key: "package_limit", label: "Monitoring limit" }, { key: "email_verified_at", label: "Verified", format: (value) => value ? "Verified" : "Unverified" }, { key: "status", label: "Status", format: (value) => value === "suspended" ? "Suspended" : "Active" }]} fields={[{ name: "name", label: "Name", required: true }, { name: "email", label: "Email", type: "email", required: true }, { name: "password", label: "Password", type: "password", required: true }, { name: "role", label: "Role", type: "select", required: true, options: data.users.options.roles.map((role) => ({ value: role, label: roleLabel(role) })) }, { name: "package_id", label: "Package", type: "select", options: [{ value: "", label: "No package" }, ...data.users.options.packages.map((item) => ({ value: item.id, label: localized(":count monitorings", { count: item.monitoring_limit }, page.data.locale, page.data.messages) }))] }]} extraActions={(item) => adminUserActions(item, data.session.user.id)} /></PageContainer>
