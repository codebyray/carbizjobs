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
                request()->routeIs('companies.*', 'employer.companies.preview') => 'companies',
                request()->routeIs('help.*') => 'help',
                request()->routeIs('employers') => 'employers',
                default => 'jobs',
            },
        ]);
    }
}
