<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { page } from "$app/state";
    import { translate } from "#lib/i18n/localize.ts";
    import { formatNumber } from "#lib/i18n/format.ts";
    import { appRoutes } from "#lib/routes.ts";
    interface Props { data: { dashboard: Record<string, number> }; } let { data }: Props = $props(); const t = (value: string): string => translate(value, page.data.locale, page.data.messages); const cards = [{ label: "Users", key: "users", href: appRoutes.adminUsers }, { label: "Packages", key: "packages", href: appRoutes.adminPackages }, { label: "Server instances", key: "server_instances", href: appRoutes.adminInstances }, { label: "Active instances", key: "active_server_instances", href: appRoutes.adminInstances }, { label: "API requests · 24h", key: "api_requests_last_24_hours", href: appRoutes.adminApi }, { label: "Audit events · 24h", key: "audit_events_last_24_hours", href: appRoutes.adminActivityLogs }];</script>
<svelte:head><title>Administration | WebGuard</title></svelte:head><PageContainer width="wide"><PageHeader title="Administration dashboard" description="Operational overview across accounts, packages, infrastructure, and audit activity." /><section class="mt-5 divide-y divide-wg-border border-y border-wg-border">{#each cards as card}<a class="flex min-h-14 items-center justify-between gap-4 py-3 text-wg-text no-underline hover:bg-wg-surface-selected" href={card.href}><span>{t(card.label)}</span><span class="font-mono text-lg tabular-nums">{formatNumber(data.dashboard[card.key] ?? 0)}</span></a>{/each}</section></PageContainer>
