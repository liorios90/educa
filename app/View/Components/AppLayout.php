<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    public const OPEN_SIDEBAR_SESSION_KEY = 'sidebar_open_on_entry';

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.app', [
            'openSidebarOnEntry' => (bool) session()->pull(self::OPEN_SIDEBAR_SESSION_KEY),
        ]);
    }
}
