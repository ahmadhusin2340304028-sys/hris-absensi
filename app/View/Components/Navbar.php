<?php

namespace App\View\Components;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\View\Component;

class Navbar extends Component
{
    public ?User $user;

    public int $unreadCount = 0;

    public Collection $notifications;

    public function __construct()
    {
        $this->user = auth()->user();
        $this->notifications = collect();

        if ($this->user) {
            $this->unreadCount = $this->user->unreadNotifications()->count();
            $this->notifications = $this->user->notifications()->latest()->limit(6)->get();
        }
    }

    public function render(): View
    {
        return view('components.navbar');
    }
}
