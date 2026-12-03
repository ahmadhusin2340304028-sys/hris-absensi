<?php

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Component;

class Sidebar extends Component
{
    /** @var array<int, array{title: string, items: array<int, array<string, mixed>>}> */
    public array $groups = [];

    public function __construct()
    {
        $role = auth()->user()?->role?->value;

        foreach (config('menu', []) as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                $roles = $item['roles'] ?? ['*'];

                if (! in_array('*', $roles, true) && ! in_array($role, $roles, true)) {
                    continue;
                }

                $available = Route::has($item['route']);

                $items[] = [
                    'label' => $item['label'],
                    'icon' => $item['icon'],
                    'url' => $available ? route($item['route']) : null,
                    'active' => $available && request()->routeIs($item['active'] ?? $item['route']),
                ];
            }

            if ($items !== []) {
                $this->groups[] = ['title' => $group['title'], 'items' => $items];
            }
        }
    }

    public function render(): View
    {
        return view('components.sidebar');
    }
}
