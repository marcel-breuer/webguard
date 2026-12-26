<script lang="ts">
	import { cn, type WithElementRef } from "#lib/utils.ts";
	import type { HTMLAttributes } from "svelte/elements";

	let {
		ref = $bindable(null),
		class: className,
		children,
		...restProps
	}: WithElementRef<HTMLAttributes<HTMLTableRowElement>> = $props();
</script>

<tr
	bind:this={ref}
	data-slot="table-row"
	class={cn("border-b border-wg-border transition-colors hover:bg-wg-surface-muted/60 data-[state=selected]:bg-wg-surface-selected has-aria-expanded:bg-wg-surface-muted/60", className)}
	{...restProps}
>
	{@render children?.()}
</tr>
