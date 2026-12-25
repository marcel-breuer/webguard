<script lang="ts">
    import * as Card from "#lib/components/ui/card/index.ts";
</script>

<svelte:head>
    <title>Confirming subscription | WebGuard Status</title>
</svelte:head>

<main class="mx-auto flex min-h-screen w-[min(30rem,calc(100%_-_2rem))] items-center py-8 sm:py-12">
    <Card.Root as="section" class="w-full">
        <Card.Content class="p-6 sm:p-8">
            <a class="inline-flex items-center gap-3 text-wg-text no-underline" href="/" aria-label="WebGuard"><img class="size-10 rounded-xl bg-white object-contain p-0.5" src="/brand/webguard-logo-128.webp" alt="" /><span class="font-semibold">WebGuard</span></a>
            <h1 class="mt-8 text-3xl font-semibold leading-tight">Confirming your subscription</h1>
            <p class="mt-3 text-sm leading-6 text-wg-text-muted" role="status" aria-live="polite">Your confirmation is being processed.</p>
        </Card.Content>
    </Card.Root>
</main>
