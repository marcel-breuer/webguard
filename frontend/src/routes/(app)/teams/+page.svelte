<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { page } from "$app/state";
    import { translate } from "#lib/i18n/localize.ts";
    import { formatNumber } from "#lib/i18n/format.ts";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import Button from "#lib/components/Button.svelte";
    import { ChevronRight } from "@lucide/svelte";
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

    function text(value: string): string { return translate(value, page.data.locale, page.data.messages); }

    function refreshTeams(): void { window.location.reload(); }
</script>

<svelte:head><title>{text("Teams")} | WebGuard</title></svelte:head>
<PageContainer width="wide">
    <PageHeader title={text("Teams")} description={text("Manage the monitorings and members you collaborate with.")}>
        {#snippet actions()}<Button class="min-h-9 w-full sm:w-auto" onclick={() => (createOpen = true)}>{text("Create team")}</Button>{/snippet}
    </PageHeader>
    {#if teams.length === 0}
        <EmptyState title={text("No teams yet")} description={text("Create a team to share monitoring ownership and collaborate with colleagues.")} />
    {:else}
        <section class="overflow-visible rounded-xl border border-wg-border" aria-label={text("Teams")}>
            <div class="hidden grid-cols-[minmax(0,1.8fr)_7rem_8rem_8rem_2.25rem] gap-4 border-b border-wg-border px-4 py-3 text-xs text-wg-text-muted sm:grid"><span>{text("Team")}</span><span>{text("Role")}</span><span class="text-right">{text("Members")}</span><span class="text-right">{text("Monitorings")}</span><span></span></div>
            {#each teams as team (team.id)}
                <article class="grid grid-cols-[minmax(0,1fr)_2.25rem] gap-x-3 gap-y-2 border-b border-wg-border px-4 py-3 last:border-b-0 sm:grid-cols-[minmax(0,1.8fr)_7rem_8rem_8rem_2.25rem] sm:items-center sm:gap-4 sm:py-4">
                    <div class="min-w-0"><a class="font-semibold text-wg-text underline-offset-4 hover:underline" href={`/teams/${team.id}`}>{team.name}</a><p class="mt-1 truncate text-sm text-wg-text-muted">{team.description ?? text("No description provided.")}</p></div>
                    <a class="col-start-2 row-start-1 flex size-9 items-center justify-center rounded-lg text-wg-text-muted hover:bg-wg-surface-muted focus-visible:ring-2 focus-visible:ring-wg-focus sm:col-start-5" href={`/teams/${team.id}`} aria-label={text("Open :team").replace(":team", team.name)}><ChevronRight class="size-4" aria-hidden="true" /></a>
                    <div class="col-span-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-wg-text-muted sm:contents"><Badge variant="neutral">{text(team.role === "admin" ? "Admin" : "Member")}</Badge><span class="tabular-nums sm:text-right"><span class="sm:hidden">{text("Members")}:{" "}</span>{formatNumber(team.member_count)}</span><span class="tabular-nums sm:text-right"><span class="sm:hidden">{text("Monitorings")}:{" "}</span>{formatNumber(team.monitoring_count)}</span></div>
                </article>
            {/each}
        </section>
    {/if}
</PageContainer>
<Dialog bind:open={createOpen} title={text("Create team")} description={text("You will become this team's first administrator.")}>
    <MutationForm action="/api/teams" submitLabel={text("Create team")} successMessage={text("Team created. Refreshing…")} onSuccess={refreshTeams}>
        <Field label={text("Name")} required><Input name="name" autocomplete="organization" /></Field>
        <Field label={text("Description")}><Textarea name="description" rows={3} /></Field>
    </MutationForm>
</Dialog>
