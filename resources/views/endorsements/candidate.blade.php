@php
    use App\Models\SkillEndorsement;
@endphp
<x-employer.layout title="Skill endorsements">
    <div class="em-heading">
        <div>
            <h1>Skill endorsements</h1>
            <p>Ask an employer who has seen your work to vouch for one skill at a time.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('candidate.profile.edit') }}#setup-skills"><flux:icon.pencil-square class="size-4"/> Edit skills</a>
            @if ($profile)
                <a class="em-btn" href="{{ route('candidate.profile.preview') }}#endorsements"><flux:icon.eye class="size-4"/> Preview profile</a>
            @endif
        </div>
    </div>
    @can('profile.own.update')
        <section class="em-card em-fields">
            <h2>Request an endorsement</h2>
            @if (!$profile || $profile->visibility === 'private')
                <p>Share your professional profile with approved employers or the public to request endorsements. Private profiles hide all endorsements.</p>
                <a class="em-btn primary" href="{{ route('candidate.profile.edit') }}">Profile settings</a>
            @elseif (!$skills)
                <p>Add a skill, automotive specialty or practical skill to your profile first. Separate entries with commas and use up to 80 characters per skill.</p>
                <a class="em-btn primary" href="{{ route('candidate.profile.edit') }}#setup-skills">Add skills</a>
            @elseif ($until = auth()->user()->messagingPauseUntil())
                @include('messages.pause', ['until' => $until])
            @elseif ($contacts->isEmpty())
                <p>You need an active conversation with an approved employer. Only ask someone who has seen you use the skill.</p>
                <a class="em-btn primary" href="{{ route('candidate.contacts.index') }}">View contact requests</a>
            @else
                <form method="POST" action="{{ route('candidate.endorsements.store') }}" class="grid gap-4"
                      data-confirm="Ask the selected employer to endorse this skill? Their response stays private until you choose an audience.">
                    @csrf
                    <div class="em-pair">
                        <label>Skill
                            <select name="skill" required>
                                <option value="">Select a skill</option>
                                @foreach ($skills as $skill)
                                    <option value="{{ $skill }}" @selected(old('skill') === $skill)>{{ $skill }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Employer
                            <select name="contact" required>
                                <option value="">Select a connected employer</option>
                                @foreach ($contacts as $contact)
                                    <option value="{{ $contact->id }}" @selected((string)old('contact', request()->integer('contact')) === (string)$contact->id)>{{ $contact->company->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <div class="em-row justify-between">
                        <p class="text-sm">Up to three requests per employer in seven days. Endorsements start private and require an active connection.</p>
                        <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send request</button>
                    </div>
                </form>
            @endif
        </section>
    @endcan

    <div class="em-heading">
        <div>
            <h2>My requests</h2>
            <p>Sharing shows the skill, company, how they saw your work and the month. Your profile visibility always applies.</p>
        </div>
    </div>
    @if (request()->has('endorsement'))
        <p class="mb-4"><a class="em-link" href="{{ route('candidate.endorsements.index') }}">View all my requests →</a></p>
    @endif
    @forelse ($records ?? [] as $row)
        @php($available = $contacts->contains('id', $row->contact_request_id))
        <article class="em-card em-fields wrap-anywhere">
            <div class="em-row justify-between">
                <div class="min-w-0">
                    <h2>{{ $skills[$row->skill_key] ?? 'Former skill' }}</h2>
                    <p class="mt-1 text-sm">{{ $row->contact->company?->name ?? 'Former company' }} · Requested {{ $row->created_at->format('M j, Y') }}</p>
                </div>
                <span @class(['em-badge', 'active' => $row->status === 'endorsed', 'pending' => $row->status === 'pending'])>{{ ucfirst($row->status) }}</span>
            </div>
            @if ($row->status === 'endorsed')
                <p>{{ SkillEndorsement::BASES[$row->basis] }} · {{ $row->responded_at->format('M j, Y') }}</p>
            @endif
            @if (!$available && in_array($row->status, ['endorsed', 'pending']))
                <p class="text-sm">This connection is unavailable. The endorsement stays hidden while access is paused.</p>
            @endif
            @can('profile.own.update')
                @if ($row->status === 'pending')
                    <form method="POST" action="{{ route('candidate.endorsements.manage', $row) }}"
                        data-confirm="Cancel this request? You can ask this employer about the same skill again after {{ config('recruiting.cooldown_days') }} days.">
                        @csrf @method('PATCH')
                        <input type="hidden" name="action" value="cancel">
                        <button class="em-btn danger"><flux:icon.x-mark class="size-4"/> Cancel request</button>
                    </form>
                @elseif ($row->status === 'endorsed' && ($available || $row->visibility !== 'private'))
                    <form method="POST" class="grid items-end gap-3 border-t border-slate-400/30 pt-4 sm:grid-cols-[minmax(0,1fr)_auto]"
                        action="{{ route('candidate.endorsements.manage', $row) }}" x-data="{ audience: @js($row->visibility) }"
                        data-confirm="Change who can see this endorsement?"
                        :data-confirm="{
                            private: 'Hide this endorsement from your profile?',
                            employers: 'Show the company and endorsement to approved employers who can see your profile?',
                            profile: 'Show the company and endorsement to everyone who can see your profile, including the public if your profile is public?'
                        }[audience]">
                        @csrf @method('PATCH')
                        <input type="hidden" name="action" value="share">
                        <input type="hidden" name="previous" value="{{ $row->visibility }}">
                        <label>Endorsement audience
                            <select name="visibility" x-model="audience">
                                @foreach (SkillEndorsement::AUDIENCES as $key => $label)
                                    <option value="{{ $key }}" @selected($row->visibility === $key) @disabled(!$available && $key !== 'private')>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="em-btn primary" :disabled="audience === @js($row->visibility)">Update visibility</button>
                    </form>
                @endif
            @endcan
            @if ($row->status === 'endorsed' && auth()->user()->can('profile.own.update'))
                <x-open-dispute :action="route('disputes.endorsement', $row)" :existing="$row->disputes->first()?->id"/>
            @endif
        </article>
    @empty
        <section class="em-card em-empty">
            <flux:icon.hand-thumb-up class="size-8"/>
            <h2>{{ request()->has('endorsement') ? 'Request unavailable' : 'No endorsement requests yet' }}</h2>
            <p>When an employer responds, you’ll see their decision here.</p>
        </section>
    @endforelse
    {{ $records?->links() }}
</x-employer.layout>
