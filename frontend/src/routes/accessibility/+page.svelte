<script lang="ts">
    import { translate, type TranslationMessages } from "#lib/i18n/localize.ts";

    interface Props {
        data: { locale: string; messages: TranslationMessages; imprintUrl: string };
    }

    let { data }: Props = $props();
    const text = (value: string) => translate(value, data.locale, data.messages);
</script>

<svelte:head>
    <title>{text("Accessibility statement")} | WebGuard</title>
    <meta name="description" content={text("Accessibility statement for WebGuard.")} />
</svelte:head>

<main id="main-content" tabindex="-1" class="mx-auto min-h-screen w-full max-w-3xl px-4 py-10 sm:px-6 sm:py-16">
    <a class="text-wg-link underline underline-offset-4" href="/">{text("Back to WebGuard")}</a>
    <h1 class="mt-8 text-3xl font-bold tracking-tight sm:text-4xl">{text("Accessibility statement")}</h1>
    <p class="mt-5 leading-7 text-wg-text-muted">{text("WebGuard aims to make its website accessible and is working toward conformance with WCAG 2.2 Level AA.")}</p>
    <h2 class="mt-8 text-xl font-bold">{text("Known limitations")}</h2>
    <p class="mt-3 leading-7 text-wg-text-muted">{text("Some pages and content may not yet fully meet this target. We are reviewing them and improving accessibility over time.")}</p>
    <p class="mt-3 leading-7 text-wg-text-muted">{text("Automated axe checks cover the main routes and remaining findings are tracked in a baseline, but this statement does not yet include a completed VoiceOver screen reader review.")}</p>
    <h2 class="mt-8 text-xl font-bold">{text("Contact us about accessibility")}</h2>
    <p class="mt-3 leading-7 text-wg-text-muted">{text("To report an accessibility issue or request information in an accessible format, contact us using the details in our imprint.")}</p>
    <p class="mt-3"><a class="text-wg-link underline underline-offset-4" href={data.imprintUrl}>{text("Imprint and contact details")}</a></p>
</main>
