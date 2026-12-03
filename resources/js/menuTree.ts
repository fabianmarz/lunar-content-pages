import { isBlank, type Translations } from './translations';

// Pure tree logic of the menu editor. Nothing here touches the DOM or the
// component state: every function works on plain nested arrays, so it can be
// reviewed (and later unit-tested) without a browser.

export type MenuItemType = 'link' | 'page' | 'product' | 'collection';

export interface MenuTarget {
    // Titles per language code; null when the target no longer exists.
    title: Translations | null;
    state: 'ok' | 'missing' | 'unpublished';
    hint: string | null;
}

export interface MenuNode {
    key: string;
    type: MenuItemType;
    linkable_id: number | null;
    label: Translations;
    url: Translations;
    new_tab: boolean;
    target: MenuTarget | null;
    children: MenuNode[];
}

export interface FlatMenuItem {
    key: string;
    parent_key: string | null;
    type: MenuItemType;
    linkable_id: number | null;
    label: Translations | null;
    url: Translations | null;
    new_tab: boolean;
}

export const emptyToNull = (map: Translations): Translations | null => (Object.keys(map).length > 0 ? map : null);

/**
 * Pre-order walk: a parent comes before its children, siblings keep their array order.
 * The position of an item in this list is the `N` of the server's `items.N.*` errors.
 */
export const flatten = (nodes: MenuNode[], parentKey: string | null = null): FlatMenuItem[] =>
    nodes.flatMap((node) => [
        {
            key: node.key,
            parent_key: parentKey,
            type: node.type,
            linkable_id: node.linkable_id,
            label: emptyToNull(node.label),
            url: node.type === 'link' ? emptyToNull(node.url) : null,
            new_tab: node.new_tab,
        },
        ...flatten(node.children, node.key),
    ]);

/** Key to flat index, in the same order as `flatten`, to map `items.N.*` errors back to rows. */
export const indexByKey = (nodes: MenuNode[]): Map<string, number> => {
    const map = new Map<string, number>();
    let index = 0;

    const walk = (list: MenuNode[]): void => {
        for (const node of list) {
            map.set(node.key, index++);
            walk(node.children);
        }
    };

    walk(nodes);

    return map;
};

export const findNode = (nodes: MenuNode[], key: string): MenuNode | undefined => {
    for (const node of nodes) {
        if (node.key === key) {
            return node;
        }

        const found = findNode(node.children, key);

        if (found) {
            return found;
        }
    }

    return undefined;
};

/** Removes the node (and its subtree) in place and returns it. */
export const removeNode = (nodes: MenuNode[], key: string): MenuNode | undefined => {
    const index = nodes.findIndex((node) => node.key === key);

    if (index !== -1) {
        return nodes.splice(index, 1)[0];
    }

    for (const node of nodes) {
        const removed = removeNode(node.children, key);

        if (removed) {
            return removed;
        }
    }

    return undefined;
};

/** Inserts in place; a missing parent or an out-of-range index appends. Returns whether it was inserted. */
export const insertNode = (nodes: MenuNode[], parentKey: string | null, node: MenuNode, index: number): boolean => {
    const siblings = parentKey === null ? nodes : findNode(nodes, parentKey)?.children;

    if (!siblings) {
        return false;
    }

    siblings.splice(Math.max(0, Math.min(index, siblings.length)), 0, node);

    return true;
};

/**
 * Moves a node in place. `index` is the position among the TARGET siblings AFTER the node was
 * taken out, which is also the number of siblings that end up before it. A move into the node's
 * own subtree is refused (nothing changes); so is an unknown key or parent.
 */
export const moveNode = (nodes: MenuNode[], key: string, parentKey: string | null, index: number): boolean => {
    const node = findNode(nodes, key);

    if (!node) {
        return false;
    }

    if (parentKey !== null && (parentKey === key || findNode(node.children, parentKey))) {
        return false;
    }

    if (parentKey !== null && !findNode(nodes, parentKey)) {
        return false;
    }

    removeNode(nodes, key);

    return insertNode(nodes, parentKey, node, index);
};

/** 0 for a leaf, 1 for a node with only leaf children, and so on. */
export const subtreeHeight = (node: MenuNode): number =>
    node.children.length === 0 ? 0 : 1 + Math.max(...node.children.map(subtreeHeight));

/** `listDepth` is 0 for the root list. The dropped subtree must still end within `maxDepth` levels. */
export const canDrop = (listDepth: number, node: MenuNode, maxDepth: number): boolean =>
    listDepth + subtreeHeight(node) + 1 <= maxDepth;

