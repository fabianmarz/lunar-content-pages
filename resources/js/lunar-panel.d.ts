import type { Component } from 'vue';

declare global {
    interface Window {
        /**
         * Consumer-registered custom block editors, keyed by the editor name a
         * Block class returns from `editor()`. Write to this from your own
         * panel bundle; lookups happen lazily at render time.
         */
        LunarContentPagesEditors?: Record<string, Component>;
        /**
         * Consumer-registered field renderers, keyed by field type. Same
         * contract as LunarContentPagesEditors, one level down.
         */
        LunarContentPagesFieldTypes?: Record<string, Component>;
        LunarPanel: {
            registerPages(pages: Record<string, Component>): void;
            registerComponents(namespace: string, components: Record<string, Component>): void;
            resolveExtensionComponent?(name: string): Component | undefined;
        };
    }
}

export {};
