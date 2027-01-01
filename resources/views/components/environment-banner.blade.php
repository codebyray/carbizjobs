@if (config('app.show_environment_banner') && ($environment = \App\Support\DemoEnvironment::label()))
    <div class="environment-banner" data-environment="{{ strtolower($environment) }}" role="note">
        <strong>{{ $environment }} environment</strong>
        <span>Use test data only</span>
    </div>
@endif
