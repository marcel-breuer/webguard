<script lang="ts">
    import { page } from "$app/state";
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { Label } from "#lib/components/ui/label/index.ts";
    import { FieldDescription, FieldError, FieldLegend, FieldSet } from "#lib/components/ui/field/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { onDestroy } from "svelte";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import Button from "#lib/components/Button.svelte";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import Select from "#lib/components/Select.svelte";
    import Textarea from "#lib/components/Textarea.svelte";
    import { translate } from "#lib/i18n/localize.ts";

    interface Assignment { id: string; name: string; target: string; }
    interface EscalationPolicy { id: string; name: string; team_name: string; }
    interface Group { id: string; name: string; description: string | null; sla: { target_percentage: number | null; monthly_reports_enabled: boolean }; escalation_policy: { id: string; name: string } | null; assignments: Assignment[]; }
    interface Props {
        action: string;
        method: "POST" | "PATCH";
        assignments: Assignment[];
        escalationPolicies: EscalationPolicy[] | null;
        escalationPoliciesError: string | null;
        group?: Group | null;
        onSuccess: () => void;
    }

    let { action, method, assignments, escalationPolicies, escalationPoliciesError, group = null, onSuccess }: Props = $props();
    const text = (value: string): string => translate(value, page.data.locale, page.data.messages);
    let selectedMonitoringIds = $state<string[]>([]);
    let availableAssignments = $state<Assignment[]>([]);
    let search = $state("");
    let submitting = $state(false);
    let searching = $state(false);
    let error = $state("");
    let searchError = $state("");
    let errors = $state<Record<string, string[]>>({});
    let selectedEscalationPolicyId = $state((() => group?.escalation_policy?.id ?? "")());
    let searchTimer: number | undefined;
    let searchRequest = 0;
    const policyOptions = $derived(Array.from(new Map([
        ...(escalationPolicies ?? []).map((policy) => [policy.id, { value: policy.id, label: `${policy.name} · ${policy.team_name}` }] as const),
        ...(group?.escalation_policy ? [[group.escalation_policy.id, { value: group.escalation_policy.id, label: group.escalation_policy.name }] as const] : []),
    ]).values()));

    onDestroy(() => {
        if (searchTimer !== undefined) {
            window.clearTimeout(searchTimer);
        }
    });

    $effect(() => {
        selectedMonitoringIds = group?.assignments.map((monitoring) => monitoring.id) ?? [];
    });

    $effect(() => {
        selectedEscalationPolicyId = group?.escalation_policy?.id ?? "";
    });

    $effect(() => {
        availableAssignments = mergeAssignments(assignments, group?.assignments ?? []);
    });

    function mergeAssignments(...assignmentLists: Assignment[][]): Assignment[] {
        return Array.from(new Map(assignmentLists.flat().map((assignment) => [assignment.id, assignment])).values());
    }

    function errorFor(field: string): string | undefined { return errors[field]?.[0]; }

    function scheduleSearch(): void {
        if (searchTimer !== undefined) {
            window.clearTimeout(searchTimer);
        }

        searchTimer = window.setTimeout(() => void loadAssignments(), 250);
    }

    async function loadAssignments(): Promise<void> {
        const requestId = ++searchRequest;
        const query = search.trim();
        const params = new URLSearchParams({ per_page: "100" });

        if (query !== "") {
            params.set("search", query);
        }

        searching = true;
        searchError = "";

        try {
            const response = await requestFirstPartyApi<Assignment[]>(`/api/monitoring-groups/assignment-options?${params.toString()}`);

            if (requestId === searchRequest) {
                availableAssignments = mergeAssignments(response.data, group?.assignments ?? []);
            }
        } catch (exception) {
            if (requestId === searchRequest) {
                searchError = exception instanceof FirstPartyApiError ? exception.message : "The monitorings could not be searched.";
            }
        } finally {
            if (requestId === searchRequest) {
                searching = false;
            }
        }
    }

    async function submit(event: SubmitEvent): Promise<void> {
        event.preventDefault();

        if (submitting) {
            return;
        }

        submitting = true;
        error = "";
        errors = {};

        try {
            await requestFirstPartyApi(action, { body: new FormData(event.currentTarget as HTMLFormElement), method });
            await onSuccess();
        } catch (exception) {
            if (exception instanceof FirstPartyApiError) {
                error = exception.message;
                errors = exception.errors;
            } else {
                error = "The monitoring group could not be saved.";
            }
        } finally {
            submitting = false;
        }
    }
