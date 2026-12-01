export type Change = {
    action: 'create' | 'update' | 'delete' | 'unchanged';
    type: 'monitoring' | 'monitoring_group';
    key: string;
    id: string | null;
    fields: string[];
};

export type Summary = { create: number; update: number; delete: number; unchanged: number };

export type PlanResult = { summary: Summary; changes: Change[]; applied?: boolean };

export class ApiError extends Error {}

export class ConfigApi {
    private readonly baseUrl: string;

    constructor(
        baseUrl: string,
        private readonly apiKey: string,
        private readonly fetcher: typeof fetch,
    ) {
        this.baseUrl = baseUrl.replace(/\/+$/, '');
    }

    plan(document: unknown): Promise<PlanResult> {
        return this.request('POST', '/api/config/plan', document);
    }

    apply(document: unknown): Promise<PlanResult> {
        return this.request('POST', '/api/config/apply', document);
    }

    export(teamId?: string): Promise<unknown> {
        const query = teamId ? `?team_id=${encodeURIComponent(teamId)}` : '';
        return this.request('GET', `/api/config/export${query}`);
    }

    private async request<T>(method: string, path: string, body?: unknown): Promise<T> {
        const response = await this.fetcher(`${this.baseUrl}${path}`, {
            method,
            headers: {
                Authorization: `Bearer ${this.apiKey}`,
                Accept: 'application/json',
                ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
            },
            body: body === undefined ? undefined : JSON.stringify(body),
        });

        const payload = await readJson(response);
        if (!response.ok) {
            throw new ApiError(describeError(response, payload));
        }
        if (!isObject(payload) || payload.data === undefined) {
            throw new ApiError(`Unexpected response from ${path} (HTTP ${response.status})`);
        }
        return payload.data as T;
    }
}

async function readJson(response: Response): Promise<unknown> {
    try {
        return await response.json();
    } catch {
        return null; // HTML error pages from proxies are not JSON.
    }
}

function describeError(response: Response, payload: unknown): string {
    const body = isObject(payload) ? payload : {};
    const message = typeof body.message === 'string' && body.message.trim() !== '' ? body.message : `Request failed with HTTP ${response.status}`;
    const lines = [message];

    if (isObject(body.errors)) {
        for (const [path, messages] of Object.entries(body.errors)) {
            for (const message of Array.isArray(messages) ? messages : [messages]) {
                lines.push(`  ${path}: ${String(message)}`);
            }
        }
    }

    const retryAfter = response.headers.get('Retry-After');
    if (retryAfter) lines.push(`Retry after ${retryAfter} seconds.`);
    lines.push(`Request ID: ${response.headers.get('X-Request-Id') ?? 'unknown'}`);

    return lines.join('\n');
}

function isObject(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
