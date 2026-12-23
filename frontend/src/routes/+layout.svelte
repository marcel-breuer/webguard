<script lang="ts">
    import "../app.css";
    import { afterNavigate } from "$app/navigation";
    import { localize } from "#lib/i18n/localize.ts";
    import type { TranslationMessages } from "#lib/i18n/localize.ts";

    interface Props {
        data: {
            locale: string;
            messages: TranslationMessages;
        };
        children: import("svelte").Snippet;
    }

    let { data, children }: Props = $props();
    let announcement = $state("");

    afterNavigate(({ from, to }) => {
        if (!from || from.url.pathname === to?.url.pathname) return;
        announcement = "";
        requestAnimationFrame(() => {
            const main = document.querySelector<HTMLElement>("main#main-content");
            const title = document.title;
            main?.focus({ preventScroll: true });
            announcement = title;
        });
    });

</script>

<svelte:head>
    <link rel="icon" type="image/png" sizes="32x32" href="/brand/favicon-32.png" />
    <link rel="icon" type="image/png" sizes="192x192" href="/brand/icon-192.png" />
    <link rel="apple-touch-icon" sizes="180x180" href="/brand/apple-touch-icon.png" />
    <link rel="manifest" href="/manifest.webmanifest" />
    <meta name="theme-color" content="#6b21a8" />
</svelte:head>

<div id="localized-app" use:localize={{ locale: data.locale, messages: data.messages }}>
    <a href="#main-content" class="sr-only fixed top-3 left-3 z-[60] rounded-md bg-wg-surface px-4 py-2 font-semibold text-wg-text shadow-lg focus:not-sr-only focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus">Skip to main content</a>
    <p class="sr-only" aria-live="polite" aria-atomic="true">{announcement}</p>
    {@render children()}
</div>
