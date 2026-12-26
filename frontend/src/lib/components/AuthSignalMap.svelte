<script lang="ts">
    import { page } from "$app/state";
    import { translate, type TranslationMessages } from "#lib/i18n/localize.ts";

    const locale = $derived(typeof page.data.locale === "string" ? page.data.locale : "en");
    const messages = $derived((page.data.messages ?? {}) as TranslationMessages);
    const text = (value: string) => translate(value, locale, messages);
    const caption = $derived(text("One target, checked from four locations"));
</script>

<div class="auth-signal-map" aria-hidden="true">
    <p class="auth-map-caption">{caption}</p>
    <div class="auth-globe-body">
        <div class="auth-map-art">
            <div class="auth-globe-surface"></div>
            <div class="auth-globe-dots"></div>
        </div>
    </div>
    <div class="auth-map-art">
        <svg class="auth-route-overlay" viewBox="0 0 960 960" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
            <defs>
                <path id="auth-route-ashburn" pathLength="1" d="M228.2 408 L232.8 397.2 L237.8 386.3 L243.2 375.4 L249.1 364.6 L255.4 354 L262.2 343.6 L269.5 333.5 L277.3 323.6 L285.5 314.2 L294.2 305.2 L303.4 296.7 L312.9 288.8 L322.9 281.4 L333.2 274.7 L343.8 268.7 L354.6 263.3 L365.7 258.7 L377 254.9 L388.3 251.7 L399.8 249.4 L411.3 247.8 L422.7 247 L434.1 246.8 L445.3 247.4 L456.5 248.7 L467.4 250.6 L478.1 253 L488.5 256 L498.7 259.5 L508.5 263.5 L518.1 267.8 L527.3 272.4" />
                <path id="auth-route-london" pathLength="1" d="M650.8 332 L650.4 322.8 L649.8 313.6 L649 304.4 L647.9 295.4 L646.6 286.6 L645 278.1 L643.1 270 L640.9 262.2 L638.3 255 L635.5 248.3 L632.4 242.1 L628.9 236.6 L625.2 231.8 L621.1 227.6 L616.9 224.3 L612.3 221.6 L607.6 219.8 L602.6 218.7 L597.5 218.4 L592.2 218.9 L586.8 220.1 L581.3 222.1 L575.8 224.8 L570.2 228.1 L564.6 232.1 L559 236.6 L553.5 241.7 L548.1 247.2 L542.7 253.1 L537.4 259.3 L532.3 265.8 L527.3 272.4" />
                <path id="auth-route-amsterdam" pathLength="1" d="M668 325.5 L665.8 319.4 L663.5 313.3 L661 307.3 L658.4 301.5 L655.6 295.7 L652.6 290.2 L649.4 284.8 L646.1 279.7 L642.5 274.9 L638.7 270.5 L634.8 266.3 L630.6 262.6 L626.3 259.2 L621.8 256.2 L617.1 253.7 L612.3 251.7 L607.3 250 L602.2 248.9 L597 248.2 L591.7 247.9 L586.4 248.1 L580.9 248.6 L575.5 249.7 L570 251 L564.5 252.8 L559.1 254.9 L553.6 257.3 L548.2 259.9 L542.9 262.8 L537.6 265.8 L532.4 269.1 L527.3 272.4" />
                <path id="auth-route-germany" pathLength="1" d="M698.4 321.4 L698 311.3 L697.3 301.2 L696.3 291.2 L694.9 281.4 L693.2 271.9 L691 262.7 L688.3 253.9 L685.2 245.6 L681.7 237.9 L677.7 230.8 L673.3 224.4 L668.4 218.8 L663.1 213.9 L657.5 209.8 L651.4 206.6 L645 204.3 L638.3 202.9 L631.3 202.3 L624.1 202.7 L616.7 203.9 L609.1 206 L601.5 209 L593.7 212.7 L586 217.2 L578.2 222.3 L570.5 228.2 L562.9 234.5 L555.4 241.4 L548.1 248.7 L541 256.4 L534.1 264.3 L527.3 272.4" />
            </defs>

            <use href="#auth-route-ashburn" class="auth-route-base" />
            <use href="#auth-route-london" class="auth-route-base" />
            <use href="#auth-route-amsterdam" class="auth-route-base" />
            <use href="#auth-route-germany" class="auth-route-base" />
            <use href="#auth-route-ashburn" class="auth-route-pulse auth-route-pulse-1" />
            <use href="#auth-route-london" class="auth-route-pulse auth-route-pulse-2" />
            <use href="#auth-route-amsterdam" class="auth-route-pulse auth-route-pulse-3" />
            <use href="#auth-route-germany" class="auth-route-pulse auth-route-pulse-4" />

            <circle class="auth-target-ring" cx="527.3" cy="272.4" r="14" />
            <circle class="auth-target-disc" cx="527.3" cy="272.4" r="5" />

            <circle class="auth-location-ring" cx="228.2" cy="408" r="8" />
            <circle class="auth-location-core" cx="228.2" cy="408" r="4.25" />
            <circle class="auth-location-ring" cx="650.8" cy="332" r="8" />
            <circle class="auth-location-core" cx="650.8" cy="332" r="4.25" />
            <circle class="auth-location-ring" cx="668" cy="325.5" r="8" />
            <circle class="auth-location-core" cx="668" cy="325.5" r="4.25" />
            <circle class="auth-location-ring" cx="698.4" cy="321.4" r="8" />
            <circle class="auth-location-core" cx="698.4" cy="321.4" r="4.25" />

            <g class="auth-map-label auth-map-label-below">
                <rect x="470" y="304" width="66" height="30" rx="15" />
                <text x="503" y="319" text-anchor="middle">{text("Target")}</text>
            </g>
            <g class="auth-map-label auth-map-label-before">
                <rect x="142" y="393" width="74" height="30" rx="15" />
                <text x="179" y="408" text-anchor="middle">{text("Ashburn")}</text>
            </g>
            <g class="auth-map-label auth-map-label-before">
                <rect x="566" y="312" width="68" height="30" rx="15" />
                <text x="600" y="327" text-anchor="middle">{text("London")}</text>
            </g>
            <g class="auth-map-label auth-map-label-below">
                <rect x="625" y="350" width="94" height="30" rx="15" />
                <text x="672" y="365" text-anchor="middle">{text("Amsterdam")}</text>
            </g>
            <g class="auth-map-label auth-map-label-after">
                <rect x="712" y="306" width="104" height="30" rx="15" />
                <text x="764" y="321" text-anchor="middle">{text("Germany")}</text>
            </g>
        </svg>
    </div>
</div>
