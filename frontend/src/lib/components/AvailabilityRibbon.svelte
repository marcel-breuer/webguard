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

    let selectedIndex = $state<number | null>(null);
    let hoveredIndex = $state<number | null>(null);

    const activeIndex = $derived(hoveredIndex ?? selectedIndex);

    const colorClass: Record<AvailabilityState, string> = {
        up: "bg-wg-status-up-solid",
        down: "bg-wg-status-down-solid",
        degraded: "bg-wg-status-degraded-solid",
        "no-data": "bg-wg-status-no-data-solid",
    };

    function selectPoint(index: number): void {
        selectedIndex = index;
    }

    function moveSelection(event: KeyboardEvent): void {
        if (points.length === 0) return;

        const currentIndex = selectedIndex ?? points.length - 1;
        const nextIndex = event.key === "ArrowLeft" || event.key === "ArrowDown"
            ? Math.max(0, currentIndex - 1)
            : event.key === "ArrowRight" || event.key === "ArrowUp"
                ? Math.min(points.length - 1, currentIndex + 1)
                : event.key === "Home"
                    ? 0
                    : event.key === "End"
                        ? points.length - 1
                        : null;

        if (nextIndex === null) return;
        event.preventDefault();
        hoveredIndex = null;
        selectedIndex = nextIndex;
    }
</script>

<div class="relative min-w-0">
    <button
        type="button"
        class="relative flex min-h-[44px] w-full min-w-0 max-w-full items-center border-0 bg-transparent p-0 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-accent"
        aria-label={ariaLabel}
        aria-keyshortcuts="ArrowLeft ArrowRight ArrowUp ArrowDown Home End"
        onclick={() => {
            if (points.length > 0) selectPoint(hoveredIndex ?? selectedIndex ?? points.length - 1);
        }}
        onkeydown={moveSelection}
        onfocus={() => { if (selectedIndex === null && points.length > 0) selectedIndex = points.length - 1; }}
        onblur={(event) => { if (!event.currentTarget.contains(event.relatedTarget as Node | null)) hoveredIndex = null; }}
        onpointerleave={() => { hoveredIndex = null; }}
    >
        <span class={`flex h-4 w-full min-w-0 max-w-full items-center gap-0.5 overflow-hidden ${className}`}>
            {#each points as point, index (`${index}-${point}`)}
                <span
                    class={`availability-point h-full min-w-1 flex-1 rounded-[3px] ${colorClass[point]}`}
                    data-state={point}
                    title={pointLabels[index]}
                    aria-hidden="true"
                    onpointerenter={() => { hoveredIndex = index; }}
                    onpointerdown={() => selectPoint(index)}
                ></span>
            {/each}
        </span>
    </button>
    {#if activeIndex !== null && pointLabels[activeIndex]}
        <p class="mt-1 min-h-5 text-xs leading-5 text-wg-text-muted" role="status" aria-live="polite">{pointLabels[activeIndex]}</p>
    {/if}
</div>
