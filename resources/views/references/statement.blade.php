@php($statement = $reference->statement)
<div class="grid min-w-0 gap-3 rounded-xl bg-[var(--soft)] p-4 text-sm">
    <div>
        <strong>{{ $statement['title'] }}{{ filled($statement['company'] ?? null) ? ' · '.$statement['company'] : '' }}</strong>
        <p>{{ \App\Models\ProfessionalReference::RELATIONSHIPS[$statement['relationship']] }} · {{ $reference->consented_at->format('M j, Y') }}</p>
    </div>
    <blockquote class="whitespace-pre-line leading-6">{{ $statement['body'] }}</blockquote>
    <p>Written for {{ $reference->requested_for }}</p>
</div>
