<x-employer.layout title="Employer prospect">
    <div class="em-heading">
        <div class="min-w-0 [overflow-wrap:anywhere]">
            <a class="em-link" href="{{ route('admin.prospects.index') }}">← Employer prospects</a>
            <h1 class="mt-3">{{ $prospect->name }}</h1>
            <p>Prospect #{{ $prospect->id }} · {{ $prospect->owner?->name ?? 'Unassigned' }}</p>
        </div>
        <span @class(['em-status', 'active' => $prospect->registered_at])>{{ $stages[$prospect->stage] }}</span>
    </div>
    <div class="grid min-w-0 items-start gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(340px,1fr)]">
        <div class="grid min-w-0 gap-5">
            <section class="portal-section" x-data="{ editing: @js($errors->hasAny(['name','contact','city','state','phone','source'])) }">
                <header class="portal-section-title">
                    <h2><flux:icon.identification class="size-5"/> Contact details</h2>
                    @unless ($prospect->registered_at)
                        <button type="button" class="em-btn compact" @click="editing = !editing" :aria-expanded="editing"><flux:icon.pencil-square class="size-4"/> Edit</button>
                    @endunless
                </header>
                <dl x-show="!editing" class="grid gap-4 p-5 text-sm [overflow-wrap:anywhere] sm:grid-cols-2">
                    @foreach ([
                        'Contact' => $prospect->contact, 'Email' => $prospect->email, 'Phone' => $prospect->phone,
                        'Location' => implode(', ', array_filter([$prospect->city, $prospect->state])),
                        'Source' => $prospect->source, 'Last contact' => $prospect->last_contact_at?->format('M j, Y · H:i'),
                    ] as $label => $value)
                        <div><dt>{{ $label }}</dt><dd class="mt-1 font-semibold">{{ $value ?: '—' }}</dd></div>
                    @endforeach
                </dl>
                @unless ($prospect->registered_at)
                    <form x-cloak x-show="editing" class="em-fields" action="{{ route('admin.prospects.update', $prospect) }}" method="post"
                        data-confirm="Save these contact and stage changes? Closing a prospect clears its follow-up. Manage existing invitations separately in Early access.">
                        @csrf @method('PATCH')
                        @include('admin.prospect-fields')
                        <div class="em-row justify-end gap-2">
                            <button type="button" class="em-btn" @click="editing = false">Cancel</button>
                            <button class="em-btn primary">Save changes</button>
                        </div>
                    </form>
                @endunless
            </section>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.clock class="size-5"/> Contact history</h2></header>
                <form class="em-fields" action="{{ route('admin.prospects.activity', $prospect) }}" method="post">
                    @csrf
                    <label>Activity type
                        <select name="kind">
                            @foreach ($channels as $key => $label)
                                <option value="{{ $key }}" @selected(old('kind') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Private notes<textarea required name="body" rows="3" maxlength="4000" placeholder="Summarize the conversation or next step.">{{ old('body') }}</textarea></label>
                    <div class="em-row gap-3">
                        <p class="flex min-w-0 flex-1 basis-48 items-start gap-2 text-sm"><flux:icon.lock-closed class="size-4 shrink-0"/> Only staff with prospect access can read these notes. Logging contact sends nothing.</p>
                        <button class="em-btn primary">Log activity</button>
                    </div>
                </form>
                @foreach ($activities as $activity)
                    <article class="border-t border-[var(--line)] p-5 text-sm [overflow-wrap:anywhere]">
                        <div class="flex flex-wrap justify-between gap-1">
                            <strong>{{ \App\Models\ProspectActivity::EVENTS[$activity->kind] }}</strong>
                            <time datetime="{{ $activity->created_at->toAtomString() }}">{{ $activity->created_at->format('M j, Y · H:i') }} UTC</time>
                        </div>
                        <p>{{ $activity->actor?->name ?? ($activity->kind === 'registered' ? 'System' : 'Former staff member') }}</p>
                        @if ($activity->body)<p class="mt-2 whitespace-pre-wrap">{{ $activity->body }}</p>@endif
                    </article>
                @endforeach
                @if ($activities->hasPages())<div class="p-5">{{ $activities->links() }}</div>@endif
            </section>
        </div>
        <div class="grid min-w-0 gap-5">
            @if ($prospect->open())
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.calendar class="size-5"/> Next follow-up</h2></header>
                    <form method="post" class="em-fields" action="{{ route('admin.prospects.follow-up', $prospect) }}">
                        @csrf @method('PATCH')
                        <label>Assigned to
                            <select name="owner_id" required>
                                @unless ($owners->has($prospect->owner_id))<option value="">Choose a staff member</option>@endunless
                                @foreach ($owners as $id => $name)
                                    <option value="{{ $id }}" @selected(old('owner_id', $prospect->owner_id) == $id)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Reminder date (UTC)
                            <input type="date" name="follow_up_on" min="{{ today('UTC')->toDateString() }}" value="{{ old('follow_up_on', $prospect->follow_up_on?->toDateString()) }}">
                            <small>Clear the date to finish a follow-up. Only the assigned staff member receives the reminder.</small>
                        </label>
                        <button class="em-btn primary"><flux:icon.bell class="size-4"/> Save follow-up</button>
                    </form>
                </section>
            @endif
            @if ($prospect->registered_at)
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.check-circle class="size-5"/> Employer registered</h2></header>
                    <div class="em-fields text-sm">
                        <p>Registered {{ $prospect->registered_at->format('M j, Y · H:i') }} UTC using this email address.</p>
                        @if ($prospect->user_id)
                            @can('users.view')
                                <a class="em-btn" href="{{ route('admin.users.show', $prospect->user_id) }}">View account</a>
                            @endcan
                            @can('employers.view')
                                @forelse ($prospect->account?->employers ?? [] as $company)
                                    <div class="grid gap-2 [overflow-wrap:anywhere]">
                                        <a class="em-link" href="{{ route('admin.companies.show', $company) }}">{{ $company->name }} →</a>
                                        <p>Company status · {{ ucfirst($company->status->value) }}</p>
                                        @if ($canReview)
                                            <a class="em-btn" href="{{ route('admin.founding.index', ['company' => $company->id]) }}">Founding program · {{ ucfirst($company->foundingMembership?->status ?? 'Review') }}</a>
                                        @endif
                                    </div>
                                @empty
                                    <p>No companies added yet.</p>
                                @endforelse
                            @endcan
                        @else
                            <p>This account has been removed.</p>
                        @endif
                    </div>
                </section>
            @elseif ($canInvite)
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.envelope class="size-5"/> Employer invitation</h2></header>
                    @if ($invitation)
                        <div class="grid gap-2 p-5 text-sm">
                            <strong>Early access · {{ ucfirst($invitation->state()) }}</strong>
                            <a class="em-btn" href="{{ route('admin.early-access.index', ['q' => '#'.$invitation->id]) }}">Manage in Early access</a>
                        </div>
                    @endif
                    @if (! $prospect->open() || $paused)
                        <p class="p-5 text-sm">{{ $paused ? 'Employer registration is paused.' : 'Reopen this prospect to invite them.' }}</p>
                    @elseif (! $invitation || $invitation->state() === 'pending')
                        <form method="post" action="{{ route('admin.prospects.invite', $prospect) }}" class="em-fields"
                            data-confirm="{{ $invitation ? 'Approve the waitlist request and send' : 'Send' }} a single-use employer invitation to {{ $prospect->email }}? The link expires in 7 days.">
                            @csrf
                            <input type="hidden" name="action" value="{{ $invitation ? 'approve' : 'send' }}">
                            <label>Invitation type
                                <select name="program">
                                    <option value="early">Early access</option>
                                    @if ($founding)<option value="founding">Founding Employer program</option>@endif
                                </select>
                            </label>
                            @if ($founding)<p class="text-sm">Founding invitations explain how to apply. Approval is separate and no place is reserved.</p>@endif
                            <button class="em-btn primary"><flux:icon.envelope class="size-4"/> {{ $invitation ? 'Approve & invite' : 'Send invitation' }}</button>
                        </form>
                    @endif
                </section>
            @endif
        </div>
    </div>
</x-employer.layout>
