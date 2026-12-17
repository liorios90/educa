<?php

namespace App\Http\Controllers;

use App\Auth\ClaseDelHorario;
use App\Models\NavigationItem;
use App\Navigation\HubGuide;
use App\Navigation\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NavigationHubController extends Controller
{
    public function __construct(private ClaseDelHorario $claseHorario) {}

    public function show(Request $request, NavigationItem $navigationItem): View|RedirectResponse
    {
        abort_unless($navigationItem->displaysAsScreen() && $navigationItem->parent_id === null && $navigationItem->is_active, 404);

        $user = $request->user();
        abort_unless($user !== null && $navigationItem->isVisibleTo($user), 404);

        if ($navigationItem->label === 'Insumos' && $request->filled('aula') && $request->filled('asignatura')) {
            $recordada = $this->claseHorario->recordar(
                $user,
                $request->integer('aula'),
                $request->integer('asignatura'),
            );

            if ($recordada) {
                return redirect()->route('navigation.hub', $navigationItem);
            }
        }

        $navigationItem->load(['roles', 'children.roles']);

        $navigation = app(Navigation::class);
        $buttons = $navigationItem->children
            ->filter(fn (NavigationItem $child): bool => $child->is_active
                && $navigation->linksWithoutParameters($child->route_name)
                && $child->isVisibleTo($user))
            ->values();

        return view('navigation.hub', [
            'item' => $navigationItem,
            'intro' => HubGuide::intro($navigationItem->label),
            'sections' => HubGuide::sections($buttons),
        ]);
    }
}
