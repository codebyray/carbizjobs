@props(['step'])
<section class="em-card setup-card" aria-label="First job walkthrough">
    <div class="setup-top">
        <span class="em-kicker">First listing · Step {{ $step }} of 4</span>
        <x-employer.setup-help/>
    </div>
    <x-employer.setup-progress :step="$step"/>
    <div class="setup-top" x-cloak>
        <span class="setup-location" aria-live="polite" x-text="all ? 'All fields' : 'Editing · ' + labels[index]"></span>
        <button type="button" class="em-btn compact" @click="toggleGuide()" x-text="all ? 'Guide me' : 'Show all fields'"></button>
    </div>
</section>
