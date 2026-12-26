<script lang="ts">
    import { cn } from "#lib/utils.ts";
    import type { Snippet } from "svelte";

    interface Props {
        width?: "wide" | "narrow";
        class?: string;
        children?: Snippet;
    }

    let { width = "wide", class: className, children }: Props = $props();
</script>

<div class={cn("mx-auto w-full px-4 pt-6 pb-10 sm:px-8 sm:pt-8", width === "wide" ? "max-w-[76rem]" : "max-w-[52rem]", className)}>
    {@render children?.()}
</div>
