<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Models\Department;
use App\Models\Employer;
use App\Services\DistributionTraffic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class JobWidgetController
{
    private const SIZES = [3, 6, 10];

    private function authorizeOwner(Request $request, Employer $company): void
    {
        abort_unless($company->user_id === $request->user()->id && $company->status === EmployerStatus::Active, 403);
    }

    public function edit(Request $request, Employer $company): View
    {
        $this->authorizeOwner($request, $company);

        return view('employer.companies.widget', [
            'company' => $company,
            'sizes' => self::SIZES,
            'departments' => Department::where('is_active', true)->orderBy('sort_order')->get(['slug', 'name']),
        ]);
    }

    public function update(Request $request, Employer $company): RedirectResponse
    {
        $this->authorizeOwner($request, $company);
        $request->validate([
            'enabled' => ['required', 'boolean'],
            'layout' => ['sometimes', 'in:list,cards'],
            'size' => ['sometimes', 'in:'.implode(',', self::SIZES)],
            'department' => ['nullable', 'string', 'regex:/^[a-z0-9-]{1,100}$/D'],
            'accent' => ['sometimes', 'string', 'regex:/^#[a-fA-F0-9]{6}$/D'],
        ]);
        $enabled = $request->boolean('enabled');

        DB::transaction(function () use ($request, $company, $enabled) {
            $locked = Employer::lockForUpdate()->findOrFail($company->id);
            $this->authorizeOwner($request, $locked);
            // Repeated enables preserve installed snippets. Re-enabling after revocation issues a fresh URL.
            $locked->job_widget_id = $enabled ? ($locked->job_widget_id ?? (string) Str::uuid()) : null;
            $locked->saveOrFail();
        });

        return to_route('employer.companies.widget', $company)
            ->with('display', $request->only('layout', 'size', 'department', 'accent'))
            ->with('notice', $enabled
            ? 'Job widget enabled. Copy the code to your website.' : 'Job widget disabled. Previously issued links are inactive.');
    }

    public function preview(Request $request, Employer $company): Response
    {
        $this->authorizeOwner($request, $company);

        return $this->render($request, Employer::publicCareers()->whereKey($company)->first(), true);
    }

    public function show(Request $request, string $widget): Response
    {
        return $this->render($request, Employer::publicCareers()->where('job_widget_id', $widget)->first(), false);
    }

    private function render(Request $request, ?Employer $company, bool $preview): Response
    {
        $options = $request->query();
        $cards = ($options['layout'] ?? null) === 'cards';
        $accent = $options['accent'] ?? '';
        if (! is_string($accent) || ! preg_match('/^[a-fA-F0-9]{6}$/D', $accent)) {
            $accent = '096bc4';
        }
        $size = $options['size'] ?? null;
        $size = in_array($size, array_map('strval', self::SIZES), true) ? (int) $size : 6;
        $page = filter_var($options['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]) ?: 1;
        $department = $options['department'] ?? '';
        if (! is_string($department) || ! preg_match('/^[a-z0-9-]{0,100}$/D', $department)) {
            $department = '';
        }

        $jobs = $company?->publicOpenings()->with('employmentType')
            ->when($department !== '', fn ($q) => $q->whereHas('category.department', fn ($d) => $d->where('slug', $department)))
            ->latest('published_at')->latest('id')->paginate($size, page: $page)
            ->appends(['layout' => $cards ? 'cards' : 'list', 'accent' => $accent, 'size' => $size, 'department' => $department]);

        if (! $preview && $company && ($page === 1 || $jobs->isNotEmpty())) {
            DistributionTraffic::widget($request, $company, $cards);
        }

        return response()->view('job-widget', compact('company', 'jobs', 'cards', 'accent', 'preview'))
            ->withHeaders([
                'Cache-Control' => 'private, no-store',
                'X-Robots-Tag' => 'noindex, nofollow',
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
                'Content-Security-Policy' => "default-src 'none'; img-src 'self' https:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors ".($preview ? "'self'" : '*'),
            ]);
    }
}
