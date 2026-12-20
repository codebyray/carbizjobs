<x-employer.layout title="Audit event">
    <a class="em-link" href="{{ route('admin.audit.index', $filters) }}">← Back to audit log</a>
    @include('admin.audit.details', ['modal' => false])
</x-employer.layout>
