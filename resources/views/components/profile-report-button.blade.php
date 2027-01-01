@props(['profile' => null, 'project' => null, 'submission' => null])
@php
    $subject = $project ?? $profile;
@endphp
@if ($subject && auth()->id() !== $subject->user_id)
    @php
        $endpoint = $submission
            ? route('employer.applicants.portfolio.report', [$submission, $project])
            : route(request()->routeIs('candidates.show') ? 'candidates.report' : 'employer.profiles.report',
                ['handle' => $profile->handle, 'project' => $project?->id]);
    @endphp
    <button type="button" x-data @click="$dispatch('report-content', $el.dataset)"
        @class(['mt-4' => $project, 'inline-flex w-fit items-center justify-center gap-2 rounded-lg bg-slate-600 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-500'])
        aria-haspopup="dialog" aria-controls="profile-report" data-endpoint="{{ $endpoint }}"
        data-subject="{{ $project?->title ?? $profile->display_name }}" data-revision="{{ $subject->revision }}"
        data-kind="{{ $project ? 'project' : 'profile' }}"
        data-photos="{{ implode(' ', $project?->photoFields() ?? []) }}">
        <flux:icon.flag class="size-4"/> Report {{ $project ? 'project' : 'profile' }}
        <span class="sr-only">{{ $project?->title ?? $profile->display_name }}</span>
    </button>
@endif
