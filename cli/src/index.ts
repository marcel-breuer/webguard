#!/usr/bin/env bun
import { ConfigApi, type PlanResult } from './api';
import { substitute, validateDocument, type Env } from './document';

export const VERSION = '1.0.0';

const USAGE = `Usage: webguard <command> [options]

Commands:
  validate                Check webguard.yml locally and against the server
  plan                    Show what apply would change
  apply                   Apply webguard.yml to WebGuard
  export                  Print the current monitorings as webguard.yml

Options:
  -f, --file <path>       Config file (default: webguard.yml)
  --json                  Print the raw API response
  --verbose               Also list unchanged resources
  --detailed-exitcode     plan: exit 2 when there are changes
  --auto-approve          apply: skip the confirmation prompt
  --team-id <id>          export: export a team instead of private monitorings
  -o, --output <path>     export: write to a file instead of stdout
  -h, --help              Show this help
  --version               Show the version

Environment: WEBGUARD_URL, WEBGUARD_API_KEY`;

const COMMANDS = ['validate', 'plan', 'apply', 'export'] as const;
const VALUE_FLAGS: Record<string, string> = { '-f': 'file', '--file': 'file', '--team-id': 'teamId', '-o': 'output', '--output': 'output' };
const BOOLEAN_FLAGS = ['--json', '--verbose', '--detailed-exitcode', '--auto-approve'];

export type Io = {
    env: Env;
    fetch: typeof fetch;
    stdout: (text: string) => void;
    stderr: (text: string) => void;
    isTTY: boolean;
    readLine: () => Promise<string>;
    readFile: (path: string) => Promise<string>;
    writeFile: (path: string, contents: string) => Promise<void>;
};

type Options = { command?: string; file: string; teamId?: string; output?: string; flags: Set<string> };

class UsageError extends Error {}

export async function main(args: string[], io: Io): Promise<number> {
    try {
        const options = parseArgs(args);
        if (options.flags.has('--help')) {
            io.stdout(`${USAGE}\n`);
            return 0;
        }
        if (options.flags.has('--version')) {
            io.stdout(`${VERSION}\n`);
            return 0;
        }

        const api = createApi(io);
        if (options.command === 'export') {
            return await runExport(api, options, io);
        }

        const document = await loadDocument(options.file, io);
        const plan = await api.plan(document);
        printPlan(plan, options, io);

        if (options.command === 'validate') {
            io.stdout(`${options.file} is valid.\n`);
            return 0;
        }
        if (options.command === 'plan') {
            return options.flags.has('--detailed-exitcode') && hasChanges(plan) ? 2 : 0;
        }
        return await runApply(api, document, plan, options, io);
    } catch (error) {
        if (error instanceof UsageError) {
            io.stderr(`${error.message}\n\n${USAGE}\n`);
        } else {
            io.stderr(`Error: ${error instanceof Error ? error.message : String(error)}\n`);
        }
        return 1;
    }
}

function parseArgs(args: string[]): Options {
    const options: Options = { file: 'webguard.yml', flags: new Set() };

    for (let index = 0; index < args.length; index++) {
        const arg = args[index];
        if (arg === '-h' || arg === '--help' || arg === '--version') {
            options.flags.add(arg === '-h' ? '--help' : arg);
        } else if (arg in VALUE_FLAGS) {
            const value = args[++index];
            if (value === undefined || value.startsWith('-')) throw new UsageError(`${arg} requires a value`);
            (options as Record<string, unknown>)[VALUE_FLAGS[arg]] = value;
        } else if (BOOLEAN_FLAGS.includes(arg)) {
            options.flags.add(arg);
        } else if (arg.startsWith('-')) {
            throw new UsageError(`Unknown option ${arg}`);
        } else if (options.command === undefined) {
            options.command = arg;
        } else {
            throw new UsageError(`Unexpected argument ${arg}`);
        }
    }

    if (options.flags.has('--help') || options.flags.has('--version')) return options;
    if (!options.command) throw new UsageError('Missing command');
    if (!(COMMANDS as readonly string[]).includes(options.command)) throw new UsageError(`Unknown command ${options.command}`);
    return options;
}

function createApi(io: Io): ConfigApi {
    const url = io.env.WEBGUARD_URL;
    const key = io.env.WEBGUARD_API_KEY;
    if (!url || !key) throw new Error('WEBGUARD_URL and WEBGUARD_API_KEY must be set');
    return new ConfigApi(url, key, io.fetch);
}

