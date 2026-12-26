<script lang="ts" module>
	import { type VariantProps, tv } from "tailwind-variants/lite";

	export const badgeVariants = tv({
		base: "inline-flex w-fit items-center gap-[0.4rem] rounded-full px-[0.6rem] py-[0.3rem] text-xs leading-none font-semibold",
		variants: {
			variant: {
				dot: "shrink-0 rounded-full bg-current p-0",
        healthy: "bg-wg-status-up text-wg-status-up-foreground",
        degraded: "bg-wg-status-degraded text-wg-status-degraded-foreground",
        danger: "bg-wg-status-down text-wg-status-down-foreground",
        neutral: "bg-wg-surface-muted text-wg-text-muted",
				paused: "bg-wg-surface-muted text-wg-text-muted",
				default: "bg-primary text-primary-foreground [a]:hover:bg-primary/80",
				secondary: "bg-secondary text-secondary-foreground [a]:hover:bg-secondary/80",
				destructive: "bg-destructive/10 [a]:hover:bg-destructive/20 focus-visible:ring-destructive/20 dark:focus-visible:ring-destructive/40 text-destructive dark:bg-destructive/20",
				outline: "border-border text-foreground [a]:hover:bg-muted [a]:hover:text-muted-foreground",
				ghost: "hover:bg-muted hover:text-muted-foreground dark:hover:bg-muted/50",
				link: "text-primary underline-offset-4 hover:underline",
			},
		},
		defaultVariants: {
			variant: "default",
		},
	});

	export type BadgeVariant = VariantProps<typeof badgeVariants>["variant"];
</script>

<script lang="ts">
	import { cn, type WithElementRef } from "#lib/utils.ts";
	import type { HTMLAnchorAttributes } from "svelte/elements";

	let {
		ref = $bindable(null),
		href,
		class: className,
		variant = "default",
		children,
		...restProps
	}: WithElementRef<HTMLAnchorAttributes> & {
		variant?: BadgeVariant;
	} = $props();
</script>

<svelte:element
	this={href ? "a" : "span"}
	bind:this={ref}
	data-slot="badge"
	{href}
	class={cn(badgeVariants({ variant }), className)}
	{...restProps}
>
	{@render children?.()}
</svelte:element>
