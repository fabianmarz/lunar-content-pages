<?php

namespace LunarContentPages\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lunar\Panel\Facades\Panel;
use LunarContentPages\Http\Requests\MenuStoreRequest;
use LunarContentPages\Models\Menu;
use LunarContentPages\Models\NavigationItem;
use LunarContentPages\Support\Languages;
use LunarContentPages\Support\MenuEditorPayload;

class MenuController
{
    public function index(Request $request): Response
    {
        $resolver = Panel::resolveExtensions('cms.menus.index');

        $menus = Menu::query()
            ->withCount('items')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $menus->setCollection($menus->getCollection()->map(fn (Menu $menu): array => [
            'id' => $menu->id,
            'name' => $menu->name,
            'handle' => $menu->handle,
            'items_count' => $menu->items_count,
            'edit_url' => route('panel.cms.menus.edit', $menu),
            '_actions' => $resolver->resolveRowActionUrls($menu),
        ]));

        return Inertia::render('cms::Menus/Index', [
            'menus' => $menus,
            'tableActions' => $resolver->getActions(),
            'columns' => $resolver->mergeAndOrderColumns([
                [
                    'key' => 'name',
                    'label' => __('cms::cms.column_title'),
                    'width' => 'minmax(0,1.6fr)',
                ],
                [
                    'key' => 'handle',
                    'label' => __('cms::cms.column_handle'),
                    'width' => 'minmax(0,1.2fr)',
                ],
                [
                    'key' => 'items_count',
                    'label' => __('cms::cms.column_items'),
                    'width' => '110px',
                ],
            ]),
            'urls' => [
                'index' => route('panel.cms.menus.index'),
                'create' => route('panel.cms.menus.create'),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('cms::Menus/Edit', [
            'menu' => null,
            'items' => [],
            'pages' => [],
            'languages' => Languages::all(),
            'maxDepth' => Menu::MAX_DEPTH,
            'urls' => [
                'store' => route('panel.cms.menus.store'),
                'index' => route('panel.cms.menus.index'),
            ],
        ]);
    }

    public function store(MenuStoreRequest $request): RedirectResponse
    {
        $menu = Menu::create($request->validated());

        return redirect()
            ->route('panel.cms.menus.edit', $menu)
            ->with('success', __('cms::cms.menu_created'));
    }

    public function edit(Menu $menu): Response
    {
        return Inertia::render('cms::Menus/Edit', [
            'menu' => [
                'id' => $menu->id,
                'name' => $menu->name,
                'handle' => $menu->handle,
                'revision' => $menu->revision,
            ],
            'items' => MenuEditorPayload::for($menu),
            'pages' => MenuEditorPayload::pages(),
            'languages' => Languages::all(),
            'maxDepth' => Menu::MAX_DEPTH,
            'urls' => [
                'tree' => route('panel.cms.menus.tree', $menu),
                'destroy' => route('panel.cms.menus.destroy', $menu),
                'index' => route('panel.cms.menus.index'),
                'targetSearch' => route('panel.cms.link-targets'),
            ],
        ]);
    }

    public function destroy(Menu $menu): RedirectResponse
    {
        DB::transaction(function () use ($menu): void {
            NavigationItem::query()->where('menu_id', $menu->id)->delete();
            $menu->delete();
        });

        return redirect()
            ->route('panel.cms.menus.index')
            ->with('success', __('cms::cms.menu_deleted'));
    }
}
