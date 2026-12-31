@php
    use App\Enums\NoticeTopic;
    use App\Models\CareerGoal;
    $room = $goals->count() < CareerGoal::LIMIT;
    $channels = collect(['inbox' => 'Inbox', 'mail' => 'Email'])->filter(fn ($label, $channel) => NoticeTopic::CareerDigest->enabled(auth()->user(), $channel));
@endphp
<x-employer.layout title="Career development">
    <div class="em-heading">
        <div>
            <h1>Career development</h1>
            <p>Track your goals, training and renewals. Only you can see this plan.</p>
        </div>
        @if ($editable)
            <div class="em-row" x-data>
                <button class="em-btn compact" aria-haspopup="dialog" @click="document.getElementById('training-new').showModal()">
                    <flux:icon.book-open class="size-4"/> Log training
                </button>
                @if ($room)
                    <button class="em-btn compact primary" aria-haspopup="dialog" @click="document.getElementById('goals-new').showModal()">
                        <flux:icon.plus class="size-4"/> Add goal
                    </button>
                @endif
            </div>
        @endif
    </div>
    <div class="em-stats">
        <div>Active goals<strong>{{ $active->count() }}</strong></div>
        <div>Goals completed<strong>{{ $finished->count() }}</strong></div>
        <div>Training hours<strong>{{ $hours }}</strong></div>
        <div>Renewals in 30 days<strong>{{ $renewals }}</strong></div>
    </div>
    <div class="development" x-data>
        <div class="development-column">
            <section class="portal-section" id="goals">
                <header class="portal-section-title">
                    <h2><flux:icon.flag class="size-5"/> Career goals</h2>
                    <small>{{ $goals->count() }} of {{ CareerGoal::LIMIT }}</small>
                </header>
                @forelse ($active as $goal)
                    @include('candidate.development-goal')
                @empty
                    <div class="em-empty">
                        <flux:icon.trophy/>
                        <h3>{{ $finished->isEmpty() ? 'What would you like to achieve?' : 'All goals completed' }}</h3>
                        <p>Choose a role or set a personal goal, like earning an ASE certification.</p>
                        @if ($editable && $room)
                            <button class="em-btn primary compact" @click="document.getElementById('goals-new').showModal()">Set a goal</button>
                        @endif
                    </div>
                @endforelse
                @if ($finished->isNotEmpty())
                    <details class="development-completed">
                        <summary>Completed goals ({{ $finished->count() }})</summary>
                        @foreach ($finished->sortByDesc('completed_on') as $goal)
                            @include('candidate.development-goal')
                        @endforeach
                    </details>
                @endif
                @unless ($room)<p class="development-row">Remove an old goal to make room for another.</p>@endunless
            </section>

            <section class="portal-section" id="training-history">
                <x-portal.section-title icon="book-open" title="Training history" :href="route('training.index')" action="Find training"/>
                @forelse ($records as $record)
                    <article class="development-row development-line">
                        <div>
                            <h3>{{ $record->title }}</h3>
                            @if ($record->provider)<p>{{ $record->provider }}</p>@endif
                            <small>{{ $record->completed_on->format('M j, Y') }}
                                @if ($record->hours) · {{ $record->hours }} {{ $record->hours === 1.0 ? 'hour' : 'hours' }} @endif
                            </small>
                        </div>
                        @if ($editable)
                            @include('candidate.development-actions', ['kind' => 'training', 'item' => $record])
                        @endif
                    </article>
                @empty
                    <div class="development-row">
                        <h3>No training logged yet</h3>
                        <p>Record a course, workshop or on-the-job training session you’ve completed.</p>
                    </div>
                @endforelse
                @if ($records->hasPages())
                    <div class="development-row">{{ $records->links('pagination::tailwind') }}</div>
                @endif
            </section>
        </div>

        <div class="development-column">
            <section class="portal-section" id="next-steps">
                <header class="portal-section-title"><h2><flux:icon.sparkles class="size-5"/> Recommended next steps</h2></header>
                <div class="development-row">
                    @if ($guides)
                        <form method="GET" action="{{ route('candidate.development.index') }}#next-steps" class="em-fields development-role">
                            <label>Explore a role
                                <select name="role" required>
                                    <option value="">Choose a role</option>
                                    @include('candidate.development-roles', ['chosen' => $selected])
                                </select>
                            </label>
                            <button class="em-btn compact">Show</button>
                        </form>
                    @endif
                    @if ($role)
                        <p>{{ $role['training'] }}</p>
                        @if ($suggestions)
                            <ul class="gap-ideas">
                                @foreach ($suggestions as $idea)
                                    <li>{{ $idea['label'] }}
                                        <small>{{ $idea['required'] ? 'Required in '.$idea['required'].' '.Str::plural('job', $idea['required']) : ($idea['mentions'] ? 'In '.$idea['mentions'].' '.Str::plural('job', $idea['mentions']) : 'Career guide') }}</small>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <div class="development-buttons mt-4">
                            @if ($editable && $room)
                                <button class="em-btn primary compact" aria-haspopup="dialog"
                                    @click="document.getElementById('goals-new').showModal()">Plan this role</button>
                            @endif
                            <a class="em-btn compact" href="{{ route('training.index', ['specialty' => $role['category']->slug]) }}">Find training</a>
                        </div>
                        @can('jobs.view')
                            <a class="em-link inline-block mt-4" href="{{ route('candidate.skills-gap', ['role' => $selected]) }}">View skills gap →</a>
                        @endcan
                    @else
                        <p>Explore a role to see training ideas. Link a goal to a role to keep it in your plan.</p>
                        <a class="em-link inline-block mt-3" href="{{ route('careers.index') }}">Explore career paths →</a>
                    @endif
                </div>
            </section>

            <section class="portal-section" id="renewals">
                <x-portal.section-title icon="academic-cap" title="Certification timeline" :href="route('candidate.certifications.index')" action="Manage"/>
                @forelse ($certificates as $certificate)
                    @php
                        $expired = $certificate->expired();
                        $soon = $certificate->expires_on->lte(today()->addDays(30));
                    @endphp
                    <div class="development-row development-line">
                        <div>
                            <h3>{{ $certificate->label() }}</h3>
                            <small>{{ $expired ? 'Expired' : 'Expires' }} {{ $certificate->expires_on->format('M j, Y') }}</small>
                        </div>
                        <span class="em-badge {{ $expired ? 'rejected' : ($soon ? 'pending' : 'active') }}">
                            {{ $expired ? 'Expired' : ($certificate->expires_on->isToday() ? 'Due today' : ($soon ? 'Due soon' : 'Current')) }}
                        </span>
                    </div>
                @empty
                    <p class="development-row">Add an expiration date to a certification to see it here.</p>
                @endforelse
            </section>

            <section class="portal-section">
                <x-portal.section-title icon="envelope" title="Monthly digest" :href="route('notifications.preferences').'#topic-career_digest'" action="Preferences"/>
                <div class="development-row">
                    <strong>{{ $channels->isEmpty() ? 'Off' : $channels->join(' and ') }}</strong>
                    <p>Get a monthly summary of your progress and upcoming renewals, without private titles or provider names.</p>
                </div>
            </section>
        </div>
        @if ($editable)
            @if ($room)
                @include('candidate.development-editor', ['kind' => 'goals', 'item' => null])
            @endif
            @include('candidate.development-editor', ['kind' => 'training', 'item' => null])
        @endif
    </div>
</x-employer.layout>
