<script lang="ts">
    import { page } from "$app/state";
    import { translate, type TranslationMessages } from "#lib/i18n/localize.ts";

    const locale = $derived(typeof page.data.locale === "string" ? page.data.locale : "en");
    const messages = $derived((page.data.messages ?? {}) as TranslationMessages);
    const caption = $derived(translate("One target, checked from four locations", locale, messages));
</script>

<div class="grid w-full max-w-[720px] justify-items-center gap-1" aria-hidden="true">
    <svg class="block h-auto w-full" viewBox="0 0 680 520" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
        <defs>
            <pattern id="auth-globe-dots" width="13" height="13" patternUnits="userSpaceOnUse">
                <circle cx="2" cy="2" r="1.35" fill="var(--wg-text-muted)" opacity="0.34" />
            </pattern>
            <clipPath id="auth-globe-clip">
                <circle cx="340" cy="260" r="164" />
            </clipPath>
        </defs>

        <circle cx="340" cy="260" r="164" fill="url(#auth-globe-dots)" clip-path="url(#auth-globe-clip)" />
        <circle cx="340" cy="260" r="164" class="stroke-wg-border" stroke-width="1.5" />
        <ellipse cx="340" cy="260" rx="164" ry="56" class="stroke-wg-border" stroke-width="1.2" />
        <ellipse cx="340" cy="260" rx="164" ry="112" class="stroke-wg-border" stroke-width="1.2" />
        <ellipse cx="340" cy="260" rx="56" ry="164" class="stroke-wg-border" stroke-width="1.2" />
        <ellipse cx="340" cy="260" rx="112" ry="164" class="stroke-wg-border" stroke-width="1.2" />

        <path d="M94 230C165 183 246 189 370 260" class="stroke-wg-border" stroke-width="1.5" />
        <path d="M200 137C254 157 307 198 370 260" class="stroke-wg-border" stroke-width="1.5" />
        <path d="M274 177C309 192 339 223 370 260" class="stroke-wg-border" stroke-width="1.5" />
        <path d="M302 356C328 325 351 294 370 260" class="stroke-wg-border" stroke-width="1.5" />

        <path d="M94 230C165 183 246 189 370 260" pathLength="1" class="stroke-wg-link motion-reduce:hidden" stroke-width="2.5" stroke-dasharray="0.09 0.91" stroke-dashoffset="1">
            <animate attributeName="stroke-dashoffset" values="1;0" dur="3.8s" begin="0s" repeatCount="indefinite" />
        </path>
        <path d="M200 137C254 157 307 198 370 260" pathLength="1" class="stroke-wg-link motion-reduce:hidden" stroke-width="2.5" stroke-dasharray="0.09 0.91" stroke-dashoffset="1">
            <animate attributeName="stroke-dashoffset" values="1;0" dur="3.8s" begin="0.55s" repeatCount="indefinite" />
        </path>
        <path d="M274 177C309 192 339 223 370 260" pathLength="1" class="stroke-wg-link motion-reduce:hidden" stroke-width="2.5" stroke-dasharray="0.09 0.91" stroke-dashoffset="1">
            <animate attributeName="stroke-dashoffset" values="1;0" dur="3.8s" begin="1.1s" repeatCount="indefinite" />
        </path>
        <path d="M302 356C328 325 351 294 370 260" pathLength="1" class="stroke-wg-link motion-reduce:hidden" stroke-width="2.5" stroke-dasharray="0.09 0.91" stroke-dashoffset="1">
            <animate attributeName="stroke-dashoffset" values="1;0" dur="3.8s" begin="1.65s" repeatCount="indefinite" />
        </path>

        <circle cx="94" cy="230" r="6" class="fill-wg-surface stroke-wg-link" stroke-width="2.5" />
        <circle cx="200" cy="137" r="6" class="fill-wg-surface stroke-wg-link" stroke-width="2.5" />
        <circle cx="274" cy="177" r="6" class="fill-wg-surface stroke-wg-link" stroke-width="2.5" />
        <circle cx="302" cy="356" r="6" class="fill-wg-surface stroke-wg-link" stroke-width="2.5" />

        <text x="52" y="218" class="fill-wg-text-muted" font-size="14" font-weight="500">Ashburn</text>
        <text x="164" y="116" class="fill-wg-text-muted" font-size="14" font-weight="500">London</text>
        <text x="259" y="155" class="fill-wg-text-muted" font-size="14" font-weight="500">Amsterdam</text>
        <text x="281" y="383" class="fill-wg-text-muted" font-size="14" font-weight="500">Germany</text>

        <circle cx="370" cy="260" r="28" class="stroke-wg-status-up-foreground" stroke-width="1.5" />
        <circle cx="370" cy="260" r="18" class="fill-wg-surface stroke-wg-status-up-foreground" stroke-width="1.5" />
        <circle cx="370" cy="260" r="5" class="fill-wg-status-up-solid" />
    </svg>
    <p class="text-center text-sm font-medium text-wg-text-muted">{caption}</p>
</div>
