<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { Button } from "#lib/components/ui/button/index.ts";
    import { page } from "$app/state";
    import { appRoutes } from "#lib/routes.ts";
</script>

<svelte:head>
    <title>Unable to load | WebGuard</title>
</svelte:head>

<PageContainer width="narrow">
    <PageHeader title="Unable to load this page" description={`${page.status} · ${page.error?.message ?? "Please try again in a moment."}`}>
        {#snippet actions()}<Button class="min-h-9 w-fit" href={appRoutes.dashboard}>Return to dashboard</Button>{/snippet}
    </PageHeader>
</PageContainer>
