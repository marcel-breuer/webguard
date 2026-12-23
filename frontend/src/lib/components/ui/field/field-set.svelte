<script lang="ts">
	import { cn, type WithElementRef } from "#lib/utils.ts";
	import type { HTMLFieldsetAttributes } from "svelte/elements";

	let {
		ref = $bindable(null),
		class: className,
		children,
		...restProps
	}: WithElementRef<HTMLFieldsetAttributes> = $props();
</script>

<fieldset
	bind:this={ref}
	data-slot="field-set"
	class={cn("flex flex-col gap-(--wg-space-4) has-[>[data-slot=checkbox-group]]:gap-(--wg-space-3) has-[>[data-slot=radio-group]]:gap-(--wg-space-3)", className)}
	{...restProps}
>
	{@render children?.()}
</fieldset>
