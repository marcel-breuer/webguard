<script lang="ts">
    import type { Snippet } from "svelte";
    import { MoreHorizontal } from "@lucide/svelte";

    interface Props {
        label?: string;
        children: Snippet;
    }

    let { label = "Actions", children }: Props = $props();
</script>

<details class="group relative">
    <summary class="flex size-9 cursor-pointer list-none items-center justify-center rounded-lg border border-wg-border text-wg-text-muted outline-none hover:bg-wg-surface-muted focus-visible:ring-2 focus-visible:ring-wg-focus [&::-webkit-details-marker]:hidden" aria-label={label} title={label}><MoreHorizontal class="size-4" aria-hidden="true" /></summary>
    <div class="wg-overlay absolute right-0 z-30 mt-1 grid min-w-40 gap-1 rounded-lg border border-wg-border p-1.5 shadow-lg [&>button]:min-h-9 [&>button]:justify-start [&>a]:flex [&>a]:min-h-9 [&>a]:items-center [&>a]:rounded-md [&>a]:px-3 [&>a]:text-sm [&>a]:text-wg-text [&>a]:no-underline [&>a:hover]:bg-wg-surface-muted">
        {@render children()}
    </div>
</details>
