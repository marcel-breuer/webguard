import { describe, expect, test } from 'bun:test';
import { main, type Io } from '../src/index';
import { substitute, validateDocument } from '../src/document';

const SECRET = 's3cr3t-token-value';
const API_KEY = 'wg_test_key_123';

const VALID_YAML = `
version: 1
groups:
  - key: production
    name: Production
monitorings:
  - key: website
    groups: [production]
    name: Website
    type: http
    target: https://example.com
    http_headers:
      Authorization: "Bearer \${HEALTH_TOKEN}"
`;

type Call = { url: string; init: RequestInit };

function plan(summary: Partial<Record<'create' | 'update' | 'delete' | 'unchanged', number>>, changes: unknown[] = []) {
    return { data: { summary: { create: 0, update: 0, delete: 0, unchanged: 0, ...summary }, changes } };
}

function json(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json', ...headers } });
}

function harness(responses: Response[], overrides: Partial<Io> = {}) {
    const calls: Call[] = [];
    const out: string[] = [];
    const err: string[] = [];
    const written: Record<string, string> = {};
    const io: Io = {
        env: { WEBGUARD_URL: 'https://wg.example/', WEBGUARD_API_KEY: API_KEY, HEALTH_TOKEN: SECRET },
        fetch: (async (url: string, init: RequestInit) => {
            calls.push({ url, init });
            const response = responses.shift();
            if (!response) throw new Error(`unexpected request ${url}`);
            return response;
        }) as unknown as typeof fetch,
        stdout: (text) => out.push(text),
        stderr: (text) => err.push(text),
        isTTY: false,
        readLine: async () => '',
        readFile: async () => VALID_YAML,
        writeFile: async (path, contents) => {
            written[path] = contents;
        },
        ...overrides,
    };
    return { io, calls, written, stdout: () => out.join(''), stderr: () => err.join('') };
}

function expectNoSecrets(text: string) {
    expect(text).not.toContain(SECRET);
    expect(text).not.toContain(API_KEY);
}

describe('document', () => {
    test('substitutes environment variables in nested strings', () => {
        expect(substitute({ a: ['x ${A}'], b: { c: '${A}${A}' }, n: 1 }, { A: 'v' })).toEqual({ a: ['x v'], b: { c: 'vv' }, n: 1 });
    });

    test('missing variable names the variable only', () => {
        expect(() => substitute('${NOPE}', {})).toThrow('Missing environment variable NOPE');
    });

    test('reports structural problems by path', () => {
        expect(validateDocument([])).toEqual(['document must be an object']);
        expect(
            validateDocument({
                version: 2,
                prune: 'yes',
                groups: [{ key: 'a' }, { key: 'a' }],
                monitorings: [{ key: 'Bad Key' }, 'x', { key: 'ok', groups: ['missing'] }],
            }),
        ).toEqual([
            'version must be 1',
            'prune must be a boolean',
            'groups.1.key "a" is duplicated',
            'monitorings.0.key must match ^[a-z0-9][a-z0-9_-]{0,63}$',
            'monitorings.1 must be an object',
            'monitorings.2.groups references unknown group "missing"',
        ]);
    });
});

describe('plan', () => {
    test('exits 0 and hides unchanged entries', async () => {
        const h = harness([json(plan({ unchanged: 2 }, [{ action: 'unchanged', type: 'monitoring', key: 'website', id: '1', fields: [] }]))]);
        expect(await main(['plan'], h.io)).toBe(0);
        expect(h.stdout()).toBe('Plan: 0 to create, 0 to update, 0 to delete, 2 unchanged.\n');
    });

    test('sends the substituted document with auth to a normalized url', async () => {
        const h = harness([json(plan({}))]);
        await main(['plan'], h.io);
        expect(h.calls[0].url).toBe('https://wg.example/api/config/plan');
        expect(h.calls[0].init.method).toBe('POST');
        expect((h.calls[0].init.headers as Record<string, string>).Authorization).toBe(`Bearer ${API_KEY}`);
        expect(JSON.parse(String(h.calls[0].init.body)).monitorings[0].http_headers.Authorization).toBe(`Bearer ${SECRET}`);
    });

    test('lists changes and exits 2 only with --detailed-exitcode', async () => {
        const body = plan({ create: 1, update: 1 }, [
            { action: 'create', type: 'monitoring', key: 'website', id: null, fields: ['name'] },
            { action: 'update', type: 'monitoring_group', key: 'production', id: '9', fields: ['name'] },
        ]);
        const h = harness([json(body), json(body)]);
        expect(await main(['plan'], h.io)).toBe(0);
        expect(await main(['plan', '--detailed-exitcode'], h.io)).toBe(2);
        expect(h.stdout()).toContain('+ monitoring website\n~ monitoring_group production (name)\n');
    });

    test('renders validation errors with request id', async () => {
        const h = harness([
            json({ message: 'The given data was invalid.', errors: { 'monitorings.0.target': ['The target is invalid.'] } }, 422, { 'X-Request-Id': 'req-1' }),
        ]);
        expect(await main(['plan'], h.io)).toBe(1);
        expect(h.stderr()).toContain('monitorings.0.target: The target is invalid.');
        expect(h.stderr()).toContain('Request ID: req-1');
        expectNoSecrets(h.stdout() + h.stderr());
    });

    test('handles non-JSON error bodies', async () => {
        const h = harness([new Response('<html>Bad gateway</html>', { status: 502 })]);
        expect(await main(['plan'], h.io)).toBe(1);
        expect(h.stderr()).toContain('Request failed with HTTP 502');
    });

    test('rejects an invalid document before any request', async () => {
        const h = harness([], { readFile: async () => 'version: 2\n' });
        expect(await main(['plan'], h.io)).toBe(1);
        expect(h.calls).toHaveLength(0);
        expect(h.stderr()).toContain('version must be 1');
    });

    test('missing variable fails without leaking values', async () => {
        const h = harness([]);
        h.io.env = { ...h.io.env, HEALTH_TOKEN: undefined };
        expect(await main(['plan'], h.io)).toBe(1);
        expect(h.stderr()).toContain('Missing environment variable HEALTH_TOKEN');
        expect(h.calls).toHaveLength(0);
    });

    test('reads the file given with -f', async () => {
        const read: string[] = [];
        const h = harness([json(plan({}))], { readFile: async (path) => (read.push(path), VALID_YAML) });
        await main(['plan', '-f', 'infra/webguard.yml'], h.io);
        expect(read).toEqual(['infra/webguard.yml']);
    });
});

