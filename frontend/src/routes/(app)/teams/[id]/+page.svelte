<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { requestConfirmation } from "#lib/confirmation.ts";
    import { onMount } from "svelte";
    import { page } from "$app/state";
    import { appRoutes } from "#lib/routes.ts";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import { EmptyDescription } from "#lib/components/ui/empty/index.ts";
    import { Card as CardSurface } from "#lib/components/ui/card/index.ts";
    import { formatNumber } from "#lib/i18n/format.ts";
    import { formatDateTime } from "#lib/i18n/format.ts";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import Card from "#lib/components/Card.svelte";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import * as Tabs from "#lib/components/ui/tabs/index.ts";
    import * as DropdownMenu from "#lib/components/ui/dropdown-menu/index.ts";
    import { MoreHorizontal } from "@lucide/svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import MutationForm from "#lib/components/MutationForm.svelte";
    import Select from "#lib/components/Select.svelte";
    import Textarea from "#lib/components/Textarea.svelte";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import type { EscalationPolicy, EscalationPolicyStep, EscalationPreview, OnCallLayer, OnCallSchedule, OnCallShift, TeamWorkspace } from "./+page.server";
    interface Props { data: { data: TeamWorkspace; schedules: OnCallSchedule[]; policies: EscalationPolicy[]; policiesError: string | null }; }
    let { data }: Props = $props();
    let editOpen = $state(false);
    let inviteOpen = $state(false);
    let leaveOpen = $state(false);
    let deleteOpen = $state(false);
    let deleteConfirmation = $state("");
    let schedules = $state((() => structuredClone(data.schedules))());
    let selectedScheduleId = $state((() => data.schedules[0]?.id ?? "")());
    let upcomingShifts = $state<OnCallShift[]>([]);
    let shiftsLoading = $state(false);
    let previewError = $state("");
    let scheduleEditorOpen = $state(false);
    let editingScheduleId = $state<string | null>(null);
    let scheduleName = $state("");
    let scheduleTimezone = $state("Europe/Berlin");
    let scheduleLayers = $state<ScheduleLayerInput[]>([]);
    let scheduleError = $state("");
    let savingSchedule = $state(false);
    let overrideOpen = $state(false);
    let overrideUserId = $state("");
    let overrideStartsAt = $state(localDateTime(new Date()));
    let overrideEndsAt = $state(localDateTime(new Date(Date.now() + 2 * 60 * 60 * 1000)));
    let overrideError = $state("");
    let savingOverride = $state(false);
    let policies = $state((() => structuredClone(data.policies))());
    let policyOptionsError = $state((() => data.policiesError ?? "")());
    let policyEditorOpen = $state(false);
    let editingPolicyId = $state<string | null>(null);
    let policyName = $state("");
    let policyRepeatCount = $state(0);
    let policySteps = $state<EscalationStepInput[]>([]);
    let policyError = $state("");
    let savingPolicy = $state(false);
    let previewPolicyId = $state((() => data.policies[0]?.id ?? "")());
    let previewMinute = $state(60);
    let preview = $state<EscalationPreview | null>(null);
    let previewLoading = $state(false);
    let policyPreviewError = $state("");
    let teamActionError = $state("");
    const selectedSchedule = $derived(schedules.find((schedule) => schedule.id === selectedScheduleId) ?? null);
    const channelOptions = ["email", "slack", "telegram", "discord", "teams", "webhook", "mobile_push"].map((value) => ({ value, label: value.replaceAll("_", " ") }));
    const daysOfWeek = [
        { value: "1", label: "Monday" }, { value: "2", label: "Tuesday" }, { value: "3", label: "Wednesday" },
        { value: "4", label: "Thursday" }, { value: "5", label: "Friday" }, { value: "6", label: "Saturday" }, { value: "7", label: "Sunday" },
    ];

    interface ScheduleLayerInput {
        name: string;
        rotation_type: "daily" | "weekly" | "custom";
        rotation_days: number | null;
        handoff_time: string;
        start_date: string;
        weekdays: string[];
        starts_at: string;
        ends_at: string;
        participants: string[];
    }

    interface EscalationStepInput {
        delay_minutes: number;
        target_type: EscalationPolicyStep["target_type"];
        target_user_id: string;
        target_schedule_id: string;
        channel: string;
    }

    function text(value: string): string {
        return translate(value, page.data.locale, page.data.messages);
    }

    function localDateTime(value: Date): string {
        return new Date(value.getTime() - value.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
    }

    function emptyLayer(): ScheduleLayerInput {
        return { name: "Primary", rotation_type: "weekly", rotation_days: null, handoff_time: "09:00", start_date: new Date().toISOString().slice(0, 10), weekdays: [], starts_at: "", ends_at: "", participants: [] };
    }

    function emptyEscalationStep(): EscalationStepInput {
        return { delay_minutes: 5, target_type: "team_admins", target_user_id: "", target_schedule_id: "", channel: "email" };
    }

    function policyStepInput(step?: EscalationPolicyStep): EscalationStepInput {
        return step ? {
            delay_minutes: step.delay_minutes,
            target_type: step.target_type,
            target_user_id: step.target_user?.id ?? "",
            target_schedule_id: step.target_schedule?.id ?? "",
            channel: step.channel ?? "email",
        } : emptyEscalationStep();
    }

    function layerInput(layer?: OnCallLayer): ScheduleLayerInput {
        return layer ? {
            name: layer.name,
            rotation_type: layer.rotation_type,
            rotation_days: layer.rotation_days,
            handoff_time: layer.handoff_time,
            start_date: layer.start_date,
            weekdays: (layer.weekdays ?? []).map(String),
            starts_at: layer.starts_at ?? "",
            ends_at: layer.ends_at ?? "",
            participants: layer.participants.map((participant) => participant.id),
        } : emptyLayer();
    }

    function updateLayer(index: number, patch: Partial<ScheduleLayerInput>): void {
        scheduleLayers = scheduleLayers.map((layer, layerIndex) => layerIndex === index ? { ...layer, ...patch } : layer);
    }

    function openScheduleEditor(schedule?: OnCallSchedule): void {
        editingScheduleId = schedule?.id ?? null;
        scheduleName = schedule?.name ?? "";
        scheduleTimezone = schedule?.timezone ?? "Europe/Berlin";
        scheduleLayers = schedule?.layers.map(layerInput) ?? [emptyLayer()];
        scheduleError = "";
        scheduleEditorOpen = true;
    }

    async function refreshSchedules(): Promise<void> {
        try {
            const response = await requestFirstPartyApi<OnCallSchedule[]>(`/api/teams/${data.data.id}/on-call-schedules`);
            schedules = response.data;
            if (!schedules.some((schedule) => schedule.id === selectedScheduleId)) selectedScheduleId = schedules[0]?.id ?? "";
            if (selectedScheduleId) await loadShifts(selectedScheduleId);
        } catch {
            previewError = text("Shifts could not be refreshed. Reload the page to try again.");
        }
    }

    async function loadShifts(scheduleId: string): Promise<void> {
        upcomingShifts = [];
        previewError = "";
        if (!scheduleId) return;
        shiftsLoading = true;
        try {
            const response = await requestFirstPartyApi<OnCallShift[]>(`/api/teams/${data.data.id}/on-call-schedules/${scheduleId}/shifts?count=50`);
            const endOfPreview = Date.now() + 14 * 24 * 60 * 60 * 1000;
            upcomingShifts = response.data.filter((shift) => new Date(shift.starts_at).getTime() < endOfPreview);
        } catch {
            previewError = text("Upcoming shifts could not be loaded. Try again.");
        } finally {
            shiftsLoading = false;
        }
    }

    async function saveSchedule(event: SubmitEvent): Promise<void> {
        event.preventDefault();
        if (savingSchedule) return;
        savingSchedule = true;
        scheduleError = "";
        const layers = scheduleLayers.map((layer) => ({
            name: layer.name,
            rotation_type: layer.rotation_type,
            ...(layer.rotation_type === "custom" ? { rotation_days: Number(layer.rotation_days) } : {}),
            handoff_time: layer.handoff_time,
            start_date: layer.start_date,
            ...(layer.weekdays.length ? { weekdays: layer.weekdays.map(Number) } : {}),
            starts_at: layer.starts_at || null,
            ends_at: layer.ends_at || null,
            participants: layer.participants,
        }));
        const path = editingScheduleId
            ? `/api/teams/${data.data.id}/on-call-schedules/${editingScheduleId}`
            : `/api/teams/${data.data.id}/on-call-schedules`;

        try {
            const response = await requestFirstPartyApi<OnCallSchedule>(path, {
                method: editingScheduleId ? "PATCH" : "POST",
                body: JSON.stringify({ name: scheduleName, timezone: scheduleTimezone, layers }),
            });
            const saved = response.data;
            schedules = editingScheduleId
                ? schedules.map((schedule) => schedule.id === saved.id ? saved : schedule)
                : [...schedules, saved];
            selectedScheduleId = saved.id;
            scheduleEditorOpen = false;
            await loadShifts(saved.id);
        } catch (error) {
            scheduleError = error instanceof FirstPartyApiError ? error.message : text("The schedule could not be saved. Try again.");
        } finally {
            savingSchedule = false;
        }
    }

    function openOverride(): void {
        overrideUserId = data.data.members[0]?.user_id ?? "";
        overrideStartsAt = localDateTime(new Date());
        overrideEndsAt = localDateTime(new Date(Date.now() + 2 * 60 * 60 * 1000));
        overrideError = "";
        overrideOpen = true;
    }

    async function saveOverride(event: SubmitEvent): Promise<void> {
        event.preventDefault();
        if (!selectedSchedule || savingOverride) return;
        savingOverride = true;
        overrideError = "";
        try {
            await requestFirstPartyApi(`/api/teams/${data.data.id}/on-call-schedules/${selectedSchedule.id}/overrides`, {
                method: "POST",
                body: JSON.stringify({
                    user_id: overrideUserId,
                    starts_at: new Date(overrideStartsAt).toISOString(),
                    ends_at: new Date(overrideEndsAt).toISOString(),
                }),
            });
            overrideOpen = false;
            await refreshSchedules();
        } catch (error) {
            overrideError = error instanceof FirstPartyApiError ? error.message : text("The temporary takeover could not be saved. Try again.");
        } finally {
            savingOverride = false;
        }
    }

    function openPolicyEditor(policy?: EscalationPolicy): void {
        editingPolicyId = policy?.id ?? null;
        policyName = policy?.name ?? "";
        policyRepeatCount = policy?.repeat_count ?? 0;
        policySteps = policy?.steps.map(policyStepInput) ?? [emptyEscalationStep()];
        policyError = "";
        policyEditorOpen = true;
    }

    function updatePolicyStep(index: number, patch: Partial<EscalationStepInput>): void {
        policySteps = policySteps.map((step, stepIndex) => stepIndex === index ? { ...step, ...patch } : step);
    }

    async function runPolicyPreview(policyId = previewPolicyId): Promise<void> {
        if (!policyId || previewLoading) return;
        previewLoading = true;
        policyPreviewError = "";
        preview = null;
        try {
            const response = await requestFirstPartyApi<EscalationPreview>(`/api/teams/${data.data.id}/escalation-policies/${policyId}/preview`, {
                method: "POST",
                body: JSON.stringify({ minute: previewMinute }),
            });
            preview = response.data;
            previewPolicyId = policyId;
        } catch (error) {
            policyPreviewError = error instanceof FirstPartyApiError ? error.message : text("The preview could not be loaded. Try again.");
        } finally {
            previewLoading = false;
        }
    }

    async function savePolicy(event: SubmitEvent): Promise<void> {
        event.preventDefault();
        if (savingPolicy) return;
        savingPolicy = true;
        policyError = "";
        const path = editingPolicyId
            ? `/api/teams/${data.data.id}/escalation-policies/${editingPolicyId}`
            : `/api/teams/${data.data.id}/escalation-policies`;
        const steps = policySteps.map((step) => ({
            delay_minutes: Number(step.delay_minutes),
            target_type: step.target_type,
            ...(step.target_type === "user" ? { target_user_id: step.target_user_id } : {}),
            ...(step.target_type === "on_call" ? { target_schedule_id: step.target_schedule_id } : {}),
            ...(step.target_type === "team_channel" ? { channel: step.channel } : {}),
        }));

        try {
            const response = await requestFirstPartyApi<EscalationPolicy>(path, {
                method: editingPolicyId ? "PATCH" : "POST",
                body: JSON.stringify({ name: policyName, repeat_count: Number(policyRepeatCount), steps }),
            });
            const saved = response.data;
            policies = editingPolicyId
                ? policies.map((policy) => policy.id === saved.id ? saved : policy)
                : [...policies, saved];
            policyOptionsError = "";
            policyEditorOpen = false;
            previewPolicyId = saved.id;
            await runPolicyPreview(saved.id);
        } catch (error) {
            policyError = error instanceof FirstPartyApiError ? error.message : text("The escalation policy could not be saved. Try again.");
        } finally {
            savingPolicy = false;
        }
    }

    function reload(): void { window.location.reload(); }

    async function removeTeamEntry(endpoint: string, label: string): Promise<void> {
        if (!(await requestConfirmation({ title: text("Remove item?"), description: text("Remove :name? This cannot be undone."), confirmLabel: text("Remove"), replacements: { name: label } }))) return;
        teamActionError = "";

        try {
            await requestFirstPartyApi(endpoint, { method: "DELETE" });
            reload();
        } catch (error) {
            teamActionError = error instanceof FirstPartyApiError ? error.message : text("The request could not be completed. Please try again.");
        }
    }

    async function updateMemberRole(member: TeamWorkspace["members"][number]): Promise<void> {
        teamActionError = "";
        try {
            await requestFirstPartyApi(`/api/teams/${data.data.id}/members/${member.id}`, {
                method: "PATCH",
                body: JSON.stringify({ role: member.role === "admin" ? "member" : "admin" }),
            });
            reload();
        } catch (error) {
            teamActionError = error instanceof FirstPartyApiError ? error.message : text("The request could not be completed. Please try again.");
        }
    }

    onMount(() => { if (selectedScheduleId) void loadShifts(selectedScheduleId); });
</script>
<svelte:head><title>{data.data.name} | WebGuard</title></svelte:head>
<PageContainer width="wide">
 <PageHeader title={data.data.name} description={data.data.description ?? undefined} back={{ href: appRoutes.teams, label: text("Teams") }}>
     {#snippet details()}<p class="m-0 text-[13px] leading-5 text-wg-text-muted">{text(":count monitorings").replace(":count", formatNumber(data.data.monitoring_count))}</p>{/snippet}
     {#snippet actions()}
         {#if data.data.can_manage}<Button class="min-h-9" onclick={() => inviteOpen = true}>{text("Invite member")}</Button>{/if}<DropdownMenu.Root><DropdownMenu.Trigger class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-wg-border text-wg-text-muted hover:bg-wg-surface-muted focus-visible:ring-2 focus-visible:ring-wg-focus" aria-label={text("Team actions")} title={text("Team actions")}><MoreHorizontal class="size-4" aria-hidden="true" /></DropdownMenu.Trigger><DropdownMenu.Content variant="raised" class="w-48 p-1.5 text-wg-text" align="end" sideOffset={8} portalProps={{ to: "#localized-app" }}>{#if data.data.can_manage}<DropdownMenu.Item class="cursor-pointer px-3 py-2" onSelect={() => (editOpen = true)}>{text("Edit team")}</DropdownMenu.Item><DropdownMenu.Separator /><DropdownMenu.Item variant="destructive" class="cursor-pointer px-3 py-2" onSelect={() => (deleteOpen = true)}>{text("Delete team")}</DropdownMenu.Item><DropdownMenu.Separator />{/if}<DropdownMenu.Item variant="destructive" class="cursor-pointer px-3 py-2" onSelect={() => (leaveOpen = true)}>{text("Leave team")}</DropdownMenu.Item></DropdownMenu.Content></DropdownMenu.Root>
     {/snippet}
 </PageHeader>
 {#if teamActionError}<Alert.Root variant="destructive" class="mb-5" role="alert"><Alert.Description>{teamActionError}</Alert.Description></Alert.Root>{/if}
 <Tabs.Root value="members">
 <Tabs.List variant="line" class="mb-4 h-10! w-full justify-start gap-5 overflow-x-auto overflow-y-hidden border-b border-wg-border p-0" aria-label={text("Team workspace")}>
  {#each [["members", "Members"], ["on-call", "On-call schedules"], ["escalation", "Escalation policies"]] as [value, label]}<Tabs.Trigger {value} class="h-full flex-none rounded-none border-0 px-0.5 after:bg-wg-accent! after:bottom-0!">{text(label)}</Tabs.Trigger>{/each}
 </Tabs.List>
 <Tabs.Content value="members">
 <div class="grid min-w-0 gap-6"><Card class="min-w-0" title={text("Members")} description={text("Roles determine who can manage this team.")}><div class="divide-y divide-wg-border">{#each data.data.members as member (member.id)}<article class="flex min-w-0 items-center justify-between gap-3 py-4 first:pt-0 last:pb-0"><div class="min-w-0"><p class="font-semibold">{member.name}</p><p class="truncate text-sm text-wg-text-muted">{member.email}</p></div><div class="flex shrink-0 items-center gap-2"><Badge variant="neutral">{text(member.role === "admin" ? "Admin" : "Member")}</Badge>{#if data.data.can_manage}<DropdownMenu.Root><DropdownMenu.Trigger class="flex size-9 items-center justify-center rounded-lg border border-wg-border text-wg-text-muted hover:bg-wg-surface-muted focus-visible:ring-2 focus-visible:ring-wg-focus" aria-label={text("Actions for :name").replace(":name", member.name)} title={text("Actions for :name").replace(":name", member.name)}><MoreHorizontal class="size-4" aria-hidden="true" /></DropdownMenu.Trigger><DropdownMenu.Content variant="raised" class="w-48 p-1.5 text-wg-text" align="end" sideOffset={8} portalProps={{ to: "#localized-app" }}><DropdownMenu.Item class="cursor-pointer px-3 py-2" onSelect={() => void updateMemberRole(member)}>{text(member.role === "admin" ? "Make member" : "Make admin")}</DropdownMenu.Item><DropdownMenu.Separator /><DropdownMenu.Item variant="destructive" class="cursor-pointer px-3 py-2" onSelect={() => void removeTeamEntry(`/api/teams/${data.data.id}/members/${member.id}`, member.name)}>{text("Remove")}</DropdownMenu.Item></DropdownMenu.Content></DropdownMenu.Root>{/if}</div></article>{/each}</div></Card>
 {#if data.data.can_manage}<Card class="min-w-0" title={text("Pending invitations")} description={text("Invitation links remain valid for seven days.")}>{#if data.data.invitations.length === 0}<EmptyDescription class="text-sm text-wg-text-muted">{text("No pending invitations.")}</EmptyDescription>{:else}<div class="divide-y divide-wg-border">{#each data.data.invitations as invitation (invitation.id)}<div class="flex min-w-0 items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"><span class="min-w-0 truncate text-sm">{invitation.email} · {text(invitation.role === "admin" ? "Admin" : "Member")}</span><Button class="min-h-9" type="button" variant="quiet" aria-label={text("Revoke invitation for :email").replace(":email", invitation.email)} onclick={() => removeTeamEntry(`/api/teams/${data.data.id}/invitations/${invitation.id}`, text("the invitation for :email").replace(":email", invitation.email))}>{text("Revoke")}</Button></div>{/each}</div>{/if}</Card>{/if}</div>
 </Tabs.Content>
 <Tabs.Content value="on-call">
 <section class="grid gap-5" aria-labelledby="on-call-heading">
  <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
   <div><h2 id="on-call-heading" class="text-xl font-bold">On-call schedules</h2><p class="mt-1 text-sm text-wg-text-muted">Rotations, coverage gaps and the next two weeks for this team.</p></div>
   {#if data.data.can_manage}<Button variant="secondary" onclick={() => openScheduleEditor()}>Create schedule</Button>{/if}
  </div>
  {#if schedules.length === 0}
   <div class="rounded-xl border border-wg-border px-4 py-4"><h3 class="font-semibold">No on-call schedule</h3><p class="mt-1 text-sm text-wg-text-muted">Create a rotation so incidents can reach the right team member.</p>{#if !data.data.can_manage}<p class="mt-3 text-sm text-wg-text-muted">Ask a team administrator to create the first schedule.</p>{/if}</div>
  {:else}
   <div class="grid gap-4 lg:grid-cols-[minmax(15rem,0.7fr)_minmax(0,1.3fr)]">
    <Card title="Schedules" description="Select a schedule to inspect its upcoming shifts.">
     <div class="grid gap-2">
      {#each schedules as schedule (schedule.id)}
       <div class={`rounded-xl border p-3 ${schedule.id === selectedScheduleId ? "border-wg-accent bg-wg-surface-muted" : "border-wg-border"}`}>
        <div class="flex items-start justify-between gap-3">
         <button type="button" class="min-w-0 flex-1 text-left focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" aria-current={schedule.id === selectedScheduleId ? "true" : undefined} onclick={() => { selectedScheduleId = schedule.id; void loadShifts(schedule.id); }}>
          <span class="block truncate font-bold">{schedule.name}</span><span class="mt-1 block text-xs text-wg-text-muted">{schedule.timezone} · {formatNumber(schedule.layers.length)} {text("layers")}</span>
         </button>
         {#if data.data.can_manage}<Button variant="quiet" class="min-h-9 px-2" type="button" onclick={() => openScheduleEditor(schedule)}>Edit</Button>{/if}
        </div>
        {#if schedule.coverage_warning}
         <div class="mt-3 rounded-lg border border-wg-danger/40 bg-wg-danger/5 p-3 text-sm" role="status">
          <p class="font-semibold">Coverage needs review</p>
          {#if schedule.needs_review}<p class="mt-1 text-wg-text-muted">This schedule was changed and should be checked.</p>{/if}
          {#each schedule.coverage_gaps as gap (`${gap.starts_at}-${gap.ends_at}`)}<p class="mt-1 text-wg-text-muted">{formatDateTime(gap.starts_at, text("Not available"))} – {formatDateTime(gap.ends_at, text("Not available"))}</p>{/each}
         </div>
        {/if}
       </div>
      {/each}
     </div>
    </Card>
    {#if selectedSchedule}
     <Card title="Next 14 days" description={text("Upcoming shifts · :schedule").replace(":schedule", selectedSchedule.name)}>
      {#if selectedSchedule.can_manage}<div class="mb-4 flex justify-end"><Button variant="secondary" type="button" onclick={openOverride}>Temporary takeover</Button></div>{/if}
      {#if previewError}<p class="mb-3 text-sm text-wg-danger" role="alert">{previewError}</p>{/if}
      {#if shiftsLoading}<p class="text-sm text-wg-text-muted" role="status" aria-live="polite">{text("Loading")}</p>
      {:else if upcomingShifts.length === 0}<p class="text-sm text-wg-text-muted">No shifts are scheduled in the next 14 days.</p>
      {:else}<ol class="grid gap-2 p-0">{#each upcomingShifts as shift (`${shift.user_id}-${shift.starts_at}`)}<li class="flex flex-col gap-1 rounded-xl border border-wg-border p-3 sm:flex-row sm:items-center sm:justify-between"><span class="font-semibold">{shift.user_name}</span><span class="text-sm text-wg-text-muted">{formatDateTime(shift.starts_at, text("Not available"))} – {formatDateTime(shift.ends_at, text("Not available"))}</span></li>{/each}</ol>{/if}
     </Card>
    {/if}
   </div>
  {/if}
 </section>
 </Tabs.Content>
 <Tabs.Content value="escalation">
 <section class="grid gap-5" aria-labelledby="escalation-policy-heading">
  <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
   <div><h2 id="escalation-policy-heading" class="text-xl font-bold">Escalation policies</h2><p class="mt-1 text-sm text-wg-text-muted">Choose who is paged, in order, and preview the targets at a given minute.</p></div>
   {#if data.data.can_manage}<Button variant="secondary" onclick={() => openPolicyEditor()}>Create policy</Button>{/if}
  </div>
  {#if policyOptionsError}<Alert.Root variant="destructive" role="alert"><Alert.Description>{policyOptionsError}</Alert.Description></Alert.Root>{/if}
  {#if policies.length === 0}<div class="rounded-xl border border-wg-border px-4 py-4"><h3 class="font-semibold">No escalation policies</h3><p class="mt-1 text-sm text-wg-text-muted">Create a policy to define how incidents move from one target to the next.</p></div>
  {:else}
   <div class="grid gap-4 lg:grid-cols-[minmax(15rem,0.7fr)_minmax(0,1.3fr)]">
    <Card title="Policies" description="Steps run in order; delays are cumulative.">
     <div class="grid gap-2">{#each policies as policy (policy.id)}
      <article class={`rounded-xl border p-3 ${policy.id === previewPolicyId ? "border-wg-accent bg-wg-surface-muted" : "border-wg-border"}`}>
       <div class="flex items-start justify-between gap-3"><div class="min-w-0"><h3 class="truncate font-bold">{policy.name}</h3><p class="mt-1 text-xs text-wg-text-muted">{formatNumber(policy.steps.length)} {text("steps")} · {text("repeats :count times").replace(":count", formatNumber(policy.repeat_count))}</p></div>{#if data.data.can_manage}<Button variant="quiet" class="min-h-9 px-2" type="button" onclick={() => openPolicyEditor(policy)}>Edit</Button>{/if}</div>
       <ol class="mt-3 grid gap-1 pl-5 text-sm text-wg-text-muted">{#each policy.steps as step, index (`${step.id ?? policy.id}-${index}`)}<li>{formatNumber(index + 1)}. {formatNumber(step.delay_minutes)} min · {step.target_type === "user" ? step.target_user?.name ?? text("Team member") : step.target_type === "on_call" ? step.target_schedule?.name ?? text("On-call schedule") : step.target_type === "team_admins" ? text("Team administrators") : `${text("Team channel")}: ${step.channel ?? ""}`}</li>{/each}</ol>
      </article>
     {/each}</div>
    </Card>
    <Card title="Dry-run preview" description="See which targets would be paged by a selected minute.">
     <form class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_10rem_auto] sm:items-end" onsubmit={(event) => { event.preventDefault(); void runPolicyPreview(); }}>
      <Field label="Escalation policy" required><Select options={policies.map((policy) => ({ value: policy.id, label: policy.name }))} bind:value={previewPolicyId} placeholder="Select a policy" required /></Field>
      <Field label="At minute" required><Input type="number" min={0} max={10080} bind:value={previewMinute} required /></Field>
      <Button type="submit" loading={previewLoading}>Preview</Button>
     </form>
     {#if policyPreviewError}<p class="mt-4 text-sm text-wg-danger" role="alert">{policyPreviewError}</p>{/if}
     {#if preview}
      {#if preview.pages.length === 0}<p class="mt-4 text-sm text-wg-text-muted">No one would be paged by minute {formatNumber(preview.minute)}.</p>
      {:else}<ol class="mt-4 grid gap-2 p-0">{#each preview.pages as pageResult (`${pageResult.step}-${pageResult.minute}`)}<li class="rounded-xl border border-wg-border p-3"><p class="font-semibold">{text("Minute :minute · Step :step").replace(":minute", formatNumber(pageResult.minute)).replace(":step", formatNumber(pageResult.step))} · {pageResult.target_type === "on_call" ? text("On-call schedule") : pageResult.target_type === "user" ? text("Team member") : pageResult.target_type === "team_admins" ? text("Team administrators") : text("Team channel")}</p>{#if pageResult.channel}<p class="mt-1 text-sm text-wg-text-muted">{text("Channel")}: {pageResult.channel}</p>{/if}{#if pageResult.users.length > 0}<p class="mt-1 text-sm text-wg-text-muted">{pageResult.users.map((user) => user.name).join(", ")}</p>{:else}<p class="mt-1 text-sm text-wg-text-muted">No recipients resolved.</p>{/if}{#if pageResult.fallback}<p class="mt-1 text-sm font-medium text-wg-danger">Team administrator fallback would be used.</p>{/if}</li>{/each}</ol>{/if}
     {/if}
    </Card>
   </div>
  {/if}
 </section>
 </Tabs.Content>
 </Tabs.Root>
</PageContainer>
<Dialog bind:open={scheduleEditorOpen} title={text(editingScheduleId ? "Edit on-call schedule" : "Create on-call schedule")} description={text("Set the rotation, handoff and team members for this schedule.")} size="wide">
 <form class="grid gap-5" onsubmit={saveSchedule} aria-busy={savingSchedule}>
  <div class="grid gap-4 sm:grid-cols-2"><Field label={text("Schedule name")} required><Input bind:value={scheduleName} required maxlength={120} /></Field><Field label={text("Timezone")} hint={text("Use an IANA timezone such as Europe/Berlin.")} required><Input bind:value={scheduleTimezone} required placeholder="Europe/Berlin" /></Field></div>
  {#each scheduleLayers as layer, index (index)}
    <fieldset class="grid gap-4 rounded-xl border border-wg-border p-4">
    <legend class="text-sm font-bold">{text("Layer :number").replace(":number", String(index + 1))}</legend>
    <div class="flex items-center justify-end gap-3">{#if scheduleLayers.length > 1}<Button variant="quiet" type="button" onclick={() => scheduleLayers = scheduleLayers.filter((_, layerIndex) => layerIndex !== index)}>{text("Remove layer")}</Button>{/if}</div>
    <div class="grid gap-4 sm:grid-cols-2"><Field label={text("Layer name")} required><Input value={layer.name} oninput={(event) => updateLayer(index, { name: event.currentTarget.value })} required maxlength={120} /></Field><Field label={text("Rotation")} required><Select value={layer.rotation_type} onchange={(event) => updateLayer(index, { rotation_type: event.currentTarget.value as ScheduleLayerInput["rotation_type"] })}><option value="daily">{text("Daily")}</option><option value="weekly">{text("Weekly")}</option><option value="custom">{text("Custom days")}</option></Select></Field></div>
    {#if layer.rotation_type === "custom"}<Field label={text("Rotation length in days")} required><Input type="number" min={1} max={365} value={layer.rotation_days ?? 7} oninput={(event) => updateLayer(index, { rotation_days: Number(event.currentTarget.value) })} required /></Field>{/if}
    <div class="grid gap-4 sm:grid-cols-2"><Field label={text("Handoff time")} required><Input type="time" value={layer.handoff_time} oninput={(event) => updateLayer(index, { handoff_time: event.currentTarget.value })} required /></Field><Field label={text("Rotation starts")} required><Input type="date" value={layer.start_date} oninput={(event) => updateLayer(index, { start_date: event.currentTarget.value })} required /></Field></div>
    <Field label={text("Active weekdays")} hint={text("Leave empty to cover every day.")}><Select options={daysOfWeek} multiple bind:value={layer.weekdays} placeholder={text("Every day")} /></Field>
    <div class="grid gap-4 sm:grid-cols-2"><Field label={text("Daily window starts")}><Input type="time" value={layer.starts_at} oninput={(event) => updateLayer(index, { starts_at: event.currentTarget.value })} /></Field><Field label={text("Daily window ends")}><Input type="time" value={layer.ends_at} oninput={(event) => updateLayer(index, { ends_at: event.currentTarget.value })} /></Field></div>
    <Field label={text("Participants")} hint={text("Participants rotate in the selected order.")} required><Select options={data.data.members.map((member) => ({ value: member.user_id, label: member.name }))} multiple searchable bind:value={layer.participants} placeholder={text("Select team members")} searchPlaceholder={text("Search team members")} noOptionsLabel={text("No team members available.")} noResultsLabel={text("No matching members found.")} /></Field>
   </fieldset>
  {/each}
  <Button variant="secondary" type="button" onclick={() => scheduleLayers = [...scheduleLayers, { ...emptyLayer(), name: `Layer ${scheduleLayers.length + 1}` }]}>{text("Add layer")}</Button>
  {#if scheduleError}<p class="text-sm text-wg-danger" role="alert">{scheduleError}</p>{/if}
  <div class="flex justify-end gap-3"><Button variant="secondary" type="button" onclick={() => scheduleEditorOpen = false}>{text("Cancel")}</Button><Button type="submit" loading={savingSchedule}>{text(editingScheduleId ? "Save schedule" : "Create schedule")}</Button></div>
 </form>
</Dialog>
<Dialog bind:open={overrideOpen} title={text("Temporary takeover")} description={text("Assign the selected team member to cover this time window.")}>
 <form class="grid gap-4" onsubmit={saveOverride} aria-busy={savingOverride}>
  <Field label={text("Team member")} required><Select options={data.data.members.map((member) => ({ value: member.user_id, label: member.name }))} bind:value={overrideUserId} placeholder={text("Select a team member")} required /></Field>
  <Field label={text("Starts at")} required><Input type="datetime-local" bind:value={overrideStartsAt} required /></Field>
  <Field label={text("Ends at")} required><Input type="datetime-local" bind:value={overrideEndsAt} required /></Field>
  {#if overrideError}<p class="text-sm text-wg-danger" role="alert">{overrideError}</p>{/if}
  <div class="flex justify-end gap-3"><Button variant="secondary" type="button" onclick={() => overrideOpen = false}>{text("Cancel")}</Button><Button type="submit" loading={savingOverride}>{text("Assign temporary coverage")}</Button></div>
 </form>
</Dialog>
<Dialog bind:open={policyEditorOpen} title={text(editingPolicyId ? "Edit escalation policy" : "Create escalation policy")} description={text("Set the ordered targets, delays and repeat count.")} size="wide">
 <form class="grid gap-5" onsubmit={savePolicy} aria-busy={savingPolicy}>
  <div class="grid gap-4 sm:grid-cols-2"><Field label={text("Policy name")} required><Input bind:value={policyName} required maxlength={120} /></Field><Field label={text("Repeat count")} hint={text("The steps run once, then repeat this many times.")} required><Input type="number" min={0} max={100} bind:value={policyRepeatCount} required /></Field></div>
  {#each policySteps as step, index (`policy-step-${index}`)}
   <fieldset class="grid gap-4 rounded-xl border border-wg-border p-4">
    <legend class="text-sm font-bold">{text("Step :number").replace(":number", String(index + 1))}</legend>
    <div class="flex items-center justify-end gap-3">{#if policySteps.length > 1}<Button variant="quiet" type="button" onclick={() => policySteps = policySteps.filter((_, stepIndex) => stepIndex !== index)}>{text("Remove step")}</Button>{/if}</div>
    <div class="grid gap-4 sm:grid-cols-2"><Field label={text("Delay in minutes")} required><Input type="number" min={0} max={10080} value={step.delay_minutes} oninput={(event) => updatePolicyStep(index, { delay_minutes: Number(event.currentTarget.value) })} required /></Field><Field label={text("Target type")} required><Select value={step.target_type} onchange={(event) => updatePolicyStep(index, { target_type: event.currentTarget.value as EscalationStepInput["target_type"] })}><option value="on_call">{text("On-call schedule")}</option><option value="user">{text("Team member")}</option><option value="team_admins">{text("Team administrators")}</option><option value="team_channel">{text("Team channel")}</option></Select></Field></div>
    {#if step.target_type === "user"}<Field label={text("Team member")} required><Select options={data.data.members.map((member) => ({ value: member.user_id, label: member.name }))} bind:value={step.target_user_id} placeholder={text("Select a team member")} required /></Field>
    {:else if step.target_type === "on_call"}<Field label={text("On-call schedule")} required><Select options={schedules.map((schedule) => ({ value: schedule.id, label: schedule.name }))} bind:value={step.target_schedule_id} placeholder={text("Select a schedule")} required /></Field>
    {:else if step.target_type === "team_channel"}<Field label={text("Notification channel")} required><Select options={channelOptions} bind:value={step.channel} required /></Field>{/if}
   </fieldset>
  {/each}
  <Button variant="secondary" type="button" onclick={() => policySteps = [...policySteps, emptyEscalationStep()]}>{text("Add step")}</Button>
  {#if policyError}<p class="text-sm text-wg-danger" role="alert">{policyError}</p>{/if}
  <div class="flex justify-end gap-3"><Button variant="secondary" type="button" onclick={() => policyEditorOpen = false}>{text("Cancel")}</Button><Button type="submit" loading={savingPolicy}>{text(editingPolicyId ? "Save policy" : "Create policy")}</Button></div>
 </form>
</Dialog>
<Dialog bind:open={editOpen} title={text("Edit team")} description={text("Update the information shown to all team members.")}><MutationForm action={`/api/teams/${data.data.id}`} method="PATCH" submitLabel={text("Save team")} successMessage={text("Team updated.")} onSuccess={reload}><Field label={text("Name")} required><Input name="name" value={data.data.name} /></Field><Field label={text("Description")}><Textarea class="min-h-28" name="description" value={data.data.description ?? ""} /></Field></MutationForm></Dialog>
<Dialog bind:open={inviteOpen} title={text("Invite member")} description={text("The recipient receives a signed email invitation.")}><MutationForm action={`/api/teams/${data.data.id}/invitations`} submitLabel={text("Send invitation")} successMessage={text("Invitation sent.")} onSuccess={reload}><Field label={text("Email")} required><Input name="email" type="email" /></Field><Field label={text("Role")}><Select name="role"><option value="member">{text("Member")}</option><option value="admin">{text("Admin")}</option></Select></Field></MutationForm></Dialog>
<Dialog bind:open={leaveOpen} title={text("Leave team")} description={text("You will lose access to team monitorings.")}><MutationForm action={`/api/teams/${data.data.id}/leave`} method="DELETE" submitLabel={text("Leave team")} onSuccess={() => window.location.assign("/teams")} /></Dialog>
<Dialog bind:open={deleteOpen} title={text("Delete team")} description={text("This cannot be undone. The team, its memberships and invitations, and all :count team monitorings with their data will be permanently deleted. Monitoring groups and status pages remain, but will no longer include these monitorings.").replace(":count", formatNumber(data.data.monitoring_count))}><MutationForm action={`/api/teams/${data.data.id}`} method="DELETE" submitLabel={text("Permanently delete team")} submitAsJson submitDisabled={deleteConfirmation !== data.data.name} successMessage={text("Team deleted.")} onSuccess={() => window.location.assign("/teams")}><Field label={text("Type :name to confirm").replace(":name", data.data.name)} required><Input name="confirmation" bind:value={deleteConfirmation} autocomplete="off" required /></Field></MutationForm></Dialog>
