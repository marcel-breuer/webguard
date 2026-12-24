<script lang="ts">
	import { cn, type WithElementRef } from "#lib/utils.ts";
	import type { HTMLAttributes } from "svelte/elements";

	let {
		ref = $bindable(null),
		class: className,
		children,
		...restProps
	}: WithElementRef<HTMLAttributes<HTMLElement>> = $props();
</script>

<header
	bind:this={ref}
	data-slot="card-header"
	class={cn(
		"flex flex-col items-start justify-between gap-(--wg-space-4) border-b border-wg-border p-(--wg-card-padding) sm:flex-row sm:px-(--wg-space-6)",
		className
	)}
	{...restProps}
>
	{@render children?.()}
</header>
