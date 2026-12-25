<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { Button as ActionLink } from "#lib/components/ui/button/index.ts";
    import { formatNumber } from "#lib/i18n/format.ts";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import Button from "#lib/components/Button.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import MutationForm from "#lib/components/MutationForm.svelte";
    import Textarea from "#lib/components/Textarea.svelte";

    interface TeamSummary { id: string; name: string; description: string | null; member_count: number; monitoring_count: number; role: "admin" | "member"; }
    interface Props { data: { data: { teams: TeamSummary[] } }; }
    let { data }: Props = $props();
    const teams = $derived(data.data.teams);
    let createOpen = $state(false);

    function refreshTeams(): void { window.location.reload(); }
</script>

<svelte:head><title>Teams | WebGuard</title></svelte:head>
<PageContainer width="wide">
    <PageHeader title="Teams" description="Manage the monitorings and members you collaborate with.">
        {#snippet actions()}<Button class="min-h-9 w-full sm:w-auto" onclick={() => (createOpen = true)}>Create team</Button>{/snippet}
    </PageHeader>
    {#if teams.length === 0}
        <EmptyState title="No teams yet" description="Create a team to share monitoring ownership and collaborate with colleagues." />
    {:else}
        <section class="overflow-visible rounded-xl border border-wg-border" aria-label="Teams">
            {#each teams as team (team.id)}
                <article class="grid gap-3 border-b border-wg-border px-4 py-4 last:border-b-0 sm:grid-cols-[minmax(0,1.8fr)_7rem_8rem_7rem_auto] sm:items-center sm:gap-4">
                    <div class="min-w-0"><a class="font-semibold text-wg-text underline-offset-4 hover:underline" href={`/teams/${team.id}`}>{team.name}</a><p class="mt-1 truncate text-sm text-wg-text-muted">{team.description ?? "No description provided."}</p></div>
                    <div class="flex items-center justify-between gap-2 sm:justify-start"><span class="text-sm text-wg-text-muted sm:hidden">Role</span><StatusBadge tone="neutral" label={team.role === "admin" ? "Admin" : "Member"} /></div>
                    <p class="m-0 flex justify-between text-sm tabular-nums sm:justify-end"><span class="sm:hidden text-wg-text-muted">Members</span>{formatNumber(team.member_count)}</p>
                    <p class="m-0 flex justify-between text-sm tabular-nums sm:justify-end"><span class="sm:hidden text-wg-text-muted">Monitorings</span>{formatNumber(team.monitoring_count)}</p>
                    <ActionLink variant="link" class="min-h-9 justify-self-start border-0 p-0 font-semibold sm:justify-self-end" href={`/teams/${team.id}`}>Open workspace</ActionLink>
                </article>
            {/each}
        </section>
    {/if}
</PageContainer>
<Dialog bind:open={createOpen} title="Create team" description="You will become this team's first administrator.">
    <MutationForm action="/api/teams" submitLabel="Create team" successMessage="Team created. Refreshing…" onSuccess={refreshTeams}>
        <Field label="Name" required><Input name="name" autocomplete="organization" /></Field>
        <Field label="Description"><Textarea name="description" rows={3} /></Field>
    </MutationForm>
</Dialog>
