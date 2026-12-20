<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\ZipCode;
use App\Rules\PublicWebLink;
use App\Services\BoardNotices;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CompanyController
{
    public function index(Request $request): View
    {
        return view('employer.companies.index', [
            'companies' => $request->user()->employers()->with('latestReview')->withCount('jobListings')->orderBy('name')->paginate(12),
        ]);
    }

    public function form(Request $request, ?Employer $company = null): View
    {
        if ($company) {
            abort_unless($company->user_id === $request->user()->id && $company->status !== EmployerStatus::Suspended, 403);
        }

        return view('employer.companies.form', ['company' => $company ?? new Employer]);
    }

    public function save(Request $request, ?Employer $company = null): RedirectResponse
    {
        $company ??= $request->user()->employers()->make();
        abort_unless($company->user_id === $request->user()->id && $company->status !== EmployerStatus::Suspended, 403);

        $values = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'website' => ['nullable', 'string', new PublicWebLink],
            'description' => ['nullable', 'string', 'max:3000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'zip_code' => ['nullable', 'string', 'regex:/^\d{5}$/', 'exists:zip_codes,code'],
            'logo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ]);
        $values['zip_code'] ??= null;
        $zip = $request->filled('zip_code') ? ZipCode::findOrFail($values['zip_code']) : null;
        unset($values['logo']);
        $path = null;
        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('company-logos', 'public');
            if (! $path) {
                throw ValidationException::withMessages(['logo' => 'Unable to store the logo. Please try again.']);
            }
        }

        try {
            [$company, $previous] = DB::transaction(function () use ($company, $request, $values, $zip, $path) {
                $profile = $company->exists ? Employer::lockForUpdate()->findOrFail($company->id) : $company;
                abort_unless($profile->user_id === $request->user()->id && $profile->status !== EmployerStatus::Suspended, 403);
                $previous = $profile->logo_path;
                $profile->fill($values + ['city' => $zip?->city, 'state_code' => $zip?->state_code]);
                if ($path || $request->boolean('remove_logo')) {
                    $profile->logo_path = $path;
                }

                if ($profile->isDirty(['name', 'logo_path']) || $profile->status === EmployerStatus::Rejected) {
                    $profile->status = EmployerStatus::Pending;
                }
                $profile->save();
                if ($profile->status === EmployerStatus::Pending && ($profile->wasRecentlyCreated || $profile->wasChanged('status'))) {
                    BoardNotices::companySubmitted($profile);
                }

                return [$profile, $previous];
            });
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }

            throw $error;
        }

        if ($previous && $previous !== $company->logo_path && Str::startsWith($previous, 'company-logos/')) {
            Storage::disk('public')->delete($previous);
        }

        if ($request->boolean('posting')) {
            return to_route('employer.listings.create', ['company' => $company->id]);
        }

        return to_route('employer.companies.index')->with('notice', 'Company profile saved.');
    }

    public function location(string $zip): array
    {
        return ZipCode::findOrFail($zip)->only('city', 'state_code');
    }
}
