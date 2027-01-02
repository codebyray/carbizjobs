@props(['title'])
<x-layouts::app :title="$title">
    <div class="employer">
        @php($actionError = request()->routeIs('employer.actions.*', 'referrals.*', 'employer.feeds.*', 'admin.employer-feeds.*', 'admin.verifications.*', 'employer.companies.verification*', 'employer.imports.*', 'employer.templates.*', 'candidate.alerts.index', 'admin.users.*', 'admin.prospects.*', 'admin.early-access.*', 'admin.analytics.campaigns', 'admin.founding.*', 'admin.roles.*', 'admin.message-reports.*', 'admin.certification-reviews.*', 'security.sessions', 'security.connections.*', 'messages.*', 'interviews.*', 'offers.*', 'hires.*', 'candidate.contacts.*', 'employer.contacts.*', 'employer.pipeline.*', 'employer.applicants.*', 'employer.finalists.*', 'employer.teams.*', 'employer.shortlists.*', 'employer.pools.*', 'candidate.invitations.*', 'employer.invitations.*', 'employer.search.*', 'disputes.*', 'admin.disputes.*', 'candidate.privacy.*', 'candidate.profile.*', 'candidate.portfolio.*', 'candidate.endorsements.*', 'employer.endorsements.*', 'candidate.references.*', 'employer.references.*', 'candidate.submissions.*', 'candidate.resumes.*', 'candidate.letters.*', 'candidate.certifications.*', 'candidate.development.*', 'employer.listings.health', 'employer.listings.show', 'employer.companies.index', 'employer.companies.ratings', 'employer.analytics.reputation', 'admin.companies.reputations.*', 'employer.plan', 'admin.plans.*', 'admin.platform.*', 'admin.support.*', 'support.*') ? $errors->first() : null)
        @if (session('notice') || $actionError)
            <x-portal-toast :error="(bool) $actionError">
                {{ $actionError ?: session('notice') }}
                @if (session('savedCompany'))
                    <a href="{{ route('candidate.employers.saved', ['company' => session('savedCompany')]) }}">Add private note</a>
                @endif
            </x-portal-toast>
        @endif
        @if ($errors->any() && ! request()->routeIs('employer.actions.*', 'referrals.*', 'employer.feeds.*', 'admin.employer-feeds.*', 'admin.verifications.*', 'employer.companies.verification*', 'employer.imports.*', 'employer.templates.*', 'candidate.alerts.index', 'admin.users.*', 'admin.prospects.*', 'admin.early-access.*', 'admin.analytics.campaigns', 'admin.founding.*', 'admin.roles.*', 'admin.message-reports.*', 'admin.certification-reviews.*', 'security.sessions', 'security.connections.*', 'messages.*', 'interviews.*', 'offers.*', 'hires.*', 'candidate.contacts.*', 'employer.contacts.*', 'employer.pipeline.*', 'employer.applicants.*', 'employer.finalists.*', 'employer.teams.*', 'employer.shortlists.*', 'employer.pools.*', 'candidate.invitations.*', 'employer.invitations.*', 'employer.search.*', 'disputes.*', 'admin.disputes.*', 'candidate.privacy.*', 'candidate.profile.*', 'candidate.portfolio.*', 'candidate.endorsements.*', 'employer.endorsements.*', 'candidate.references.*', 'employer.references.*', 'candidate.submissions.*', 'candidate.resumes.*', 'candidate.letters.*', 'candidate.certifications.*', 'candidate.development.*', 'employer.listings.health', 'employer.listings.show', 'employer.companies.index', 'employer.companies.ratings', 'employer.analytics.reputation', 'admin.companies.reputations.*', 'employer.plan', 'admin.plans.*', 'admin.platform.*', 'admin.support.*', 'support.*'))
            <div role="alert" class="message error">
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        {{ $slot }}
        @if (request()->routeIs('candidate.saved', 'candidate.recommendations.index', 'candidate.employers.*') && auth()->user()->can(['candidate-portal', 'jobs.view']))
            <x-board.compare-tray :employers="request()->routeIs('candidate.employers.*')"/>
            <x-board.toasts templates-only/>
        @endif
        @if (request()->routeIs('candidate.employers.saved', 'admin.schools.*', 'employer.schools.*', 'candidate.applications.edit', 'referrals.*', 'employer.feeds.*', 'admin.employer-feeds.*', 'admin.verifications.*', 'employer.companies.verification*', 'employer.imports.*', 'employer.templates.*', 'candidate.alerts.index', 'messages.*', 'interviews.*', 'offers.*', 'hires.*', 'candidate.contacts.*', 'employer.contacts.*', 'employer.pipeline.*', 'employer.applicants.*', 'employer.finalists.*', 'employer.teams.*', 'employer.shortlists.*', 'employer.pools.*', 'candidate.invitations.*', 'employer.invitations.*', 'employer.search.*', 'disputes.*', 'admin.disputes.*', 'candidate.privacy.*', 'candidate.profile.*', 'candidate.portfolio.*', 'candidate.endorsements.*', 'employer.endorsements.*', 'candidate.references.*', 'employer.references.*', 'candidate.submissions.*', 'candidate.resumes.*', 'candidate.letters.*', 'candidate.certifications.*', 'candidate.development.*', 'employer.listings.health', 'employer.listings.show', 'employer.companies.index', 'employer.companies.ratings', 'employer.analytics.reputation', 'employer.companies.widget', 'employer.companies.faqs.*', 'employer.campaigns.*', 'employer.events.*', 'candidate.events.*', 'candidate.interests.*', 'employer.interests.*', 'candidate.general.*', 'employer.general.*', 'employer.plan') || (request()->routeIs('admin.*') && ! request()->routeIs('admin.users.show', 'admin.users.index', 'admin.users.security')))
            <x-admin.confirm-action>
                @if (request()->routeIs('admin.founding.index'))
                    <label x-cloak x-show="form?.hasAttribute('data-reason')" class="mt-4 grid gap-2 text-sm font-semibold">
                        Internal reason (required)
                        <textarea :form="form?.hasAttribute('data-reason') ? form.id : null" name="reason" rows="3" maxlength="500"
                            x-effect="if (form) $el.value = ''" class="rounded-lg border border-[var(--line)] p-3"></textarea>
                        <small>Only visible in the administrator audit log.</small>
                    </label>
                @endif
                @if (request()->routeIs('employer.plan'))
                    <label x-cloak x-show="form?.id === 'subscription-cancel'" class="mt-4 grid gap-2 text-sm font-semibold">
                        Why are you canceling? (optional)
                        <select name="reason" form="subscription-cancel">
                            <option value="">Prefer not to say</option>
                            @foreach (\App\Services\SubscriptionHistory::REASONS as $key => $reason)
                                <option value="{{ $key }}">{{ $reason }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
            </x-admin.confirm-action>
        @endif
    </div>
</x-layouts::app>
