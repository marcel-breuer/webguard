<script lang="ts">
    import { Button } from "#lib/components/ui/button/index.ts";
    import * as Card from "#lib/components/ui/card/index.ts";
    import type { Snippet } from "svelte";
    import AppearanceSelector from "#lib/components/AppearanceSelector.svelte";
    import LocaleSelector from "#lib/components/LocaleSelector.svelte";

    interface Props {
        title: string;
        description: string;
        initialLocale?: string;
        showPreferences?: boolean;
        children?: Snippet;
    }

    let { title, description, initialLocale = "en", showPreferences = false, children }: Props = $props();
    let appearanceOpen = $state(false);
    let localeOpen = $state(false);
</script>

<Button href="#main-content" class="sr-only fixed top-3 left-3 z-[60] min-h-0 border-0 px-4 py-2 font-bold tracking-normal no-underline shadow-none focus:not-sr-only">Skip to main content</Button>
<main id="main-content" tabindex="-1" class="mx-auto flex min-h-screen outline-none w-[min(36rem,calc(100%_-_2rem))] items-center py-8 sm:py-12">
    <Card.Root as="section" variant="overlay" class="w-full">
        <Card.Content class="p-6 sm:p-10">
            <div class="flex items-center justify-between gap-4">
                <a class="inline-flex items-center gap-3 text-wg-text no-underline" href="/login" aria-label="WebGuard login">
                    <img class="size-10 rounded-xl bg-white object-contain p-0.5" src="/brand/webguard-logo.png" alt="" />
                    <span class="font-semibold">WebGuard</span>
                </a>
                {#if showPreferences}
                    <div class="flex shrink-0 gap-2" aria-label="Page preferences">
                        <AppearanceSelector endpoint={null} bind:open={appearanceOpen} onOpen={() => (localeOpen = false)} menuAlign="right" menuPlacement="below" variant="surface" />
                        <LocaleSelector initialLocale={initialLocale} endpoint={null} bind:open={localeOpen} onOpen={() => (appearanceOpen = false)} menuAlign="right" menuPlacement="below" variant="surface" />
                    </div>
                {/if}
            </div>
            <header class="mt-8">
                <h1 class="text-3xl leading-tight font-semibold sm:text-4xl">{title}</h1>
                <p class="mt-3 text-sm leading-6 text-wg-text-muted">{description}</p>
            </header>
            <div class="mt-8">{@render children?.()}</div>
        </Card.Content>
    </Card.Root>
</main>
