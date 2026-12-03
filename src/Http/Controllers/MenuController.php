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
        $resolver = Panel::resolveExtensions('content.menus.index');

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
            'edit_url' => route('panel.content.menus.edit', $menu),
            '_actions' => $resolver->resolveRowActionUrls($menu),
        ]));

        return Inertia::render('content-pages::Menus/Index', [
            'menus' => $menus,
            'tableActions' => $resolver->getActions(),
            'columns' => $resolver->mergeAndOrderColumns([
                [
                    'key' => 'name',
                    'label' => __('content-pages::pages.column_title'),
                    'width' => 'minmax(0,1.6fr)',
                ],
                [
                    'key' => 'handle',
                    'label' => __('content-pages::pages.column_handle'),
                    'width' => 'minmax(0,1.2fr)',
                ],
                [
                    'key' => 'items_count',
                    'label' => __('content-pages::pages.column_items'),
                    'width' => '110px',
                ],
            ]),
            'urls' => [
                'index' => route('panel.content.menus.index'),
                'create' => route('panel.content.menus.create'),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('content-pages::Menus/Edit', [
            'menu' => null,
            'items' => [],
            'pages' => [],
            'languages' => Languages::all(),
            'maxDepth' => Menu::MAX_DEPTH,
            'urls' => [
                'store' => route('panel.content.menus.store'),
                'index' => route('panel.content.menus.index'),
            ],
        ]);
    }

    public function store(MenuStoreRequest $request): RedirectResponse
    {
        $menu = Menu::create($request->validated());

        return redirect()
            ->route('panel.content.menus.edit', $menu)
            ->with('success', __('content-pages::pages.menu_created'));
    }

    public function edit(Menu $menu): Response
    {
        return Inertia::render('content-pages::Menus/Edit', [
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
                'tree' => route('panel.content.menus.tree', $menu),
                'destroy' => route('panel.content.menus.destroy', $menu),
                'index' => route('panel.content.menus.index'),
                'targetSearch' => route('panel.content.link-targets'),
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
            ->route('panel.content.menus.index')
            ->with('success', __('content-pages::pages.menu_deleted'));
    }
}
