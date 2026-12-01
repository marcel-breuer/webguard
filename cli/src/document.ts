export type ConfigDocument = Record<string, unknown>;

const KEY_PATTERN = /^[a-z0-9][a-z0-9_-]{0,63}$/;
const VARIABLE_PATTERN = /\$\{([A-Za-z_][A-Za-z0-9_]*)\}/g;

export type Env = Record<string, string | undefined>;

/** Replaces ${VAR} in every string value. Errors name the variable, never a value. */
export function substitute(value: unknown, env: Env): unknown {
    if (typeof value === 'string') {
        return value.replace(VARIABLE_PATTERN, (_match, name: string) => {
            const replacement = env[name];
            if (replacement === undefined) {
                throw new Error(`Missing environment variable ${name}`);
            }
            return replacement;
        });
    }
    if (Array.isArray(value)) {
        return value.map((item) => substitute(item, env));
    }
    if (isObject(value)) {
        return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, substitute(item, env)]));
    }
    return value;
}

/** Local checks that need no server round trip. Returns error messages keyed by path. */
export function validateDocument(doc: unknown): string[] {
    if (!isObject(doc)) {
        return ['document must be an object'];
    }

    const errors: string[] = [];
    if (doc.version !== 1) errors.push('version must be 1');
    if (doc.prune !== undefined && typeof doc.prune !== 'boolean') errors.push('prune must be a boolean');

    const groupKeys = new Set<string>();
    for (const type of ['groups', 'monitorings'] as const) {
        const entries = doc[type];
        if (entries === undefined) continue;
        if (!Array.isArray(entries)) {
            errors.push(`${type} must be an array`);
            continue;
        }

        const seen = new Set<string>();
        entries.forEach((entry, index) => {
            const path = `${type}.${index}`;
            if (!isObject(entry)) {
                errors.push(`${path} must be an object`);
                return;
            }
            if (typeof entry.key !== 'string' || !KEY_PATTERN.test(entry.key)) {
                errors.push(`${path}.key must match ${KEY_PATTERN.source}`);
                return;
            }
            if (seen.has(entry.key)) errors.push(`${path}.key "${entry.key}" is duplicated`);
            seen.add(entry.key);
            if (type === 'groups') groupKeys.add(entry.key);
        });
    }

    const monitorings = Array.isArray(doc.monitorings) ? doc.monitorings : [];
    monitorings.forEach((monitoring, index) => {
        if (!isObject(monitoring) || monitoring.groups === undefined) return;
        if (!Array.isArray(monitoring.groups)) {
            errors.push(`monitorings.${index}.groups must be an array`);
            return;
        }
        for (const group of monitoring.groups) {
            if (typeof group !== 'string' || !groupKeys.has(group)) {
                errors.push(`monitorings.${index}.groups references unknown group "${String(group)}"`);
            }
        }
    });

    return errors;
}

function isObject(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
