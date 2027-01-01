@php
    use App\Models\PortfolioProject;
    use App\Services\PortfolioEngagement;
    $details = $project->details;
    $photos = [];
    foreach (PortfolioProject::PHOTOS as $field => $label) {
        if ($uuid = $project->$field) {
            $photos[$label] = $owner ? route('candidate.portfolio.photo', [$project, $uuid])
                : (isset($applicationPortfolio)
                    ? route('employer.applicants.portfolio.photo', [$applicationPortfolio, $project, $uuid])
                    : route('candidates.portfolio.photo', [$profile->handle, $project, $uuid]));
        }
    }
@endphp
<div class="portfolio-project"
    @if (!$owner && PortfolioEngagement::eligible(request(), $project->user_id))
        data-portfolio-activity="{{ PortfolioEngagement::endpoint($project, $applicationPortfolio ?? null, $card->id ?? null) }}"
    @endif
>
    <div class="flex flex-wrap items-center justify-between gap-2">
        @unless ($inRecord ?? false)
            <h3 class="text-xl font-bold tracking-tight">{{ $project->title }}</h3>
        @endunless
        <div class="flex flex-wrap items-center gap-3 text-sm">
            @if ($details['completed'])
                <time datetime="{{ $details['completed'] }}">{{ \Carbon\CarbonImmutable::parse($details['completed'].'-01')->format('F Y') }}</time>
            @endif
            @if ($owner && empty($audience))
                <span class="portfolio-audience">{{ PortfolioProject::AUDIENCES[$project->visibility] }}</span>
            @endif
        </div>
    </div>
    @if ($photos)
        <div class="portfolio-photos" x-data="{ active: '', url: '' }">
            @foreach ($photos as $label => $url)
                <a href="{{ $url }}" aria-label="Enlarge {{ strtolower($label) }} photo of {{ $project->title }}"
                    @click.prevent="active = '{{ $label }}'; url = $el.href; $refs.viewer.showModal()">
                    <img src="{{ $url }}" loading="lazy" alt="{{ $project->title }} · {{ $label }}">
                    <span>{{ $label }}</span>
                    <flux:icon.arrows-pointing-out class="size-4"/>
                </a>
            @endforeach
            <dialog x-ref="viewer" class="portfolio-viewer" aria-label="{{ $project->title }} photos"
                @click.self="$el.close()" @close="url = ''">
                <header>
                    <strong>{{ $project->title }}</strong>
                    <button type="button" aria-label="Close photo" @click="$refs.viewer.close()" autofocus><flux:icon.x-mark class="size-5"/></button>
                </header>
                <img :src="url || null" :alt="active + ' photo'">
                <footer>
                    @foreach ($photos as $label => $url)
                        <button type="button" :aria-pressed="active === '{{ $label }}'" data-photo="{{ $url }}"
                            @click="active = '{{ $label }}'; url = $el.dataset.photo">{{ $label }}</button>
                    @endforeach
                </footer>
            </dialog>
        </div>
    @endif
    <p class="whitespace-pre-line">{{ $details['description'] }}</p>
    @if ($details['result'])
        <div class="portfolio-result">
            <strong>Result</strong>
            <p class="whitespace-pre-line">{{ $details['result'] }}</p>
        </div>
    @endif
    @foreach (['skills' => 'Skills', 'tools' => 'Tools'] as $field => $label)
        @if ($details[$field])
            <div class="portfolio-tags">
                <strong>{{ $label }}</strong>
                @foreach ($details[$field] as $tag)<span>{{ $tag }}</span>@endforeach
            </div>
        @endif
    @endforeach
</div>
@unless ($owner)
    <x-profile-report-button :profile="$profile" :project="$project" :submission="$applicationPortfolio ?? null"/>
@endunless
