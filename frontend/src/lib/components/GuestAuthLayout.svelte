<script lang="ts">
    import type { Snippet } from "svelte";
    import AppearanceSelector from "#lib/components/AppearanceSelector.svelte";
    import AuthSignalMap from "#lib/components/AuthSignalMap.svelte";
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

<main id="main-content" tabindex="-1" class="grid min-h-screen grid-cols-1 items-center px-4 py-4 outline-none lg:min-h-svh lg:grid-cols-[minmax(0,400px)_minmax(0,1fr)] lg:gap-8 lg:pl-10 lg:pr-4">
    <section class="mx-auto flex w-full max-w-[400px] flex-col justify-center py-4 lg:mx-0 lg:py-8">
        <div class="flex items-center justify-between gap-4">
            <a class="inline-flex min-h-11 items-center gap-3 text-wg-text no-underline" href="/login" aria-label="WebGuard login">
                <img class="size-10 rounded-xl bg-white object-contain p-0.5" src="/brand/webguard-logo-128.webp" alt="" />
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
            <h1 class="text-[2rem] leading-tight font-semibold">{title}</h1>
            <p class="mt-3 text-sm leading-6 text-wg-text-muted">{description}</p>
        </header>
        <div class="mt-8">{@render children?.()}</div>
    </section>

    <aside class="wg-panel auth-stage hidden min-h-[calc(100svh-2rem)] overflow-hidden rounded-[28px] border border-wg-border p-8 lg:flex lg:items-center lg:justify-center xl:p-10" aria-hidden="true">
        <AuthSignalMap />
    </aside>
</main>
