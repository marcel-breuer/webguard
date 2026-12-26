<script lang="ts" module>
	import { type VariantProps, tv } from "tailwind-variants/lite";
	import { cn, type WithElementRef } from "#lib/utils.ts";
	import type { HTMLAnchorAttributes, HTMLButtonAttributes } from "svelte/elements";

	export const buttonVariants = tv({
		base: "inline-flex min-h-9 items-center justify-center gap-2 rounded-control border px-3.5 py-1.5 text-sm leading-5 font-medium tracking-normal transition-[background-color,border-color,color,opacity,transform] duration-[180ms] ease-out active:scale-[0.98] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus disabled:cursor-not-allowed disabled:opacity-60",
		variants: {
			variant: {
				default: "border-wg-accent bg-wg-accent text-wg-accent-contrast wg-button-primary enabled:hover:bg-wg-accent-strong",
				outline: "border-wg-control-border bg-wg-surface text-wg-text wg-button-secondary enabled:hover:bg-wg-surface-muted",
				secondary: "border-wg-control-border bg-wg-surface text-wg-text wg-button-secondary enabled:hover:bg-wg-surface-muted aria-expanded:bg-wg-surface-muted aria-expanded:text-wg-text",
				ghost: "border-transparent text-wg-text-muted enabled:hover:text-wg-text enabled:hover:bg-wg-surface-muted",
				destructive: "border-wg-control-border bg-wg-surface text-wg-text wg-button-secondary enabled:hover:bg-wg-surface-muted",
                "danger-confirm": "border-wg-status-down-solid bg-wg-status-down-solid text-wg-status-down-solid-foreground enabled:hover:brightness-95",
				dismiss: "border-transparent",
				link: "border-transparent text-wg-link underline-offset-4 hover:underline",
			},
			size: {
				default: "",
				dismiss: "size-10 min-h-10 border-0 bg-transparent p-0 text-xl leading-normal font-normal tracking-normal text-wg-text-muted",
				xs: "min-h-6 gap-1 rounded-[min(var(--radius-md),10px)] px-2 text-xs in-data-[slot=button-group]:rounded-lg has-data-[icon=inline-end]:pr-1.5 has-data-[icon=inline-start]:pl-1.5 [&_svg:not([class*='size-'])]:size-3",
				sm: "min-h-7 gap-1 rounded-[min(var(--radius-md),12px)] px-2.5 text-[0.8rem] in-data-[slot=button-group]:rounded-lg has-data-[icon=inline-end]:pr-1.5 has-data-[icon=inline-start]:pl-1.5 [&_svg:not([class*='size-'])]:size-3.5",
				lg: "h-9 gap-1.5 px-2.5 has-data-[icon=inline-end]:pr-2 has-data-[icon=inline-start]:pl-2",
				icon: "size-8",
				"icon-xs": "size-6 min-h-6 min-w-6 rounded-[min(var(--radius-md),10px)] in-data-[slot=button-group]:rounded-lg [&_svg:not([class*='size-'])]:size-3",
				"icon-sm": "size-7 min-h-7 min-w-7 rounded-[min(var(--radius-md),12px)] in-data-[slot=button-group]:rounded-lg",
				"icon-lg": "size-9",
			},
		},
		defaultVariants: {
			variant: "default",
			size: "default",
		},
	});

	export type ButtonVariant = VariantProps<typeof buttonVariants>["variant"];
	export type ButtonSize = VariantProps<typeof buttonVariants>["size"];

	export type ButtonProps = WithElementRef<HTMLButtonAttributes> &
		WithElementRef<HTMLAnchorAttributes> & {
			variant?: ButtonVariant;
			size?: ButtonSize;
		};
</script>

<script lang="ts">
	let {
		class: className,
		variant = "default",
		size = "default",
		ref = $bindable(null),
		href = undefined,
		type = "button",
		disabled,
		children,
		...restProps
	}: ButtonProps = $props();
</script>

{#if href}
	<a
		bind:this={ref}
		data-slot="button"
		class={cn(buttonVariants({ variant, size }), className)}
		href={disabled ? undefined : href}
		aria-disabled={disabled}
		role={disabled ? "link" : undefined}
		tabindex={disabled ? -1 : undefined}
		{...restProps}
	>
		{@render children?.()}
	</a>
{:else}
	<button
		bind:this={ref}
		data-slot="button"
		class={cn(buttonVariants({ variant, size }), className)}
		{type}
		{disabled}
		{...restProps}
	>
		{@render children?.()}
	</button>
{/if}
