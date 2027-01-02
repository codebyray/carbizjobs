@php
    $sites = \App\Models\EmployerFaq::sites($company);
    $locations = array_intersect_key($sites, $faqs->keyBy('site')->all());
    unset($locations['company']);
@endphp
<section id="faqs" class="careers-faq" aria-labelledby="faq-heading" x-data="employerFaqs">
    <h2 id="faq-heading">Frequently asked questions</h2>
    <p>Answers from {{ $company->name }}</p>
    <div class="faq-filters" x-cloak>
        <label>Search FAQs
            <input type="search" x-model="search" placeholder="Search questions and answers">
        </label>
        @if ($locations)
            <label>Workplace
                <select x-model="site">
                    <option value="">All locations</option>
                    @foreach ($locations as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endif
    </div>
    <div class="faq-result" x-show="search || site" x-cloak>
        <span role="status" x-text="count ? count + (count === 1 ? ' answer' : ' answers') : 'No matching answers'"></span>
        <button type="button" @click="search = ''; site = ''">Clear filters</button>
    </div>
    @foreach ($faqs as $faq)
        <details data-site="{{ $faq->site }}">
            <summary>
                <span class="faq-label">{{ \App\Models\EmployerQuestion::TOPICS[$faq->topic] }} · {{ $sites[$faq->site] }}</span>
                <span>{{ $faq->question }}</span>
                <flux:icon.chevron-down class="size-5"/>
            </summary>
            <p>{{ $faq->answer }}</p>
            @if ($canVote)
                @php($vote = $votes->get($faq->id))
                <form data-faq-feedback method="post" action="{{ route('companies.faqs.feedback', [$company->profile_slug, $faq]) }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $faq->revision }}">
                    <span>Was this helpful?</span>
                    <div class="help-vote-buttons">
                        <button type="submit" name="helpful" value="1" aria-pressed="{{ $vote ? 'true' : 'false' }}"><flux:icon.hand-thumb-up class="size-4"/> Yes</button>
                        <button type="submit" name="helpful" value="0" aria-pressed="{{ $vote !== null && !$vote ? 'true' : 'false' }}"><flux:icon.hand-thumb-down class="size-4"/> No</button>
                    </div>
                </form>
            @endif
        </details>
    @endforeach
</section>
