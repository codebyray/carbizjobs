<?php

namespace App\Http\Controllers\Employer;

use App\Models\ListingImport;
use App\Models\PlatformSetting;
use App\Services\ListingImportReview;
use App\Support\JobCsv;
use App\Support\JobTemplateLibrary;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListingImportController
{
    private const PREVIEW_MINUTES = 20;

    public function index(Request $request): View
    {
        return view('employer.listings.import', [
            'posting' => PlatformSetting::option('posting'),
            'companies' => $request->user()->employers()->accepting()->orderBy('name')->get(),
            'imports' => ListingImport::ownedBy($request->user())->with('employer')->latest('id')->paginate(10),
            ...JobTemplateLibrary::formOptions(),
        ]);
    }

    public function sample(): StreamedResponse
    {
        return JobCsv::sample();
    }

    public function preview(Request $request): View
    {
        abort_unless(PlatformSetting::option('posting'), 403);
        $request->validate([
            'employer_id' => ['required', 'integer'],
            'csv' => ['required', 'file', 'extensions:csv', 'max:2048'],
        ]);
        $company = $request->user()->employers()->accepting()->findOrFail($request->integer('employer_id'));
        $rows = JobCsv::read($request->file('csv'));
        $review = new ListingImportReview($company, $rows);
        $token = (string) Str::uuid();

        // Only previously approved rows can become drafts, even if another listing later closes.
        Cache::put($this->key($request, $token), [
            'company' => $company->id,
            'rows' => array_intersect_key($rows, $review->drafts),
            'fingerprint' => hash('sha256', serialize($review->drafts)),
            'report' => $review->report(),
            'invalid' => $review->invalid,
            'duplicates' => $review->duplicates,
        ], now()->addMinutes(self::PREVIEW_MINUTES));

        return view('employer.listings.import-preview', [
            'company' => $company, 'review' => $review, 'token' => $token,
            'minutes' => self::PREVIEW_MINUTES,
        ]);
    }

    public function report(Request $request, string $token): StreamedResponse|RedirectResponse
    {
        $preview = Cache::get($this->key($request, $token));
        if (! $preview) {
            return $this->expired();
        }
        $request->user()->employers()->findOrFail($preview['company']);

        return JobCsv::download('skipped-jobs.csv', $preview['report']);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        abort_unless(PlatformSetting::option('posting'), 403);
        $key = $this->key($request, $token);
        $preview = Cache::get($key);
        if (! $preview || ! $preview['rows']) {
            return $this->expired();
        }

        try {
            $import = DB::transaction(function () use ($preview, $request, $token) {
                $company = $request->user()->employers()->accepting()->lockForUpdate()->findOrFail($preview['company']);
                if (ListingImport::where('token', $token)->exists()) {
                    return null;
                }

                $review = new ListingImportReview($company, $preview['rows']);
                if ($preview['fingerprint'] !== hash('sha256', serialize($review->drafts))) {
                    return null;
                }

                $import = ListingImport::forceCreate([
                    'user_id' => $request->user()->id, 'employer_id' => $company->id, 'token' => $token,
                    'created_count' => count($review->drafts), 'invalid_count' => $preview['invalid'],
                    'duplicate_count' => $preview['duplicates'],
                ]);

                foreach ($review->drafts as $data) {
                    $job = $company->jobListings()->make($data);
                    $job->listing_import_id = $import->id;
                    $job->saveOrFail();
                }

                return $import;
            });
        } catch (ValidationException $exception) {
            return to_route('employer.imports.index')->withErrors(['csv' => 'No drafts created. '.$exception->getMessage()]);
        }

        Cache::forget($key);
        if (! $import) {
            return to_route('employer.imports.index')->withErrors(['csv' => 'The preview has changed or was already used. Check your imports before uploading again.']);
        }

        return to_route('employer.imports.show', $import)->with('notice', trans_choice(
            'One draft created.|:count drafts created.', $import->created_count, ['count' => $import->created_count]
        ));
    }

    public function show(Request $request, int $import): View
    {
        $batch = ListingImport::ownedBy($request->user())->with('employer')->findOrFail($import);

        return view('employer.listings.import-results', [
            'batch' => $batch,
            'listings' => $batch->listings()->where('employer_id', $batch->employer_id)->orderBy('id')->paginate(25),
        ]);
    }

    private function key(Request $request, string $token): string
    {
        return 'listing-import:'.$request->user()->id.':'.$token;
    }

    private function expired(): RedirectResponse
    {
        return to_route('employer.imports.index')->withErrors(['csv' => 'Preview expired or unavailable. Upload your CSV again.']);
    }
}
