<script lang="ts">
    import NavIcon from "#lib/components/NavIcon.svelte";
    import type { Snippet } from "svelte";

    interface BackLink {
        href: string;
        label: string;
    }

    interface Props {
        title: string;
        description?: string;
        back?: BackLink;
        meta?: Snippet;
        details?: Snippet;
        actions?: Snippet;
        stackActionsBelowXl?: boolean;
    }

    let { title, description, back, meta, details, actions, stackActionsBelowXl = false }: Props = $props();
</script>

<header class="page-header mb-6 grid gap-3">
    {#if back}
        <a class="inline-flex min-h-5 w-fit items-center gap-1 text-xs font-medium text-wg-text-muted no-underline hover:text-wg-text hover:underline" href={back.href}>
            <NavIcon name="arrow-left" size={14} />{back.label}
        </a>
    {/if}
    <div class={`flex min-w-0 flex-col items-start justify-between gap-3 ${stackActionsBelowXl ? "xl:flex-row xl:items-center xl:gap-4" : "sm:flex-row sm:items-center sm:gap-4"}`}>
        <div class="w-full min-w-0 flex-1">
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <h1 class="m-0 min-w-0 break-words hyphens-auto [overflow-wrap:anywhere] text-[1.75rem] leading-[1.15] font-semibold tracking-[-0.025em] sm:text-[2rem]">{title}</h1>
                {@render meta?.()}
            </div>
            {#if description}<p class="mt-2 break-words text-[0.9375rem] leading-6 text-wg-text-muted">{description}</p>{/if}
            {@render details?.()}
        </div>
        {#if actions}
            <div class={`flex w-full shrink-0 empty:hidden flex-col gap-2 ${stackActionsBelowXl ? "xl:w-auto xl:flex-row xl:items-center" : "sm:w-auto sm:flex-row sm:items-center"}`}>{@render actions()}</div>
        {/if}
    </div>
</header>
