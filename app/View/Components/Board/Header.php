<?php

namespace App\View\Components\Board;

use App\Models\Department;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Header extends Component
{
    public function __construct(private ?array $departments = null, public array $boardQuery = []) {}

    public function render(): View
    {
        return view('components.board.header', [
            'departments' => $this->departments ?? Department::where('is_active', true)
                ->orderBy('sort_order')->pluck('name', 'slug'),
            'section' => match (true) {
                request()->routeIs('candidates.*', 'candidate.profile.preview') => 'candidates',
                request()->routeIs('companies.*', 'employer.companies.preview') => 'companies',
                request()->routeIs('help.*', 'guest.support.*', 'safety') => 'help',
                request()->routeIs('info.*') => 'information',
                request()->routeIs('employers', 'pricing') => 'employers',
                default => 'jobs',
            },
        ]);
    }
}
