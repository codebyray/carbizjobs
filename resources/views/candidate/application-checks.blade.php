<section class="em-card application-checks" x-cloak aria-labelledby="check-title">
    <div class="apply-header">
        <h2 id="check-title">Application readiness</h2>
        <span class="em-badge" :class="ready ? 'active' : 'pending'" role="status"
              x-text="ready ? (reviewing ? 'Required details complete' : 'Ready for review') : 'Missing details'"></span>
    </div>
    <ul>
        <li>
            <strong>Experience</strong>
            <span x-text="resume ? 'Resume selected' : (hasExperience ? 'Summary included' : 'Add a summary or resume')"></span>
        </li>
        <li x-show="required">
            <strong>Required questions</strong>
            <span x-text="(required - missing) + ' of ' + required + ' complete'"></span>
        </li>
        <li x-show="qualifications">
            <strong>Qualifications (optional)</strong>
            <span x-text="answered + ' of ' + qualifications + ' answered'"></span>
        </li>
        <li>
            <strong>Cover letter (optional)</strong>
            <span x-text="hasLetter ? 'Included' : 'Not included'"></span>
        </li>
    </ul>
    <p class="message" x-show="invalidOptional">Correct or clear the invalid optional answer before continuing.</p>
    <button type="button" class="em-link" x-show="!ready && !reviewing" @click="focusMissing()">Go to first missing detail ↑</button>
    <p class="message" x-show="olderPdf" role="status">
        Your draft has changed since you saved this PDF. Preview the selected file before sending.
        @can('profile.own.view')
            <a class="em-link" href="{{ route('candidate.resumes.index') }}" target="_blank" rel="noopener">Review my resumes ↗</a>
        @endcan
    </p>
</section>
