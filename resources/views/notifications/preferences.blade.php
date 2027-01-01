<x-employer.layout title="Notification preferences">
    <div class="em-editor">
        <a href="{{ route('notifications.index') }}" class="em-link">← Notifications</a>
        <div class="em-heading">
            <div>
                <h1>Notification preferences</h1>
                <p>Choose which new updates appear in your inbox and which arrive by email.</p>
            </div>
        </div>
        @if ($push)
            @include('notifications.devices')
        @endif
        <form method="POST" action="{{ route('notifications.save') }}">
            @csrf @method('PUT')
            <div class="em-card em-list">
                <div class="grid grid-cols-[1fr_3.5rem_3.5rem] items-center gap-2 px-4 py-3 text-center text-sm font-semibold">
                    <span class="text-start">Updates</span><span>Inbox</span><span>Email</span>
                </div>
                @foreach ($topics as $topic)
                    <div id="topic-{{ $topic->value }}" class="scroll-mt-24 grid grid-cols-[1fr_3.5rem_3.5rem] items-center gap-2 border-t border-zinc-200 p-4 dark:border-zinc-700">
                        <span>{{ $topic->label() }}
                            @if ($topic === \App\Enums\NoticeTopic::Onboarding)
                                <small class="block mt-1">If setup is incomplete, we’ll remind you 2 and 7 days after signup. Hide the dashboard guide to stop both reminders.</small>
                            @elseif ($topic === \App\Enums\NoticeTopic::InterviewResponse)
                                <small class="block mt-1">After 24 hours without a reply, including requests for new times.</small>
                            @elseif ($topic === \App\Enums\NoticeTopic::RecruitingFollowUp)
                                <small class="block mt-1">At 9 a.m. Eastern on the due date and once the next day if still open. The owner and assigned recruiter can receive these.</small>
                            @elseif ($topic === \App\Enums\NoticeTopic::ApplicantReminder)
                                <small class="block mt-1">Checked daily at 9 a.m. Eastern. Get one reminder per overdue review or response based on <a class="em-link" href="{{ route('employer.actions.index') }}">your deadlines</a>. We never automatically reject or contact candidates.</small>
                            @elseif ($topic === \App\Enums\NoticeTopic::RecruitingEscalation)
                                <small class="block mt-1">Get one alert when a shared application is still unreviewed 24 hours after the recruiter’s deadline or assignment, whichever came later.</small>
                            @elseif ($topic === \App\Enums\NoticeTopic::RecruitingDigest)
                                <small class="block mt-1">Mondays at 8:30 a.m. Eastern, when you have Quick Apply reviews, responses, interviews to schedule or hiring decisions pending.</small>
                            @elseif ($topic === \App\Enums\NoticeTopic::CandidateMatches)
                                <small class="block mt-1">Choose instant, daily or weekly alerts for each saved search in <a class="em-link" href="{{ route('employer.search.index') }}">Candidate search</a>.</small>
                            @elseif ($topic === \App\Enums\NoticeTopic::JobSearchDigest)
                                <small class="block mt-1">Mondays at 9:15 a.m. Eastern when you had activity last week. Includes counts only. <a class="em-link" href="{{ route('candidate.insights.index') }}">View job search insights</a></small>
                            @elseif ($topic === \App\Enums\NoticeTopic::CareerDigest)
                                <small class="block mt-1">On the first of each month, get a summary of progress, training hours and upcoming renewals. Names of goals, courses and certifications stay private.</small>
                            @elseif ($topic === \App\Enums\NoticeTopic::WeeklyPerformance)
                                <small class="block mt-1">Mondays at 9 a.m. Eastern. Includes listing activity, new followers, upcoming expirations and tips.</small>
                            @elseif ($topic === \App\Enums\NoticeTopic::AdminDigest)
                                <small class="block mt-1">Mondays at 8 a.m. Eastern. Weekly results and open tasks based on your admin access.</small>
                            @elseif ($topic === \App\Enums\NoticeTopic::Health)
                                <small class="block mt-1">Operational issues appear in your inbox by default. Email is optional.</small>
                            @endif
                        </span>
                        @foreach (['inbox','mail'] as $channel)
                            <label class="grid cursor-pointer place-items-center py-2">
                                <span class="sr-only">{{ $topic->label() }} by {{ $channel === 'mail' ? 'email' : 'inbox' }}</span>
                                <input class="size-5 accent-sky-600" type="checkbox" name="channels[{{ $topic->value }}][{{ $channel }}]" value="1" @checked($topic->enabled(auth()->user(),$channel))>
                            </label>
                        @endforeach
                    </div>
                @endforeach
            </div>
            @can('candidate-portal')
                @can('job-alerts.own.view')
                    <p class="my-4">Set the frequency of each search in <a href="{{ route('candidate.alerts.index') }}" class="em-link">Job alerts</a> and each employer in <a href="{{ route('candidate.following.index') }}" class="em-link">Following</a>.</p>
                @endcan
            @endcan
            <p class="my-4">Account verification and password resets are always available by email.</p>
            @if ($topics)<button class="em-btn primary">Save preferences</button>@endif
        </form>
    </div>
</x-employer.layout>
