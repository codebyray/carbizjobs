@php
    use App\Models\SkillEndorsement;
@endphp
<x-employer.layout title="Endorsement requests">
    <div class="em-heading">
        <div>
            <h1>Endorsement requests</h1>
            <p>Endorse skills you’ve seen firsthand. Your endorsement is not proof of employment or certification.</p>
        </div>
        <a class="em-btn" href="{{ route('employer.contacts.index') }}"><flux:icon.chat-bubble-left-right class="size-4"/> Sent requests</a>
    </div>
    @include('messages.pause', ['until' => auth()->user()->messagingPauseUntil()])
    @if (request()->has('endorsement'))
        <p class="mb-4"><a class="em-link" href="{{ route('employer.endorsements.index') }}">View all endorsement requests →</a></p>
    @endif
    @forelse ($records as $row)
        @php
            $profile = $row->available ? $row->contact->profile : null;
            $skill = $profile ? (SkillEndorsement::skills($profile)[$row->skill_key] ?? null) : null;
            $company = $row->contact->company;
        @endphp
        <article class="em-card em-fields wrap-anywhere">
            <div class="em-row justify-between">
                <div class="min-w-0">
                    <p class="em-kicker">{{ $company?->name ?? 'Former company' }}</p>
                    <h2>{{ $skill ?? 'Endorsement unavailable' }}</h2>
                    <p class="mt-1 text-sm">
                        @if ($skill)
                            <a class="em-link" href="{{ $profile->url() }}">{{ $profile->display_name }}</a> ·
                        @endif
                        Requested {{ $row->created_at->format('M j, Y') }}
                    </p>
                </div>
                <span @class(['em-badge', 'active' => $row->status === 'endorsed', 'pending' => $row->status === 'pending'])>{{ ucfirst($row->status) }}</span>
            </div>
            @if ($row->status === 'pending' && $skill)
                <form method="POST" action="{{ route('employer.endorsements.respond', $row) }}" class="grid gap-4"
                      data-confirm="Endorse {{ $skill }} on behalf of {{ $company->name }}? The candidate can share this endorsement publicly.">
                    @csrf @method('PATCH')
                    <input type="hidden" name="action" value="endorse">
                    <label>How did you observe this skill?
                        <select required name="basis">
                            <option value="">Select your experience</option>
                            @foreach (SkillEndorsement::BASES as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="em-check">
                        <input type="checkbox" required name="confirm" value="1">
                        I saw this candidate use the skill and agree they may share the company name, my observation and the month publicly.
                    </label>
                    <button class="em-btn primary"><flux:icon.hand-thumb-up class="size-4"/> Endorse skill</button>
                </form>
                <form method="POST" action="{{ route('employer.endorsements.respond', $row) }}" data-confirm="Decline this endorsement request? The candidate will see your decision.">
                    @csrf @method('PATCH')
                    <input type="hidden" name="action" value="decline">
                    <button class="em-btn"><flux:icon.x-mark class="size-4"/> Decline request</button>
                </form>
            @elseif ($row->status === 'endorsed')
                <div class="em-row justify-between">
                    <p>{{ SkillEndorsement::BASES[$row->basis] }} · {{ $row->responded_at->format('M j, Y') }}</p>
                    <form method="POST" action="{{ route('employer.endorsements.respond', $row) }}" data-confirm="Withdraw this endorsement? It will no longer appear on the candidate’s profile.">
                        @csrf @method('PATCH')
                        <input type="hidden" name="action" value="withdraw">
                        <button class="em-btn danger"><flux:icon.x-mark class="size-4"/> Withdraw endorsement</button>
                    </form>
                </div>
            @endif
            @if ($row->status === 'endorsed')
                <x-open-dispute :action="route('disputes.endorsement', $row)" :existing="$row->disputes->first()?->id"/>
            @endif
        </article>
    @empty
        <section class="em-card em-empty">
            <flux:icon.hand-thumb-up class="size-8"/>
            <h2>{{ request()->has('endorsement') ? 'Request unavailable' : 'No endorsement requests yet' }}</h2>
            <p>Candidates who accept your contact request can ask you to endorse a skill. You can also withdraw past endorsements here.</p>
        </section>
    @endforelse
    {{ $records->links() }}
</x-employer.layout>
