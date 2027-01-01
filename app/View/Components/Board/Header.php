<?php

namespace App\View\Components\Board;

use App\Support\JobReferenceData;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Header extends Component
{
    public function __construct(
        private ?array $departments = null,
        public array $boardQuery = [],
        private ?array $counts = null,
    ) {}

    public function render(): View
    {
        return view('components.board.header', [
            'departments' => $this->departments ?? JobReferenceData::filters()['departments'],
            'counts' => $this->counts ?? JobReferenceData::navigationCounts(),
            'section' => match (true) {
                request()->routeIs('for-candidates') => 'for-candidates',
                request()->routeIs('candidates.*', 'candidate.profile.preview') => 'candidates',
                request()->routeIs('events.*', 'employer.events.preview') => 'events',
                request()->routeIs('companies.*', 'employer.companies.preview') => 'companies',
                request()->routeIs('help.*', 'guest.support.*', 'safety', 'features.index') => 'help',
                request()->routeIs('info.*') => 'information',
                request()->routeIs('employers', 'pricing') => 'employers',
                default => 'jobs',
            },
        ]);
    }
}
