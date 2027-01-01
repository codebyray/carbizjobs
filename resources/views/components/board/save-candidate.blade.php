@props(['profile', 'compact' => false, 'companyId' => null, 'origin' => null])
@can('employer-portal')
    @if (auth()->user()->hasVerifiedEmail() && $profile->user_id !== auth()->id())
        <div @class(['candidate-bookmark', 'compact' => $compact])>
            @unless ($profile->is_saved)
                <form method="POST" action="{{ $companyId ? route('employer.search.save', ['handle' => $profile->handle, 'company' => $companyId]) : route('candidates.save', $profile->handle) }}" data-save-candidate>
                    @csrf
                    @if ($origin || request()->routeIs('candidates.show'))
                        <input type="hidden" name="origin" value="{{ $origin ?? \App\Services\SourcingAttribution::origin($profile->id) }}">
                    @endif
                    @method('PUT')
                    <button type="submit" aria-label="Save {{ $profile->display_name }} to candidate shortlists">
                        <flux:icon.bookmark class="size-4"/> {{ $compact ? 'Save' : 'Save candidate' }}
                    </button>
                </form>
            @endunless
            <a href="{{ route('employer.shortlists.index', ['q' => '@'.$profile->handle, 'company' => $companyId]) }}" @if (!$profile->is_saved) hidden @endif
               aria-label="Manage {{ $profile->display_name }} in candidate shortlists" title="Manage lists and private note">
                <flux:icon.bookmark variant="solid" class="size-4"/> {{ $compact ? 'Saved' : 'Saved · Manage' }}
            </a>
        </div>
    @endif
@endcan
