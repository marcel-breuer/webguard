<script lang="ts">
    import { requestConfirmation } from "#lib/confirmation.ts";
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { formatNumber } from "#lib/i18n/format.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import { page } from "$app/state";
    import Button from "#lib/components/Button.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import Select from "#lib/components/Select.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import type { MaintenanceCapabilities, MaintenanceWindow } from "./+page.server";

    interface Props { data: { capabilities: MaintenanceCapabilities; oneOff: { data: MaintenanceWindow[] }; recurring: { data: MaintenanceWindow[] } }; }
    let { data }: Props = $props();
    let mode = $state<"one_off" | "recurring">("one_off");
    let scope = $state<"monitoring" | "group">("monitoring");
    let scheduleOpen = $state(false);
    let submitting = $state(false);
    let pendingWindowAction = $state<string | null>(null);
    let error = $state("");
    let message = $state("");
    const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    const sections: Array<{ key: MaintenanceWindow["state"]; title: string }> = [
        { key: "active", title: "Active" }, { key: "upcoming", title: "Upcoming" },
        { key: "expired", title: "Past" }, { key: "disabled", title: "Paused recurring" },
    ];

    function text(value: string): string { return translate(value, page.data.locale, page.data.messages); }
    function timestamp(value: string | null, timezoneId: string): string {
        if (value === null) return text("Open-ended");
        const locale = page.data.locale === "de" ? "de-DE" : "en-US";
        return new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short", timeZone: timezoneId }).format(new Date(value));
    }
    function windowsFor(state: MaintenanceWindow["state"]): MaintenanceWindow[] {
        return [...data.oneOff.data, ...data.recurring.data].filter((window) => window.state === state);
    }
    function tone(state: MaintenanceWindow["state"]): "healthy" | "degraded" | "danger" | "neutral" | "paused" {
        return state === "active" ? "healthy" : state === "upcoming" ? "degraded" : state === "disabled" ? "paused" : "neutral";
    }
    function stateLabel(state: MaintenanceWindow["state"]): string { return state.replaceAll("_", " "); }

    async function schedule(event: SubmitEvent): Promise<void> {
        event.preventDefault();
        if (submitting) return;
        submitting = true;
        error = "";
        message = "";
        try {
            const response = await requestFirstPartyApi<{ kind: string; updated_count?: number }>("/api/maintenance", {
                body: new FormData(event.currentTarget as HTMLFormElement),
                headers: { "Idempotency-Key": crypto.randomUUID() },
                method: "POST",
            });
            message = response.data.kind === "one_off" ? `Maintenance scheduled for ${formatNumber(response.data.updated_count ?? 0)} monitoring(s).` : "Recurring maintenance scheduled.";
            scheduleOpen = false;
            await invalidateAll();
        } catch (exception) {
            error = exception instanceof FirstPartyApiError ? exception.message : "Maintenance could not be scheduled.";
        } finally { submitting = false; }
    }

    async function cancel(window: MaintenanceWindow): Promise<void> {
        if (!(await requestConfirmation({ title: "Clear maintenance?", description: "Clear maintenance for :name?", confirmLabel: "Clear maintenance", replacements: { name: window.target.name } }))) return;
        if (pendingWindowAction !== null) return;
        pendingWindowAction = `one-off:${window.id}`;
        error = "";
        try {
            await requestFirstPartyApi(`/api/maintenance/one-off/${window.id}`, { method: "DELETE" });
            await invalidateAll();
        } catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : "Maintenance could not be cleared."; } finally { pendingWindowAction = null; }
    }

    async function toggle(window: MaintenanceWindow): Promise<void> {
        if (pendingWindowAction !== null) return;
        pendingWindowAction = `recurring:${window.id}`;
        error = "";
        try {
            await requestFirstPartyApi(`/api/maintenance/recurring/${window.id}`, { body: JSON.stringify({ enabled: !window.enabled }), method: "PATCH" });
            await invalidateAll();
        } catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : "Recurring maintenance could not be updated."; } finally { pendingWindowAction = null; }
    }
</script>

