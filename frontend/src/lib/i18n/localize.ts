export type TranslationMessages = Record<string, string>;

export interface LocalizeOptions {
    locale: string;
    messages: TranslationMessages;
}

export type TranslationReplacements = Record<string, string | number>;

function interpolate(template: string, replacements: TranslationReplacements): string {
    return template.replace(/:([A-Za-z0-9_]+)/g, (_, key: string) => String(replacements[key] ?? `:${key}`));
}

export function translate(value: string, locale: string, messages: TranslationMessages = {}): string {
    if (locale === "en") return messages[value] ?? value;

    const leading = value.match(/^\s*/)?.[0] ?? "";
    const trailing = value.match(/\s*$/)?.[0] ?? "";
    const content = value.trim();
    const translated = messages[content] ?? content;

    return `${leading}${translated}${trailing}`;
}

export function localized(
    template: string,
    replacements: TranslationReplacements = {},
    locale: string,
    messages: TranslationMessages = {},
): string {
    return interpolate(translate(template, locale, messages), replacements);
}

const sourceText = new WeakMap<Node, string>();
const sourceAttributes = new WeakMap<Element, Map<string, string>>();
let sourceTitle: string | null = null;

function localizeTextNode(node: Node, options: LocalizeOptions): void {
    const currentValue = node.nodeValue ?? "";
    const sourceValue = sourceText.get(node);
    const value = sourceValue === undefined || (currentValue !== sourceValue && currentValue !== translate(sourceValue, options.locale, options.messages))
        ? currentValue
        : sourceValue;

    sourceText.set(node, value);

    const translated = translate(value, options.locale, options.messages);

    if (translated !== node.nodeValue) node.nodeValue = translated;
}

function localizeElement(element: Element, options: LocalizeOptions): void {
    if (element.closest("pre, code, script, style")) return;

    for (const attribute of ["aria-label", "placeholder", "title"]) {
        const currentValue = element.getAttribute(attribute);

        if (currentValue === null) continue;

        const attributes = sourceAttributes.get(element) ?? new Map<string, string>();
        const sourceValue = attributes.get(attribute);
        const value = sourceValue === undefined || (currentValue !== sourceValue && currentValue !== translate(sourceValue, options.locale, options.messages))
            ? currentValue
            : sourceValue;

        attributes.set(attribute, value);
        sourceAttributes.set(element, attributes);

        const translated = translate(value, options.locale, options.messages);

        if (translated !== currentValue) element.setAttribute(attribute, translated);
    }

    for (const child of element.childNodes) {
        if (child.nodeType === Node.TEXT_NODE) {
            localizeTextNode(child, options);
        } else if (child.nodeType === Node.ELEMENT_NODE) {
            localizeElement(child as Element, options);
        }
    }
}

export function localize(node: HTMLElement, initialOptions: LocalizeOptions): { update(nextOptions: LocalizeOptions): void; destroy(): void } {
    let options = initialOptions;

    const observer = new MutationObserver((records) => {
        for (const record of records) {
            if (record.type === "characterData") {
                localizeTextNode(record.target, options);
                continue;
            }

            if (record.type === "attributes") {
                localizeElement(record.target as Element, options);
                continue;
            }

            for (const addedNode of record.addedNodes) {
                if (addedNode.nodeType === Node.TEXT_NODE) {
                    localizeTextNode(addedNode, options);
                } else if (addedNode.nodeType === Node.ELEMENT_NODE) {
                    localizeElement(addedNode as Element, options);
                }
            }
        }
    });

    const apply = (): void => {
        document.documentElement.lang = options.locale;

        localizeElement(node, options);
        sourceTitle ??= document.title;
        const translatedTitle = translate(sourceTitle, options.locale, options.messages);

        if (translatedTitle !== document.title) document.title = translatedTitle;
    };

    apply();
    observer.observe(node, {
        attributeFilter: ["aria-label", "placeholder", "title"],
        attributes: true,
        characterData: true,
        childList: true,
        subtree: true,
    });

    return {
        update(nextOptions: LocalizeOptions): void {
            options = nextOptions;
            apply();
        },
        destroy(): void {
            observer.disconnect();
        },
    };
}
