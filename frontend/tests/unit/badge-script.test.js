import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { describe, expect, test } from 'bun:test';

const scriptPath = process.env.BADGE_SCRIPT_PATH ?? new URL('../../../public/js/badge.js', import.meta.url);
const script = readFileSync(scriptPath, 'utf8');

class Element {
    constructor(tagName) {
        this.tagName = tagName;
        this.children = [];
        this.attributes = {};
        this.dataset = {};
        this.className = '';
        this.textContent = '';
    }

    appendChild(child) {
        this.children.push(child);
        return child;
    }

    replaceChildren(child) {
        this.children = [child];
    }

    setAttribute(name, value) {
        this.attributes[name] = value;
    }

    getAttribute(name) {
        return this.attributes[name];
    }
}

function render({ language, pageLanguage = 'en', incidents = 1, data = {}, legacyEmbed = false } = {}) {
    const container = new Element('div');
    container.dataset = {
        monitoring: 'test-monitoring',
        range: '90',
        theme: 'light',
        size: 'regular',
        layout: 'rich',
        ...(legacyEmbed ? {} : language ? { language } : {}),
    };
    const apiData = {
        name: 'Example <img src=x onerror=alert(1)>',
        status: 'up',
        checked_at: '2025-03-04T12:00:00Z',
        uptime: { '90_days': 99.5 },
        incidents: { '90_days': incidents },
        ssl: { expires_at: '2025-08-01T12:00:00Z' },
        domain: { expires_at: '2026-02-01T12:00:00Z' },
        ...data,
    };
    const document = {
        documentElement: { lang: pageLanguage },
        head: new Element('head'),
        currentScript: { src: 'https://webguard.example/badge.js' },
        querySelectorAll: () => [container],
        getElementById: () => null,
        createElement: (tagName) => new Element(tagName),
    };

    runInNewContext(script, {
        document,
        URL,
        Set,
        Array,
        Number,
        Intl,
        Date,
        encodeURIComponent,
        console: { error() {} },
        setInterval() {},
        fetch: async () => ({ ok: true, json: async () => apiData }),
    });

    return new Promise((resolve) => setTimeout(() => resolve(container.children[0]), 0));
}

function textContent(element) {
    return element.textContent + element.children.map(textContent).join('');
}

describe('public badge script', () => {
    test.each([
        [0, '0 incidents in 90 days'],
        [1, '1 incident in 90 days'],
        [2, '2 incidents in 90 days'],
    ])('formats %i English incidents correctly', async (incidents, expected) => {
        const badge = await render({ language: 'en', incidents });
        expect(textContent(badge)).toContain(expected);
    });

    test.each([
        [0, '0 Vorfälle in den letzten 90 Tagen'],
        [1, '1 Vorfall in den letzten 90 Tagen'],
        [2, '2 Vorfälle in den letzten 90 Tagen'],
    ])('formats %i German incidents correctly', async (incidents, expected) => {
        const badge = await render({ language: 'de-DE', pageLanguage: 'en', incidents });
        expect(textContent(badge)).toContain(expected);
    });

    test('uses the element language before the page language and accepts regional forms', async () => {
        for (const language of ['de', 'DE', 'de_AT']) {
            const badge = await render({ language, pageLanguage: 'en' });
            expect(textContent(badge)).toContain('1 Vorfall');
            expect(badge.attributes['aria-label']).toBe('Example <img src=x onerror=alert(1)> SLA-Status');
        }

        expect(textContent(await render({ language: 'fr', pageLanguage: 'de' }))).toContain('1 Vorfall');
        expect(textContent(await render({ language: 'fr', pageLanguage: 'fr' }))).toContain('1 incident');
        expect(textContent(await render({ pageLanguage: 'de-DE' }))).toContain('1 Vorfall');
    });

    test('keeps existing embeds working and formats dates in the selected language', async () => {
        const english = await render({ legacyEmbed: true, pageLanguage: 'en' });
        const german = await render({ legacyEmbed: true, pageLanguage: 'de_AT' });

        expect(textContent(english)).toContain('Last checked Mar 4, 2025');
        expect(textContent(german)).toContain('Zuletzt geprüft 4. März 2025');
        expect(textContent(english)).toContain('UP · 99.50% uptime');
        expect(textContent(german)).toContain('Online · 99,50\u00a0% Verfügbarkeit');
        expect(textContent(english)).toContain('SSL valid until Aug 1, 2025Domain valid until Feb 1, 2026');
        expect(textContent(german)).toContain('SSL gültig bis 1. Aug. 2025Domain gültig bis 1. Feb. 2026');
        expect(english.attributes['aria-label']).toBe('Example <img src=x onerror=alert(1)> SLA status');
        expect(english.children.some((child) => child.tagName === 'img')).toBe(false);
    });
});
