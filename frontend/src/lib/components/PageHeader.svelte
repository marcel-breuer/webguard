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
    }

    let { title, description, back, meta, details, actions }: Props = $props();
</script>

<header class="page-header mb-5 grid gap-2">
    {#if back}
        <a class="inline-flex min-h-5 w-fit items-center gap-1 text-xs font-medium text-wg-text-muted no-underline hover:text-wg-text hover:underline" href={back.href}>
            <NavIcon name="arrow-left" size={14} />{back.label}
        </a>
    {/if}
    <div class="flex min-w-0 flex-col items-start justify-between gap-3 sm:flex-row sm:items-center sm:gap-4">
        <div class="min-w-0 flex-1">
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <h1 class="m-0 min-w-0 break-words text-[1.375rem] leading-7 font-semibold">{title}</h1>
                {@render meta?.()}
            </div>
            {#if description}<p class="mt-1 break-words text-[13px] leading-5 text-wg-text-muted">{description}</p>{/if}
            {@render details?.()}
        </div>
        {#if actions}
            <div class="flex w-full shrink-0 empty:hidden flex-col gap-2 sm:w-auto sm:flex-row sm:items-center">{@render actions()}</div>
        {/if}
    </div>
</header>
