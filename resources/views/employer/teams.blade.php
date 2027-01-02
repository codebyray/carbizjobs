@php
    use App\Models\HiringMember;
@endphp
<x-employer.layout title="Hiring teams">
    <div class="em-heading">
        <div>
            <h1>Hiring teams</h1>
            <p>Work together on candidates, follow-ups and recruiting results for each company.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('employer.pools.index', ['company' => $company?->id]) }}"><flux:icon.folder-open class="size-4"/> Talent pools</a>
            <a class="em-btn" href="{{ route('employer.pipeline.index') }}"><flux:icon.view-columns class="size-4"/> Recruiting pipeline</a>
        </div>
    </div>
    @if ($teams->isNotEmpty())
        <section class="portal-section mb-6">
            <header class="portal-section-title">
                <h2><flux:icon.building-office class="size-5"/> Shared with me</h2>
            </header>
            @foreach ($teams as $seat)
                <div class="hiring-member-row">
                    <div class="em-main">
                        <strong>{{ $seat->company->name }}</strong>
                        <span class="em-badge {{ $seat->accepted_at ? 'active' : 'pending' }}">{{ HiringMember::ROLES[$seat->role] }}</span>
                        <p>{{ $seat->company->user->name }} · Owner
                            @unless ($seat->accepted_at) · Invitation expires {{ $seat->expires_at->format('M j, Y · H:i T') }} @endunless
                        </p>
                    </div>
                    @if ($seat->accepted_at)
                        <a class="em-btn" href="{{ route('employer.analytics.recruiting',['company'=>$seat->employer_id]) }}"><flux:icon.chart-bar class="size-4"/> Analytics</a>
                        <a class="em-btn primary" href="{{ route('employer.pipeline.index',['company'=>$seat->employer_id]) }}">Open pipeline <flux:icon.arrow-right class="size-4"/></a>
                    @else
                        <form action="{{ route('employer.teams.accept',$seat) }}" method="post"
                              data-confirm="Join {{ $seat->company->name }} as a {{ $seat->role }}? Your name and hiring activity will be visible to the team.">
                            @csrf
                            <button class="em-btn primary"><flux:icon.check class="size-4"/> Accept invitation</button>
                        </form>
                    @endif
                    <form method="post" action="{{ route('employer.teams.remove',$seat) }}"
                          data-confirm="{{ $seat->accepted_at ? 'Leave the team and release your assignments at' : 'Decline the invitation from' }} {{ $seat->company->name }}?">
                        @csrf @method('DELETE')
                        <button class="em-btn danger">{{ $seat->accepted_at ? 'Leave team' : 'Decline' }}</button>
                    </form>
                    @if ($seat->accepted_at && $seat->role === 'recruiter' && auth()->user()->can('applications.own.update'))
                        @include('employer.team-profile', ['business' => $seat->company, 'identity' => $seat->recruiterProfile, 'mode' => 'self'])
                    @endif
                </div>
            @endforeach
        </section>
    @endif
    <div @class(['hiring-layout' => $company || $teams->isEmpty()])>
        <div class="min-w-0">
            @if ($company)
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.user-group class="size-5"/> Your team</h2>
                        <form class="hiring-picker" method="get" action="{{ route('employer.teams.index') }}">
                            <select name="company" aria-label="Manage company team" onchange="this.form.submit()">
                                @foreach ($companies as $option)
                                    <option value="{{ $option->id }}" @selected($company->is($option))>{{ $option->name }}</option>
                                @endforeach
                            </select>
                            <noscript><button>Show team</button></noscript>
                        </form>
                    </header>
                    <div class="hiring-member-row">
                        <span class="user-avatar">{{ auth()->user()->initials() }}</span>
                        <div class="em-main">
                            <strong>{{ auth()->user()->name }} (you)</strong>
                            <p>{{ auth()->user()->email }}</p>
                        </div>
                        <span class="em-badge active">Owner</span>
                        @can('company.own.update')
                            @include('employer.team-profile', ['business' => $company, 'identity' => $company->ownerIdentity, 'mode' => 'owner'])
                        @endcan
                    </div>
                    @foreach ($members as $member)
                        @php($expired = !$member->accepted_at && $member->expires_at->isPast())
                        <div class="hiring-member-row">
                            <span class="user-avatar">{{ $member->accepted_at ? $member->user->initials() : '…' }}</span>
                            <div class="em-main">
                                <strong>{{ $member->accepted_at ? $member->user->name : $member->user->email }}</strong>
                                <p>{{ $member->accepted_at ? $member->user->email : ($expired ? 'Invitation expired' : 'Pending · Expires '.$member->expires_at->format('M j, Y')) }}</p>
                            </div>
                            @if ($member->accepted_at && auth()->user()->can('company.own.update'))
                                @php($newRole = $member->role === 'viewer' ? 'recruiter' : 'viewer')
                                <form method="post" action="{{ route('employer.teams.role',$member) }}"
                                      data-confirm="Change {{ $member->user->name }} to {{ $newRole }} at {{ $company->name }}? {{ $newRole === 'viewer' ? 'Their assignments and recruiter profile will be cleared.' : 'They can edit the pipeline and add team notes.' }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="role" value="{{ $newRole }}">
                                    <button class="em-btn" aria-label="Change role for {{ $member->user->name }}"> {{ HiringMember::ROLES[$member->role] }} <flux:icon.pencil-square class="size-4"/></button>
                                </form>
                            @else
                                <span class="em-badge draft">{{ HiringMember::ROLES[$member->role] }}</span>
                            @endif
                            @can('company.own.update')
                                <form method="post" action="{{ route('employer.teams.remove',$member) }}"
                                      data-confirm="Remove {{ $member->user->email }} from {{ $company->name }}? Access ends immediately. Assignments and the recruiter profile are cleared.">
                                    @csrf @method('DELETE')
                                    <button class="em-btn danger"><flux:icon.x-mark class="size-4"/> {{ $member->accepted_at ? 'Remove' : ($expired ? 'Dismiss' : 'Revoke') }}</button>
                                </form>
                            @endcan
                            @if ($member->recruiterProfile && auth()->user()->can('company.own.update'))
                                @include('employer.team-profile', ['business' => $company, 'identity' => $member->recruiterProfile, 'mode' => 'review'])
                            @endif
                        </div>
                    @endforeach
                </section>
                @can('company.own.update')
                    <section class="portal-section mt-5">
                        <header class="portal-section-title">
                            <h2><flux:icon.user-plus class="size-5"/> Invite a teammate</h2>
                            @if (auth()->user()->can(['subscription.own.view', 'company.own.view']))
                                <a class="em-link" href="{{ route('employer.plan', ['company' => $company->id]) }}">Plan and usage →</a>
                            @endif
                        </header>
                        <form class="em-fields" method="post" action="{{ route('employer.teams.invite',$company) }}"
                              x-data="{ email: '', role: 'viewer' }" data-confirm="Invite a teammate to {{ $company->name }}?"
                              :data-confirm="'Invite ' + email + ' as a ' + role + ' to ' + @js($company->name) + '? They will see all current and future pipeline entries for this company once they accept.'">
                            @csrf
                            <div class="hiring-invite">
                                <label>Employer email
                                    <input type="email" name="email" maxlength="255" required x-model="email" placeholder="teammate@example.com">
                                </label>
                                <label>Team role
                                    <select name="role" x-model="role">
                                        @foreach (HiringMember::ROLES as $key=>$label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send invitation</button>
                            </div>
                            <p class="text-sm">Use the email on a verified employer account. Invitations expire in seven days.</p>
                        </form>
                    </section>
                @endcan
            @elseif ($teams->isEmpty())
                <section class="em-card em-empty">
                    <flux:icon.user-group class="size-8"/>
                    <h2>No hiring teams yet</h2>
                    <p>Invitations appear here. To invite your own teammates, start with an approved company.</p>
                    @can('company.own.view')
                        <a class="em-btn primary" href="{{ route('employer.companies.index') }}">Manage companies</a>
                    @endcan
                </section>
            @endif
        </div>
        <aside class="portal-section">
            <header class="portal-section-title"><h2><flux:icon.shield-check class="size-5"/> Team access</h2></header>
            <div class="hiring-access">
                <div><strong>Viewer</strong><p>See shared prospects in talent pools, company pipeline candidates, stage history, team notes, assignments, follow-ups and recruiting analytics.</p></div>
                <div><strong>Recruiter</strong><p>Everything a viewer can do, plus create pools, organize candidates, move stages, write notes, assign recruiters and manage follow-ups.</p></div>
                <div><strong>Owner</strong><p>Manage invitations, roles and membership. Only the owner can remove a candidate from a position or schedule an interview.</p></div>
                <div><strong>Recruiter profiles</strong><p>Recruiters submit their name, title and introduction for owner approval. Owners can then identify them on outreach. Verified affiliation requires current business verification.</p></div>
                <div><strong>What stays private</strong><p>Personal notes, shortlists, contact requests and messages stay private. Applicant pool entries require access to the original application. Only a named interviewer approved by the candidate can see a confirmed meeting brief. Joining a team gives no access to billing or company settings.</p></div>
            </div>
        </aside>
    </div>
</x-employer.layout>