async function loadDocument(file: string, io: Io): Promise<unknown> {
    let source: string;
    try {
        source = await io.readFile(file);
    } catch {
        throw new Error(`Cannot read ${file}`);
    }

    let parsed: unknown;
    try {
        parsed = Bun.YAML.parse(source);
    } catch (error) {
        throw new Error(`${file} is not valid YAML: ${error instanceof Error ? error.message : String(error)}`);
    }

    // Validate before substitution so error messages can never contain secret values.
    const errors = validateDocument(parsed);
    if (errors.length > 0) throw new Error(`${file} is invalid:\n${errors.map((e) => `  ${e}`).join('\n')}`);

    return substitute(parsed, io.env);
}

function hasChanges(plan: PlanResult): boolean {
    return plan.summary.create + plan.summary.update + plan.summary.delete > 0;
}

function printPlan(plan: PlanResult, options: Options, io: Io): void {
    if (options.flags.has('--json')) {
        io.stdout(`${JSON.stringify(plan, null, 2)}\n`);
        return;
    }

    const symbols = { create: '+', update: '~', delete: '-', unchanged: '=' } as const;
    for (const change of plan.changes) {
        if (change.action === 'unchanged' && !options.flags.has('--verbose')) continue;
        const fields = change.action === 'update' && change.fields.length > 0 ? ` (${change.fields.join(', ')})` : '';
        io.stdout(`${symbols[change.action]} ${change.type} ${change.key}${fields}\n`);
    }

    const { create, update, delete: remove, unchanged } = plan.summary;
    io.stdout(`Plan: ${create} to create, ${update} to update, ${remove} to delete, ${unchanged} unchanged.\n`);
}

async function runApply(api: ConfigApi, document: unknown, plan: PlanResult, options: Options, io: Io): Promise<number> {
    if (!hasChanges(plan)) {
        io.stdout('No changes. Nothing to apply.\n');
        return 0;
    }

    if (!options.flags.has('--auto-approve')) {
        if (!io.isTTY) {
            io.stderr('Refusing to apply without a terminal. Pass --auto-approve to apply in CI.\n');
            return 1;
        }
        io.stdout('Apply these changes? Only "yes" is accepted: ');
        if ((await io.readLine()).trim() !== 'yes') {
            io.stderr('Apply cancelled.\n');
            return 1;
        }
    }

    const result = await api.apply(document);
    if (options.flags.has('--json')) {
        io.stdout(`${JSON.stringify(result, null, 2)}\n`);
    } else {
        const { create, update, delete: remove } = result.summary;
        io.stdout(`Apply complete: ${create} created, ${update} updated, ${remove} deleted.\n`);
    }
    return 0;
}

async function runExport(api: ConfigApi, options: Options, io: Io): Promise<number> {
    const document = await api.export(options.teamId);
    const yaml = Bun.YAML.stringify(document, null, 2);
    const withSecrets = monitoringsWithRequestData(document);
    if (withSecrets.length > 0) {
        io.stderr(
            `Warning: ${withSecrets.join(', ')} contain HTTP headers or a body as plain text. ` +
                'Replace secret values with ${VARIABLE} before committing the file.\n',
        );
    }
    if (options.output) {
        await io.writeFile(options.output, yaml);
        io.stderr(`Wrote ${options.output}\n`);
    } else {
        io.stdout(yaml.endsWith('\n') ? yaml : `${yaml}\n`);
    }
    return 0;
}

function monitoringsWithRequestData(document: unknown): string[] {
    const monitorings = (document as { monitorings?: unknown }).monitorings;
    if (!Array.isArray(monitorings)) return [];

    return monitorings
        .filter((monitoring) => {
            const headers = monitoring?.http_headers;
            const hasHeaders = headers !== null && typeof headers === 'object' && Object.keys(headers).length > 0;
            return hasHeaders || (typeof monitoring?.http_body === 'string' && monitoring.http_body !== '');
        })
        .map((monitoring) => String(monitoring.key));
}

if (import.meta.main) {
    process.exitCode = await main(process.argv.slice(2), {
        env: process.env,
        fetch,
        stdout: (text) => process.stdout.write(text),
        stderr: (text) => process.stderr.write(text),
        isTTY: Boolean(process.stdin.isTTY),
        readLine: () => new Promise((resolve) => process.stdin.once('data', (data) => resolve(String(data)))),
        readFile: (path) => Bun.file(path).text(),
        writeFile: async (path, contents) => {
            await Bun.write(path, contents);
        },
    });
}
