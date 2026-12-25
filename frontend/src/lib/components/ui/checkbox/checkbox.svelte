<script lang="ts">
    import CheckIcon from "@lucide/svelte/icons/check";
    import MinusIcon from "@lucide/svelte/icons/minus";
    import { cn, type WithElementRef } from "#lib/utils.ts";
    import type { HTMLInputAttributes } from "svelte/elements";

    let {
        ref = $bindable(null),
        checked = $bindable(false),
        indeterminate = false,
        class: className,
        ...attributes
    }: WithElementRef<Omit<HTMLInputAttributes, "type">, HTMLInputElement> = $props();

    $effect(() => {
        if (ref !== null) ref.indeterminate = Boolean(indeterminate);
    });
</script>

<span class="relative inline-flex size-4 shrink-0 align-middle">
    <input
        {...attributes}
        bind:this={ref}
        bind:checked
        type="checkbox"
        data-slot="checkbox"
        class={cn("absolute inset-0 z-10 m-0 size-4 cursor-pointer opacity-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus disabled:cursor-not-allowed", className)}
    />
    <span class={`pointer-events-none grid size-4 place-items-center rounded-[5px] border ${checked || indeterminate ? "border-wg-accent bg-wg-accent text-wg-accent-contrast" : "border-wg-control-border bg-wg-surface"}`} aria-hidden="true">
        {#if indeterminate}<MinusIcon class="size-3" />{:else if checked}<CheckIcon class="size-3" />{/if}
    </span>
</span>
