<x-employer.layout title="Embed jobs">
    <a class="em-link" href="{{ route('employer.companies.careers', $company) }}">← Career page</a>
    <div class="em-heading mt-4">
        <div>
            <h1>Embed jobs</h1>
            <p>Show {{ $company->name }} openings on your website. Each visit loads the latest public positions.</p>
        </div>
        @can('jobs.own.view')
            @can('applications.own.view')
                <a class="em-btn" href="{{ route('employer.analytics.distribution', ['company' => $company->id]) }}"><flux:icon.chart-bar class="size-4"/> Distribution analytics</a>
            @endcan
        @endcan
        <form id="widget-status" method="POST" action="{{ route('employer.companies.widget.update', $company) }}"
            @if ($company->job_widget_id) data-confirm="Disable all widgets for {{ $company->name }}? Existing embed codes will stop showing your jobs. You’ll need to replace them if you enable embedding again." @endif>
            @csrf @method('PUT')
            <input type="hidden" name="enabled" value="{{ $company->job_widget_id ? 0 : 1 }}">
            @if ($company->job_widget_id)
                <button class="em-btn danger"><flux:icon.x-circle class="size-4"/> Disable embedding</button>
            @else
                <button class="em-btn primary"><flux:icon.code-bracket class="size-4"/> Enable embedding</button>
            @endif
        </form>
    </div>
    <div class="grid items-start gap-5 lg:grid-cols-[minmax(290px,1fr)_minmax(0,2fr)]"
        x-data="{
            layout: @js(session('display.layout', 'list')), size: @js(session('display.size', '6')),
            department: @js(session('display.department') ?? ''), accent: @js(session('display.accent', '#096bc4')),
            narrow: false, result: '',
            get query() {
                const query = new URLSearchParams({layout: this.layout, size: this.size, accent: this.accent.slice(1)})
                if (this.department) query.set('department', this.department)
                return '?' + query.toString()
            },
            snippet() {
                const frame = document.createElement('iframe')
                frame.src = this.$root.dataset.widget + this.query
                frame.title = this.$root.dataset.title
                frame.loading = 'lazy'
                frame.referrerPolicy = 'no-referrer'
                frame.style.cssText = 'width:100%; height:620px; border:0; display:block'
                return frame.outerHTML
            },
            async copy() {
                this.result = ''
                const input = this.$refs.code
                try { await navigator.clipboard.writeText(input.value); this.result = 'copied' }
                catch { input.focus(); input.select(); this.result = 'manual' }
            }
        }"
        data-widget="{{ $company->job_widget_id ? route('jobs.widget', $company->job_widget_id) : '' }}"
        data-title="Open positions at {{ $company->name }}">
        <div class="grid min-w-0">
            <section class="em-card em-fields">
                <h2>Display options</h2>
                <label>Layout
                    <select form="widget-status" name="layout" x-model="layout"><option value="list">List</option><option value="cards">Cards</option></select>
                </label>
                <label>Department
                    <select form="widget-status" name="department" x-model="department">
                        <option value="">All departments</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->slug }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="em-pair">
                    <label>Jobs per page
                        <select form="widget-status" name="size" x-model="size">
                            @foreach ($sizes as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach
                        </select>
                    </label>
                    <label>Accent color
                        <input type="color" form="widget-status" name="accent" x-model.debounce.250ms="accent" class="cursor-pointer" style="height:46px;padding:5px">
                    </label>
                </div>
                <p class="text-sm">The widget uses your company name and logo. Confidential listings stay hidden.</p>
            </section>
            <section class="em-card em-fields">
                <h2>Website code</h2>
                @if ($company->job_widget_id)
                    <p class="text-sm">Paste this into a custom HTML block. To change the design, replace the code on your site.</p>
                    <label>Embed code
                        <textarea x-ref="code" readonly rows="5" class="font-mono text-xs" :value="snippet()" @focus="$el.select()"></textarea>
                    </label>
                    <button type="button" class="em-btn primary" @click="copy()"><flux:icon.clipboard-document class="size-4"/> Copy embed code</button>
                    <template x-if="result === 'copied'"><x-portal-toast message="Embed code copied."/></template>
                    <template x-if="result === 'manual'"><x-portal-toast error message="Code selected. Copy it with your keyboard."/></template>
                @else
                    <p>Enable embedding to get your code. Anyone with the link can display your public jobs.</p>
                @endif
            </section>
        </div>
        <section class="em-card em-fields min-w-0">
            <div class="em-row">
                <h2>Live preview</h2>
                <button type="button" class="em-btn compact" @click="narrow = !narrow" :aria-pressed="narrow">
                    <flux:icon.device-phone-mobile class="size-4"/><span x-text="narrow ? 'Full width' : 'Mobile preview'"></span>
                </button>
            </div>
            <iframe title="Job widget preview" class="mx-auto w-full rounded-xl bg-white" height="620"
                :style="narrow ? 'max-width: 375px' : ''"
                :src="@js(route('employer.companies.widget.preview', $company)) + query"></iframe>
            <p class="text-sm">Job links open in a new tab. To keep showing your brand when hiring pauses, <a class="em-link" href="{{ route('employer.companies.careers', $company) }}">keep your career page public</a> between openings.</p>
        </section>
    </div>
</x-employer.layout>
