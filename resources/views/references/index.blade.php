@php
    use App\Models\ProfessionalReference;
@endphp
<x-employer.layout title="Professional references">
    <div class="em-heading">
        <div>
            <h1>Professional references</h1>
            <p>Ask people who know your work for a written reference. You decide who can read it.</p>
        </div>
        <a class="em-btn" href="{{ route('candidate.contacts.index') }}"><flux:icon.user-group class="size-4"/> My connections</a>
    </div>
    <div class="grid items-start gap-x-5 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="min-w-0">
            @can('profile.own.update')
                <section class="em-card em-fields">
                    <h2>Request a reference</h2>
                    @if (!$profile)
                        <p>Save a professional profile first. You can keep it private while you collect references.</p>
                        <a class="em-btn primary" href="{{ route('candidate.profile.edit') }}">Create profile</a>
                    @elseif ($references->count() >= ProfessionalReference::LIMIT)
                        <p>Remove an old request before adding another.</p>
                    @elseif ($until = auth()->user()->messagingPauseUntil())
                        @include('messages.pause', ['until' => $until])
                    @else
                        <p>We’ll send an invitation on behalf of <strong>{{ $profile->display_name }}</strong>. The link is valid for {{ ProfessionalReference::INVITE_DAYS }} days. No account is required.</p>
                        <form method="post" action="{{ route('candidate.references.store') }}" class="grid gap-4" x-data="{ email: '' }"
                              data-confirm="Send a professional reference invitation?" :data-confirm="'Send a private invitation to ' + email + '?'">
                            @csrf
                            <label>Reference writer’s email
                                <input type="email" name="email" required maxlength="254" placeholder="manager@example.com" autocomplete="off" x-model="email">
                            </label>
                            <label class="em-check"><input type="checkbox" name="permission" value="1" required> I have permission to contact this person for a reference.</label>
                            <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send invitation</button>
                        </form>
                    @endif
                </section>
            @endcan
            <div class="em-heading">
                <h2>My references</h2>
                <span class="em-badge">{{ $references->count() }} of {{ ProfessionalReference::LIMIT }}</span>
            </div>
            @forelse ($references as $reference)
                @php
                    $state = $reference->state();
                    $url = route('candidate.references.manage', $reference);
                    $available = $contacts->whereNotIn('id', $reference->shares->pluck('contact_request_id'));
                @endphp
                <article class="em-card em-fields wrap-anywhere">
                    <header class="em-row justify-between">
                        <div class="min-w-0">
                            <h2>{{ $reference->statement['name'] ?? $reference->email }}</h2>
                            <p class="mt-1 text-sm">{{ $reference->statement ? $reference->email.' · ' : '' }}Invited {{ $reference->invited_at->format('M j, Y') }}</p>
                        </div>
                        <span @class(['em-badge', 'pending' => $state === 'pending', 'active' => $state === 'received'])>{{ ucfirst($state) }}</span>
                    </header>
                    @if ($state === 'received')
                        @include('references.statement')
                        <div class="grid gap-3 border-t border-slate-400/30 pt-4">
                            <h3 class="font-bold">{{ $reference->shares->isEmpty() ? 'Private · Only you' : 'Employer access' }}</h3>
                            @foreach ($reference->shares as $grant)
                                <div class="em-row justify-between">
                                    <p class="text-sm"><strong>{{ $grant->contact->company?->name ?? 'Former company' }}</strong>
                                        · {{ $contacts->contains('id', $grant->contact_request_id) ? 'Access until' : 'Paused · Expires' }} {{ $grant->expires_at->format('M j, Y') }}</p>
                                    @can('profile.own.update')
                                        <form method="post" action="{{ $url }}" data-confirm="Revoke access for {{ $grant->contact->company?->name ?? 'this employer' }} now?">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="state" value="{{ $state }}">
                                            <input type="hidden" name="action" value="revoke">
                                            <input type="hidden" name="share" value="{{ $grant->id }}">
                                            <button class="em-btn danger">Revoke access</button>
                                        </form>
                                    @endcan
                                </div>
                            @endforeach
                            @can('profile.own.update')
                                @if ($available->isNotEmpty())
                                    <form class="grid items-end gap-3 md:grid-cols-[minmax(0,1fr)_auto]" method="post" action="{{ $url }}"
                                          x-data="{ company: '' }" data-confirm="Share this written reference for {{ ProfessionalReference::SHARE_DAYS }} days?"
                                          :data-confirm="'Share this written reference with the owner of ' + company + ' for {{ ProfessionalReference::SHARE_DAYS }} days?'">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="action" value="share">
                                        <input type="hidden" name="state" value="{{ $state }}">
                                        <label>Share with
                                            <select required name="contact" @change="company = $el.selectedOptions[0].textContent">
                                                <option value="">Select a connection</option>
                                                @foreach ($available as $contact)
                                                    <option value="{{ $contact->id }}">{{ $contact->company->name }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <button class="em-btn primary"><flux:icon.share class="size-4"/> Share reference</button>
                                    </form>
                                @elseif ($profile->visibility === 'private')
                                    <p class="text-sm">To share, first allow approved employers to see your <a class="em-link" href="{{ route('candidate.profile.edit') }}">professional profile</a>.</p>
                                @elseif ($contacts->isEmpty())
                                    <p class="text-sm">You need an active connection with an approved employer to share.</p>
                                @endif
                            @endcan
                        </div>
                    @elseif ($state === 'pending')
                        <p>Waiting for a reply until {{ $reference->expires_at->format('M j, Y') }}. You can resend twice, at least 48 hours apart.</p>
                    @elseif ($state === 'expired')
                        <p>The invitation link has expired.</p>
                    @endif
                    @can('profile.own.update')
                        <footer class="em-row border-t border-slate-400/30 pt-4">
                            @if ($reference->status === 'pending' && $reference->invitations < 3 && $reference->invited_at->lte(now()->subDays(2)))
                                <form method="post" action="{{ $url }}" data-confirm="Send a new invitation and invalidate the previous link?">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="state" value="{{ $state }}">
                                    <input type="hidden" name="action" value="resend">
                                    <button class="em-btn">Resend invitation</button>
                                </form>
                            @endif
                            <form method="post" action="{{ $url }}" data-confirm="Remove this request, erase any statement and end all employer access? This cannot be undone.">
                                @csrf @method('PATCH')
                                <input type="hidden" name="state" value="{{ $state }}">
                                <input type="hidden" name="action" value="remove">
                                <button class="em-btn danger"><flux:icon.trash class="size-4"/> {{ $state === 'pending' ? 'Cancel request' : 'Remove reference' }}</button>
                            </form>
                        </footer>
                    @endcan
                </article>
            @empty
                <section class="em-card em-empty">
                    <flux:icon.document-text class="size-8"/>
                    <h2>No references yet</h2>
                    <p>Start with a former supervisor, instructor or coworker who has seen your work.</p>
                </section>
            @endforelse
        </div>
        <aside class="em-card em-fields">
            <h2 class="flex items-center gap-2"><flux:icon.lock-closed class="size-5"/> Private by default</h2>
            <p>References never appear on your public profile. The writer’s email stays private.</p>
            <p>Only the approved company owner you choose can read a shared reference. Access lasts {{ ProfessionalReference::SHARE_DAYS }} days.</p>
            <p>You can revoke access, and writers can withdraw at any time. This stops future access but can’t recall copies already saved.</p>
        </aside>
    </div>
</x-employer.layout>