export const countNodes = (nodes: MenuNode[]): number => nodes.reduce((sum, node) => sum + 1 + countNodes(node.children), 0);

export const walkNodes = (nodes: MenuNode[], visit: (node: MenuNode) => void): void => {
    for (const node of nodes) {
        visit(node);
        walkNodes(node.children, visit);
    }
};

/**
 * Whether the item has no text in `code` (explicit code, never a fallback). Mirrors the definition in
 * 22-CONTEXT; the page flag lives in `Page::missingLanguages` (PHP). A missing target is not a translation gap.
 */
export const isMissingLanguage = (node: MenuNode, code: string): boolean => {
    if (node.target?.state === 'missing') {
        return false;
    }

    if (node.type === 'link') {
        return isBlank(node.label[code]) || isBlank(node.url[code]);
    }

    return isBlank(node.label[code]) && isBlank(node.target?.title?.[code]);
};

export const countMissingLanguage = (nodes: MenuNode[], code: string): number => {
    let count = 0;

    walkNodes(nodes, (node) => {
        if (isMissingLanguage(node, code)) {
            count++;
        }
    });

    return count;
};

let keyCounter = 0;

/** Temp key for an item that has no id yet; unique within the page, well under the 64 character limit. */
export const nextKey = (): string => `new-${++keyCounter}`;

export const createLinkNode = (label: Translations, url: Translations, newTab: boolean): MenuNode => ({
    key: nextKey(),
    type: 'link',
    linkable_id: null,
    label: { ...label },
    url: { ...url },
    new_tab: newTab,
    target: null,
    children: [],
});

export const createTargetNode = (type: Exclude<MenuItemType, 'link'>, linkableId: number, target: MenuTarget): MenuNode => ({
    key: nextKey(),
    type,
    linkable_id: linkableId,
    label: {},
    url: {},
    new_tab: false,
    target,
    children: [],
});

/** Deep copy that also works on reactive proxies (JSON, which is what Inertia sends anyway). */
export const cloneTree = (nodes: MenuNode[]): MenuNode[] => JSON.parse(JSON.stringify(nodes)) as MenuNode[];

const sortedMap = (map: Translations): Translations =>
    Object.fromEntries(Object.entries(map).sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0)));

const contentOf = (nodes: MenuNode[]): unknown[] =>
    nodes.map((node) => [
        node.type,
        node.linkable_id,
        sortedMap(node.label),
        node.type === 'link' ? sortedMap(node.url) : null,
        node.new_tab,
        contentOf(node.children),
    ]);

/**
 * Stable string of what would be saved, independent of item keys (ids change on every save) and
 * of the order translations were typed in: equal signatures mean the same menu, nothing to save.
 */
export const treeSignature = (nodes: MenuNode[]): string => JSON.stringify(contentOf(nodes));

/** Depth of the list that holds the children of `parentKey` (0 for the root list). */
export const listDepthOf = (nodes: MenuNode[], parentKey: string | null): number => {
    if (parentKey === null) {
        return 0;
    }

    const walk = (list: MenuNode[], depth: number): number => {
        for (const node of list) {
            if (node.key === parentKey) {
                return depth + 1;
            }

            const found = walk(node.children, depth + 1);

            if (found !== -1) {
                return found;
            }
        }

        return -1;
    };

    return walk(nodes, 0);
};

/**
 * Client-side feedback only, mirroring `LunarContentPages\Support\MenuUrl::isSafe`: the server decides.
 * Root-relative, `#` and `?` anchors, http(s) with a host, mailto: and tel:. No whitespace or
 * control characters, no backslash, no protocol-relative `//`.
 */
export const looksSafeUrl = (url: string): boolean => {
    // eslint-disable-next-line no-control-regex
    if (url === '' || /[\x00-\x20\x7f]/.test(url) || url.includes('\\') || url.startsWith('//')) {
        return false;
    }

    if (url[0] === '/' || url[0] === '#' || url[0] === '?') {
        return true;
    }

    const match = /^([a-z][a-z0-9+.-]*):/i.exec(url);

    if (!match) {
        return false;
    }

    const scheme = match[1].toLowerCase();

    if (scheme === 'mailto' || scheme === 'tel') {
        return url.length > scheme.length + 1;
    }

    if (scheme === 'http' || scheme === 'https') {
        try {
            return new URL(url).hostname !== '';
        } catch {
            return false;
        }
    }

    return false;
};
