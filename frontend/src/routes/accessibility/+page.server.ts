import { error } from "@sveltejs/kit";
import type { PageServerLoad } from "./$types";

interface AuthOptionsResponse {
    data?: { imprint_url?: string };
}

export const load: PageServerLoad = async ({ fetch }) => {
    const response = await fetch("/api/auth/options", { headers: { Accept: "application/json" } });

    if (!response.ok) {
        error(503, "Accessibility contact details are temporarily unavailable.");
    }

    const options = (await response.json()) as AuthOptionsResponse;

    if (!options.data?.imprint_url) {
        error(503, "Accessibility contact details are temporarily unavailable.");
    }

    return { imprintUrl: options.data.imprint_url };
};
