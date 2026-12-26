<script lang="ts">
    import type { AvailabilityState } from "#lib/availability.ts";

    let {
        points,
        ariaLabel,
        pointLabels = [],
        class: className = "",
    }: {
        points: AvailabilityState[];
        ariaLabel: string;
        pointLabels?: string[];
        class?: string;
    } = $props();

    const colorClass: Record<AvailabilityState, string> = {
        up: "bg-wg-status-up-solid",
        down: "bg-wg-status-down-solid",
        degraded: "bg-wg-status-degraded-solid",
        "no-data": "bg-wg-status-no-data-solid",
    };
</script>

<div class={`flex w-full min-w-0 max-w-full items-center gap-0.5 overflow-hidden ${className}`} role="img" aria-label={ariaLabel}>
    {#each points as point, index (`${index}-${point}`)}
        <span class={`h-6 min-w-1 flex-1 rounded-[3px] ${colorClass[point]}`} title={pointLabels[index]} aria-hidden="true"></span>
    {/each}
</div>