<svelte:head><title>Maintenance | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title="Maintenance" description="Schedule planned maintenance for manageable monitorings and private groups.">
        {#snippet actions()}{#if data.capabilities.can_schedule}<Button class="min-h-9 w-full sm:w-auto" onclick={() => (scheduleOpen = true)}>Schedule maintenance</Button>{/if}{/snippet}
    </PageHeader>
    {#if message}<Alert variant="inline" class="mb-6 text-sm font-bold text-wg-status-up-foreground" role="status">{message}</Alert>{/if}
    {#if error}<Alert variant="destructive" class="mb-6 text-sm font-bold" role="alert">{error}</Alert>{/if}
    <section class="grid gap-6" aria-label="Maintenance windows">
        {#each sections as section (section.key)}
            {#if windowsFor(section.key).length > 0}
                <section aria-labelledby={`maintenance-${section.key}`}>
                    <h2 id={`maintenance-${section.key}`} class="mb-3 text-lg font-semibold">{text(section.title)}<span class="ml-2 text-sm font-normal tabular-nums text-wg-text-muted">{formatNumber(windowsFor(section.key).length)}</span></h2>
                    <div class="divide-y divide-wg-border rounded-xl border border-wg-border">
                        {#each windowsFor(section.key) as window (`${window.kind}-${window.id}`)}
                            <article class={`flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between ${window.state === "active" ? "border-l-4 border-l-wg-status-up bg-wg-status-up/5" : ""}`}>
                                <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><h3 class="m-0 break-words font-semibold">{window.target.name}</h3><StatusBadge tone={tone(window.state)} label={stateLabel(window.state)} />{#if window.kind === "recurring"}<span class="text-xs text-wg-text-muted">Recurring</span>{/if}</div>
                                    <p class="mt-1 text-sm tabular-nums text-wg-text-muted">{#if window.kind === "recurring"}{window.schedule.recurrence} · {/if}{timestamp(window.schedule.starts_at, window.schedule.timezone)}{#if window.kind === "recurring"} · {window.schedule.duration_minutes === null ? "—" : formatNumber(window.schedule.duration_minutes)} minutes{:else} · {timestamp(window.schedule.ends_at, window.schedule.timezone)}{/if} · {window.schedule.timezone}</p>
                                </div>
                                {#if window.can_manage}{#if window.kind === "one_off"}<Button class="min-h-9" variant="quiet" type="button" disabled={pendingWindowAction !== null} aria-busy={pendingWindowAction === `one-off:${window.id}`} onclick={() => cancel(window)}>Clear</Button>{:else}<Button class="min-h-9" variant="quiet" type="button" disabled={pendingWindowAction !== null} aria-busy={pendingWindowAction === `recurring:${window.id}`} onclick={() => toggle(window)}>{window.enabled ? "Pause" : "Enable"}</Button>{/if}{/if}
                            </article>
                        {/each}
                    </div>
                </section>
            {/if}
        {/each}
        {#if data.oneOff.data.length === 0 && data.recurring.data.length === 0}<p class="rounded-xl border border-wg-border px-4 py-5 text-sm text-wg-text-muted">{text("No maintenance is scheduled.")}</p>{/if}
    </section>
</PageContainer>

<Dialog bind:open={scheduleOpen} title="Schedule maintenance" description="One-off changes are protected against duplicate submissions.">
    {#if data.capabilities.can_schedule}
        <form class="grid gap-4" onsubmit={schedule} novalidate>
            <Field label="Type"><Select name="mode" bind:value={mode}><option value="one_off">One-off</option><option value="recurring">Recurring</option></Select></Field>
            <Field label="Scope"><Select name="scope" bind:value={scope}><option value="monitoring">Monitoring</option><option value="group">Monitoring group</option></Select></Field>
            {#if scope === "monitoring"}<Field label="Monitoring" required><Select name="monitoring_id" required>{#each data.capabilities.manageable_monitorings as monitoring}<option value={monitoring.id}>{monitoring.name}</option>{/each}</Select></Field>{:else}<Field label="Monitoring group" required><Select name="monitoring_group_id" required>{#each data.capabilities.monitoring_groups as group}<option value={group.id}>{group.name} ({formatNumber(group.monitorings_count)})</option>{/each}</Select></Field>{/if}
            {#if mode === "one_off"}<div class="grid gap-4 sm:grid-cols-2"><Field label="Starts at" required><Input name="maintenance_from" type="datetime-local" required /></Field><Field label="Ends at"><Input name="maintenance_until" type="datetime-local" /></Field></div>{:else}<div class="grid gap-4 sm:grid-cols-2"><Field label="First start" required><Input name="recurring_starts_at" type="datetime-local" required /></Field><Field label="Repeat" required><Select name="recurrence"><option value="weekly">Weekly</option><option value="monthly">Monthly</option></Select></Field><Field label="Duration (minutes)" required><Input name="recurring_duration_minutes" type="number" min="1" max="1440" value="60" required /></Field><Field label="Timezone" required><Input name="recurring_timezone" value={timezone} required /></Field></div>{/if}
            <div class="flex justify-end gap-3"><Button variant="secondary" type="button" onclick={() => (scheduleOpen = false)}>Cancel</Button><Button type="submit" loading={submitting}>Schedule maintenance</Button></div>
        </form>
    {:else}<p class="text-sm leading-6 text-wg-text-muted">You do not have manageable monitorings for maintenance scheduling.</p>{/if}
</Dialog>
