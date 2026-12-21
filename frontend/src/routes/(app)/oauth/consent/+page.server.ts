import type { ApiEnvelope } from "#lib/api/models.ts";

interface ConsentRequest {
    client: { id: string; name: string };
    scopes: { scope: string; description: string }[];
    state: string | null;
}

export async function load({ fetch, url }) {
    const response = await fetch(`/api/oauth/authorization-request${url.search}`, {
        headers: { Accept: "application/json" },
    });

    if (!response.ok) {
        // Never redirect back to the client when its request is invalid: show the error here instead.
        const payload = (await response.json().catch(() => ({}))) as { message?: string };

        return { request: null, error: payload.message ?? "This authorization request is not valid." };
    }

    return { request: ((await response.json()) as ApiEnvelope<ConsentRequest>).data, error: null };
}