</script>

<form class="grid gap-4 sm:gap-5" onsubmit={submit} aria-busy={submitting} novalidate>
    <Field label="Name" error={errorFor("name")} required><Input name="name" value={group?.name ?? ""} required /></Field>
    <Field label="Description" error={errorFor("description")}><Textarea class="min-h-28" name="description" value={group?.description ?? ""} /></Field>
    <FieldSet class="grid gap-2"><FieldLegend class="text-sm font-bold">{text("Escalation policy")}</FieldLegend>
        {#if escalationPoliciesError}<Alert variant="destructive" class="text-sm" role="alert">{escalationPoliciesError}</Alert>
        {:else if escalationPolicies === null}<p class="text-sm text-wg-text-muted" role="status" aria-live="polite">Loading escalation policies…</p>
        {:else}<Field label={text("Policy")} error={errorFor("escalation_policy_id")} hint={text("Optional. The policy's escalation steps apply to incidents in this group.")}><Select name="escalation_policy_id" options={policyOptions} bind:value={selectedEscalationPolicyId} placeholder={text("No escalation policy")} searchPlaceholder={text("Search escalation policies")} noOptionsLabel={text("No escalation policies are available.")} noResultsLabel={text("No matching policies found.")} /></Field>{#if escalationPolicies.length === 0}<p class="text-sm text-wg-text-muted">{text("No escalation policies are available for your teams.")}</p>{/if}{/if}
    </FieldSet>
    <FieldSet class="grid gap-3 rounded-xl border border-wg-border p-4"><FieldLegend class="px-1 text-sm font-semibold">SLA reporting</FieldLegend><Field label="Monthly uptime target (%)" hint="Unknown monitoring time is excluded. Planned maintenance is excluded from the measured period."><Input name="sla_target_percentage" type="number" min="0" max="100" step="0.01" value={group?.sla.target_percentage ?? ""} /></Field><input name="sla_report_enabled" type="hidden" value="0" /><Label class="flex min-h-11 items-center gap-3 text-sm font-medium"><Checkbox name="sla_report_enabled" value="1" checked={group?.sla.monthly_reports_enabled ?? false} /> Email the previous month's report on the first day of each month</Label></FieldSet>
    <FieldSet class="grid gap-2"><FieldLegend class="text-sm font-bold">Private monitorings</FieldLegend><FieldDescription class="mt-0 text-sm leading-6 text-wg-text-muted">Groups can contain monitorings that you privately own.</FieldDescription><Input type="search" bind:value={search} aria-label="Search private monitorings" placeholder="Search by name or target" oninput={scheduleSearch} /><Surface variant="inset" class="max-h-56 overflow-y-auto rounded-lg border-wg-border bg-transparent p-3 shadow-none" aria-busy={searching}>{#if searching}<p class="text-sm text-wg-text-muted">Searching monitorings...</p>{:else if availableAssignments.length > 0}{#each availableAssignments as monitoring}<Label class="flex min-h-10 items-center gap-3 border-b border-wg-border py-2 text-sm last:border-b-0"><Checkbox name="monitoring_ids[]" value={monitoring.id} bind:group={selectedMonitoringIds} /><span class="min-w-0"><span class="block font-bold">{monitoring.name}</span><span class="block truncate text-wg-text-muted">{monitoring.target}</span></span></Label>{/each}{:else}<p class="text-sm text-wg-text-muted">{search === "" ? "No private monitorings are available." : "No matching private monitorings found."}</p>{/if}</Surface>{#if searchError}<Alert variant="destructive" class="text-sm">{searchError}</Alert>{/if}{#if errorFor("monitoring_ids")}<FieldError class="text-sm text-wg-danger">{errorFor("monitoring_ids")}</FieldError>{/if}</FieldSet>
    {#if error}<Alert variant="destructive" class="text-sm font-bold">{error}</Alert>{/if}
    <Button class="min-h-11" type="submit" loading={submitting}>{group ? "Save group" : "Create group"}</Button>
</form>
