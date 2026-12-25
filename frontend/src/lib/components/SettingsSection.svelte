<script lang="ts">
    import type { Snippet } from "svelte";

    interface Props {
        id: string;
        title: string;
        description: string;
        actions?: Snippet;
        children?: Snippet;
    }

    let { id, title, description, actions, children }: Props = $props();
</script>

<section id={id} class="grid scroll-mt-28 gap-3 border-0 border-t border-wg-border bg-transparent py-5 first:border-t-0 sm:grid-cols-[14rem_minmax(0,1fr)] sm:gap-6">
    <header class="min-w-0 sm:pt-1">
        <h2 class="m-0 break-words text-base font-semibold text-wg-text [hyphens:auto]">{title}</h2>
        <p class="mt-1 mb-0 text-sm leading-5 text-wg-text-muted">{description}</p>
        {#if actions}<div class="mt-3 sm:hidden">{@render actions()}</div>{/if}
    </header>
    <div class="min-w-0">
        {#if actions}<div class="mb-4 hidden justify-end sm:flex">{@render actions()}</div>{/if}
        {@render children?.()}
    </div>
</section>
