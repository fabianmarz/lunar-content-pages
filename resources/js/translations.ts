export type Translations = Record<string, string>;

export interface LanguageOption {
    id: number;
    code: string;
    name: string | null;
    default: boolean;
}

// Empty values are dropped from the map rather than stored as '' — the same
// normalisation Lunar's TranslatedInput applies, so the server sees only
// languages that actually have content.
export const withTranslation = (map: Translations | undefined, code: string, value: string): Translations => {
    const next = { ...(map ?? {}) };

    if (value === '') {
        delete next[code];
    } else {
        next[code] = value;
    }

    return next;
};

export const isBlank = (value: string | undefined | null): boolean => value === undefined || value === null || value.trim() === '';

// Non-default languages whose page title is blank, in `languages` order. A blank slug is derived from
// the title on save, so only the title decides here. The server flag (`Page::missingLanguages`) also
// counts a blank stored slug; both agree after a save.
export const missingPageLanguages = (title: Translations | undefined, languages: LanguageOption[]): string[] =>
    languages.filter((language) => !language.default && isBlank(title?.[language.code])).map((language) => language.code);

// ISO 3166-1 alpha-2 region for a language code, for the panel's Flag. Mirrors the panel's own
// regionForLanguage (not exported to add-ons): a region subtag wins, bare codes use a
// representative region and default to the code itself. Unknown codes return ''.
const LANGUAGE_REGIONS: Record<string, string> = {
    ar: 'sa',
    cs: 'cz',
    da: 'dk',
    el: 'gr',
    en: 'gb',
    fa: 'ir',
    he: 'il',
    hi: 'in',
    ja: 'jp',
    ko: 'kr',
    sv: 'se',
    uk: 'ua',
    vi: 'vn',
    zh: 'cn',
};

export const regionForLanguage = (code: string): string => {
    const [language, region] = code.toLowerCase().replace('_', '-').split('-');
    const target = region ?? LANGUAGE_REGIONS[language] ?? language;

    return /^[a-z]{2}$/.test(target) ? target : '';
};
