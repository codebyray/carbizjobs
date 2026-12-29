@props(['title'])
<x-layouts::app :title="$title">
    <div class="employer">
        @php($actionError = request()->routeIs('candidate.alerts.index', 'admin.users.*', 'admin.roles.*', 'admin.message-reports.*', 'security.sessions', 'messages.*', 'interviews.*', 'offers.*', 'candidate.contacts.*', 'employer.contacts.*', 'employer.pipeline.*', 'employer.applicants.*', 'employer.teams.*', 'employer.shortlists.*', 'employer.search.*', 'candidate.profile.*', 'candidate.submissions.*', 'candidate.resumes.*', 'employer.listings.show', 'employer.plan', 'admin.plans.*', 'admin.platform.*', 'admin.support.*', 'support.*') ? $errors->first() : null)
        @if (session('notice') || $actionError)
            <x-portal-toast :error="(bool) $actionError" :message="$actionError ?: session('notice')" />
        @endif
        @if ($errors->any() && ! request()->routeIs('candidate.alerts.index', 'admin.users.*', 'admin.roles.*', 'admin.message-reports.*', 'security.sessions', 'messages.*', 'interviews.*', 'offers.*', 'candidate.contacts.*', 'employer.contacts.*', 'employer.pipeline.*', 'employer.applicants.*', 'employer.teams.*', 'employer.shortlists.*', 'employer.search.*', 'candidate.profile.*', 'candidate.submissions.*', 'candidate.resumes.*', 'employer.listings.show', 'employer.plan', 'admin.plans.*', 'admin.platform.*', 'admin.support.*', 'support.*'))
            <div role="alert" class="message error">
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        {{ $slot }}
        @if (request()->routeIs('candidate.alerts.index', 'messages.*', 'interviews.*', 'offers.*', 'candidate.contacts.*', 'employer.contacts.*', 'employer.pipeline.*', 'employer.applicants.*', 'employer.teams.*', 'employer.shortlists.*', 'employer.search.*', 'candidate.profile.*', 'candidate.submissions.*', 'candidate.resumes.*', 'employer.listings.show', 'employer.plan') || (request()->routeIs('admin.*') && ! request()->routeIs('admin.users.show', 'admin.users.index', 'admin.users.security')))
            <x-admin.confirm-action>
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