describe('validate', () => {
    test('exits 0 even when the plan has changes', async () => {
        const h = harness([json(plan({ create: 3 }))]);
        expect(await main(['validate'], h.io)).toBe(0);
        expect(h.stdout()).toContain('webguard.yml is valid.');
    });
});

describe('apply', () => {
    const changed = () => json(plan({ create: 1 }, [{ action: 'create', type: 'monitoring', key: 'website', id: null, fields: ['name'] }]));

    test('refuses without a terminal and never calls apply', async () => {
        const h = harness([changed()]);
        expect(await main(['apply'], h.io)).toBe(1);
        expect(h.calls.map((c) => c.url)).toEqual(['https://wg.example/api/config/plan']);
        expect(h.stderr()).toContain('--auto-approve');
    });

    test('applies with --auto-approve', async () => {
        const h = harness([changed(), json({ data: { ...plan({ create: 1 }).data, applied: true } })]);
        expect(await main(['apply', '--auto-approve'], h.io)).toBe(0);
        expect(h.calls[1].url).toBe('https://wg.example/api/config/apply');
        expect(h.stdout()).toContain('Apply complete: 1 created, 0 updated, 0 deleted.');
    });

    test('asks on a terminal and accepts only yes', async () => {
        const declined = harness([changed()], { isTTY: true, readLine: async () => 'y\n' });
        expect(await main(['apply'], declined.io)).toBe(1);
        expect(declined.calls).toHaveLength(1);

        const confirmed = harness([changed(), json({ data: { ...plan({ create: 1 }).data, applied: true } })], { isTTY: true, readLine: async () => 'yes\n' });
        expect(await main(['apply'], confirmed.io)).toBe(0);
    });

    test('skips apply when nothing changed', async () => {
        const h = harness([json(plan({ unchanged: 1 }))]);
        expect(await main(['apply', '--auto-approve'], h.io)).toBe(0);
        expect(h.calls).toHaveLength(1);
    });

    test('renders apply errors', async () => {
        const h = harness([changed(), json({ message: 'This action is unauthorized.' }, 403, { 'X-Request-Id': 'req-2' })]);
        expect(await main(['apply', '--auto-approve'], h.io)).toBe(1);
        expect(h.stderr()).toContain('This action is unauthorized.\nRequest ID: req-2');
    });
});

describe('export', () => {
    const exported = { data: { version: 1, groups: [], monitorings: [{ key: 'website', id: '1', name: 'Website' }] } };

    test('prints YAML to stdout with team id', async () => {
        const h = harness([json(exported)]);
        expect(await main(['export', '--team-id', 'team 1'], h.io)).toBe(0);
        expect(h.calls[0].url).toBe('https://wg.example/api/config/export?team_id=team%201');
        expect(Bun.YAML.parse(h.stdout())).toEqual(exported.data);
    });

    test('warns about plain-text headers without printing them to stderr', async () => {
        const withHeaders = { data: { version: 1, monitorings: [{ key: 'api', http_headers: { Authorization: SECRET } }] } };
        const h = harness([json(withHeaders)]);
        expect(await main(['export', '-o', 'webguard.yml'], h.io)).toBe(0);
        expect(h.stderr()).toContain('Warning: api contain HTTP headers');
        expectNoSecrets(h.stderr());
    });

    test('falls back to the HTTP status for empty error messages', async () => {
        const h = harness([json({ message: '' }, 403)]);
        expect(await main(['export'], h.io)).toBe(1);
        expect(h.stderr()).toContain('Request failed with HTTP 403');
    });

    test('writes YAML to a file with -o', async () => {
        const h = harness([json(exported)]);
        expect(await main(['export', '-o', 'webguard.yml'], h.io)).toBe(0);
        expect(Bun.YAML.parse(h.written['webguard.yml'])).toEqual(exported.data);
    });
});

describe('arguments', () => {
    test('help and version work without environment', async () => {
        const h = harness([]);
        h.io.env = {};
        expect(await main(['--help'], h.io)).toBe(0);
        expect(await main(['--version'], h.io)).toBe(0);
    });

    test('unknown command, unknown option and missing value exit 1', async () => {
        for (const args of [['deploy'], ['plan', '--force'], ['plan', '-f'], []]) {
            const h = harness([]);
            expect(await main(args, h.io)).toBe(1);
            expect(h.stderr()).toContain('Usage: webguard');
        }
    });

    test('requires credentials for server commands', async () => {
        const h = harness([]);
        h.io.env = {};
        expect(await main(['plan'], h.io)).toBe(1);
        expect(h.stderr()).toContain('WEBGUARD_URL and WEBGUARD_API_KEY must be set');
    });
});
