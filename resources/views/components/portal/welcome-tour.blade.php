@props(['employer' => false, 'restore' => false])

<div class="em-row" @unless ($restore) x-data="{ slide: 1 }" @endunless>
    @unless ($restore)
        @php
            $slides = $employer ? [
                ['Set up your company', 'Start with the business name. A logo, website and short description help candidates recognize your dealership or shop.'],
                ['Draft your first job', 'Choose a familiar job title, describe the work and add a pay range. Check the application method in the preview. You can save your draft and return later.'],
                ['Submit and track your listing', 'Submit when you’re ready. Follow the review on your dashboard and check Notifications for changes. Your free listing starts when the job goes live.'],
            ] : [
                ['Start with a private profile', 'Choose a permanent handle and add a headline. You can finish your entire checklist privately. Use Preview profile to check your work before sharing.'],
                ['Find jobs worth saving', 'Search by role and location. Bookmark interesting jobs or save a search as a job alert to hear about new openings.'],
                ['Keep track of applications', 'Use Track application when you apply on another site. Quick Apply submissions appear in your applications automatically.'],
            ];
        @endphp
        <button class="em-btn compact" type="button" aria-haspopup="dialog" @click="slide = 1; $refs.tour.showModal()">
            <flux:icon.play-circle class="size-4"/> Welcome tour
        </button>
        <dialog class="account-dialog" x-ref="tour" aria-labelledby="tour-title">
            <header>
                <span class="user-avatar"><flux:icon.sparkles class="size-6"/></span>
                <h2 id="tour-title">{{ $employer ? 'Posting your first job' : 'Your job search' }}</h2>
                <button type="button" aria-label="Close welcome tour" @click="$refs.tour.close()"><flux:icon.x-mark class="size-5"/></button>
            </header>
            <div aria-live="polite" aria-atomic="true">
                @foreach ($slides as [$heading, $text])
                    <div class="dialog-content" x-show="slide === {{ $loop->iteration }}">
                        <span class="em-kicker">Step {{ $loop->iteration }} of {{ $loop->count }}</span>
                        <strong>{{ $heading }}</strong>
                        <p>{{ $text }}</p>
                    </div>
                @endforeach
            </div>
            <footer>
                <button type="button" class="em-btn" x-show="slide > 1" @click="slide--">Back</button>
                <button type="button" class="em-btn primary" @click="slide < {{ count($slides) }} ? slide++ : $refs.tour.close()"
                    x-text="slide === {{ count($slides) }} ? 'Finish' : 'Next'">Next</button>
            </footer>
        </dialog>
    @endunless
    <form method="POST" action="{{ route('dashboard.guide') }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="hidden" value="{{ $restore ? 0 : 1 }}">
        <button class="em-btn compact" type="submit" title="{{ $restore ? 'Show the checklist and resume any remaining reminders' : 'Hide this checklist and stop setup reminders' }}">
            @if ($restore)
                <flux:icon.arrow-path class="size-4"/> Show setup guide
            @else
                <flux:icon.x-mark class="size-4"/> Hide guide
            @endif
        </button>
    </form>
</div>
