import IndexPage from './pages/Index.vue';
import FormPage from './pages/Form.vue';
import MenusIndexPage from './pages/menus/Index.vue';
import MenusEditPage from './pages/menus/Edit.vue';
import RepeaterField from './components/fields/RepeaterField.vue';
import { registerFieldType } from './components/fields';

// Registered here, not in the field index: the repeater renders BlockFields, which imports the index.
registerFieldType('repeater', RepeaterField);

// The add-on shares the panel's compiled stylesheet: a utility class only
// exists if the panel's own build emitted it. These rules cover the custom
// sizes/spacings/states we use that the panel doesn't ship — scoped to our
// markup via the cms-* wrapper and arbitrary-value class names we invented.
const styles = `
/* text sizes the panel doesn't emit */
.text-\\[13px\\]{font-size:13px}.text-\\[12\\.5px\\]{font-size:12.5px}
.text-\\[12px\\]{font-size:12px}.text-\\[11\\.5px\\]{font-size:11.5px}
.text-\\[11px\\]{font-size:11px}.text-\\[10px\\]{font-size:10px}
/* spacing/size utilities not in the panel build */
.px-2\\.5{padding-inline:.625rem}.py-1\\.5{padding-block:.375rem}
.py-2\\.5{padding-block:.625rem}.mt-2\\.5{margin-top:.625rem}.mt-3\\.5{margin-top:.875rem}
.min-w-40{min-width:10rem}.w-64{width:16rem}.w-16{width:4rem}.h-16{height:4rem}
.space-y-2>:not([hidden])~:not([hidden]){margin-top:.5rem}
.space-y-4>:not([hidden])~:not([hidden]){margin-top:1rem}
.h-\\[28px\\]{height:28px}.tracking-\\[-0\\.01em\\]{letter-spacing:-.01em}
.max-w-\\[1400px\\]{max-width:1400px}.max-w-\\[640px\\]{max-width:640px}
/* state variants on our elements */
.hover\\:text-ink-900:hover{color:var(--color-ink-900)}
.hover\\:text-ink-700:hover{color:var(--color-ink-700)}
.hover\\:text-danger:hover{color:var(--color-danger)}
.hover\\:border-ink-300:hover{border-color:var(--color-ink-300)}
.hover\\:bg-surface-2:hover{background:var(--color-surface-2)}
.hover\\:bg-surface\\/60:hover{background:color-mix(in srgb,var(--color-surface) 60%,transparent)}
.focus-visible\\:opacity-100:focus-visible,.hover\\:opacity-100:hover{opacity:1}
.active\\:cursor-grabbing:active{cursor:grabbing}
@media(min-width:640px){.sm\\:px-5{padding-inline:1.25rem}}
@media(min-width:1024px){.lg\\:top-\\[60px\\]{top:60px}.lg\\:grid{display:grid}
.lg\\:grid-cols-\\[minmax\\(0\\,1fr\\)_320px\\]{grid-template-columns:minmax(0,1fr) 320px}
.lg\\:grid-cols-\\[320px_minmax\\(0\\,1fr\\)\\]{grid-template-columns:320px minmax(0,1fr)}
.lg\\:px-7{padding-inline:1.75rem}.lg\\:sticky{position:sticky}
.cms-menu-sticky{max-height:calc(100vh - 76px);overflow-y:auto}}
/* component pieces */
.cms-url-row{display:flex;align-items:center;gap:.5rem;min-width:0}
.cms-url-locale{flex:none;border:1px solid var(--color-line-strong);border-radius:4px;padding:0 .35rem;font-size:10px;line-height:1.1rem;text-transform:uppercase;color:var(--color-ink-500)}
.cms-url-link{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;color:var(--color-ink-500)}
.cms-url-link:hover{color:var(--color-ink-900);text-decoration:underline}
.tracking-wide{letter-spacing:.025em}.break-all{word-break:break-all}
.cms-section:first-child{padding-top:.25rem}.cms-section:last-child{border-bottom:0;padding-bottom:1.75rem}
.mb-1\\.5{margin-bottom:.375rem}
.cms-block-add{position:absolute;bottom:-10px;left:50%;transform:translateX(-50%);z-index:10;opacity:0;transition:opacity .1s}
.cms-block:hover .cms-block-add,.cms-block-add:focus-visible{opacity:1}
.cms-menu{min-width:10rem}
.cms-tree-nested{margin-left:1.5rem;border-left:1px solid var(--color-line-strong)}
.cms-tree-nested:empty{min-height:10px}
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.cms-menu-pages{max-height:18rem;overflow-y:auto}
.cms-menu-chip,.cms-missing-chip{display:inline-flex;flex:none;align-items:center;gap:.25rem;border:1px solid var(--color-line-strong);border-radius:4px;padding:0 .35rem;font-size:10.5px;line-height:1.1rem;color:var(--color-ink-500)}
.cms-menu-row:hover{background:var(--color-surface-2)}
.cms-menu-row-error{box-shadow:inset 3px 0 0 var(--color-danger)}
.cms-tree-denied{outline:2px dashed var(--color-danger);outline-offset:-2px;cursor:not-allowed}
.cms-block .tiptap{min-height:6rem;outline:none}
.cms-block .tiptap p{margin:0 0 .5em}
.cms-block .tiptap h2{font-size:1.15rem;font-weight:600;margin:.6em 0 .3em}
.cms-block .tiptap h3{font-size:1rem;font-weight:600;margin:.6em 0 .3em}
.cms-block .tiptap ul,.cms-block .tiptap ol{padding-left:1.25em;margin:0 0 .5em}
.cms-block .tiptap ul{list-style:disc}.cms-block .tiptap ol{list-style:decimal}
.cms-block .tiptap blockquote{border-left:3px solid var(--color-line-strong);padding-left:.75em;margin:0 0 .5em;color:var(--color-ink-500)}
.cms-block .tiptap a{text-decoration:underline}
`;

const styleEl = document.createElement('style');
styleEl.textContent = styles;
document.head.appendChild(styleEl);

// Registration must be eager: the panel resolves the initial page on
// DOMContentLoaded, so anything deferred to booting() runs too late.
window.LunarPanel.registerPages({
    'cms::Pages/Index': IndexPage,
    'cms::Pages/Form': FormPage,
    'cms::Menus/Index': MenusIndexPage,
    'cms::Menus/Edit': MenusEditPage,
});

