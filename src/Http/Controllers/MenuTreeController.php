<?php

namespace LunarContentPages\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use LunarContentPages\Http\Requests\MenuTreeRequest;
use LunarContentPages\Models\Menu;
use LunarContentPages\Models\NavigationItem;

class MenuTreeController
{
    public function update(MenuTreeRequest $request, Menu $menu): RedirectResponse
    {
        $data = $request->validated();

        $saved = DB::transaction(function () use ($data, $menu): bool {
            // One conditional update is both the revision check and the bump: it takes the row lock,
            // so a concurrent save either waits and then matches no row, or runs first.
            $claimed = Menu::query()
                ->whereKey($menu->getKey())
                ->where('revision', (int) $data['revision'])
                ->increment('revision', 1, [
                    'name' => $data['name'],
                    'handle' => $data['handle'],
                ]);

            if ($claimed === 0) {
                return false;
            }

            NavigationItem::query()->where('menu_id', $menu->id)->delete();

            $byParent = [];

            foreach ($data['items'] as $item) {
                $byParent[$item['parent_key'] ?? ''][] = $item;
            }

            $insert = function (string $parentKey, ?int $parentId) use (&$insert, $byParent, $menu): void {
                foreach ($byParent[$parentKey] ?? [] as $position => $item) {
                    $isLink = $item['type'] === 'link';

                    $created = NavigationItem::create([
                        'menu_id' => $menu->id,
                        'parent_id' => $parentId,
                        'position' => $position,
                        'type' => $item['type'],
                        'linkable_type' => $isLink ? null : $item['type'],
                        'linkable_id' => $isLink ? null : $item['linkable_id'],
                        'label' => $item['label'] ?? null,
                        'url' => $isLink ? ($item['url'] ?? null) : null,
                        'new_tab' => (bool) ($item['new_tab'] ?? false),
                    ]);

                    $insert($item['key'], $created->id);
                }
            };

            $insert('', null);

            return true;
        });

        $redirect = redirect()->route('panel.content.menus.edit', $menu);

        return $saved
            ? $redirect->with('success', __('content-pages::pages.menu_saved'))
            : $redirect->with('error', __('content-pages::pages.menu_conflict'));
    }
}
