<?php

namespace App\Http\Controllers\Employer;

use App\Enums\BusinessType;
use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\PlatformSetting;
use App\Models\ZipCode;
use App\Rules\PublicWebLink;
use App\Services\BoardNotices;
use App\Services\FoundingProgram;
use App\Support\EmployerOnboarding;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyController
{
    public function index(Request $request, ?array $verification = null): View
    {
        $perPage = 12;
        $page = null;
        if ($verification) {
            // Notification links should open over the page containing the selected company.
            $selected = $verification['company'];
            $preceding = $request->user()->employers()
                ->whereRowValues(['name', 'id'], '<', [$selected->name, $selected->id])->count();
            $page = intdiv($preceding, $perPage) + 1;
        }

        $companies = $request->user()->employers()->with(['latestReview', 'foundingMembership.grant', 'currentVerification'])
            ->withExists(['verifications as verification_pending' => fn ($q) => $q->where('status', 'pending')])->withCount('jobListings')
            ->withExists(['publicOpenings', 'openBilling', 'planGrants as has_grant' => fn ($q) => $q->current()])
            ->orderBy('name')->orderBy('id')->paginate($perPage, ['*'], 'page', $page)->withPath(route('employer.companies.index'));
        $responseStates = $request->user()->can('company.own.update')
            ? EmployerReputation::current()->whereIn('employer_id', $companies->pluck('id'))
                ->where('owner_id', $request->user()->id)->where('on_hold', false)->whereNotNull('published')
                ->whereNotNull('response_draft')->pluck('response_pending', 'employer_id')
            : [];

        return view('employer.companies.index', [
            'verification' => $verification,
            'program' => FoundingProgram::overview(),
            'companies' => $companies,
            'responseStates' => $responseStates,
        ]);
    }

    public function form(Request $request, ?Employer $company = null): View
    {
        if ($company) {
            abort_unless($company->user_id === $request->user()->id && $company->status !== EmployerStatus::Suspended, 403);
        }

        return view('employer.companies.form', [
            'company' => $company ?? new Employer,
            'guided' => (! $company || $company->status === EmployerStatus::Rejected) && EmployerOnboarding::available($request->user()),
        ]);
    }

    public function save(Request $request, ?Employer $company = null): RedirectResponse
    {
        $company ??= $request->user()->employers()->make();
        abort_unless($company->user_id === $request->user()->id && $company->status !== EmployerStatus::Suspended, 403);

        $values = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'business_type' => ['nullable', 'string', Rule::enum(BusinessType::class)],
            'website' => ['nullable', 'string', new PublicWebLink],
            'description' => ['nullable', 'string', 'max:3000'],
            'culture' => ['nullable', 'string', 'max:2000'],
            'benefits' => ['nullable', 'string', 'max:1500'],
            'cover' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:min_width=800,min_height=240,max_width=6000,max_height=4096'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'zip_code' => ['nullable', 'string', 'regex:/^\d{5}$/', 'exists:zip_codes,code'],
            'logo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ]);
        $values['zip_code'] ??= null;
        $zip = $request->filled('zip_code') ? ZipCode::findOrFail($values['zip_code']) : null;
        unset($values['logo'], $values['cover']);
        $images = ['logo' => 'company-logos', 'cover' => 'company-covers'];
        $uploads = [];

        try {
            foreach ($images as $field => $folder) {
                if ($request->hasFile($field)) {
                    $path = $request->file($field)->store($folder, 'public');
                    if (! $path) {
                        throw ValidationException::withMessages([$field => "Unable to store the $field. Please try again."]);
                    }
                    $uploads[$field] = $path;
                }
            }

            [$company, $previous] = DB::transaction(function () use ($company, $request, $values, $zip, $images, $uploads) {
                $profile = $company->exists ? Employer::lockForUpdate()->findOrFail($company->id) : $company;
                abort_unless($profile->user_id === $request->user()->id && $profile->status !== EmployerStatus::Suspended, 403);
                $previous = [];
                $profile->fill($values + ['city' => $zip?->city, 'state_code' => $zip?->state_code]);
                foreach ($images as $field => $folder) {
                    if (isset($uploads[$field]) || $request->boolean('remove_'.$field)) {
                        $attribute = $field.'_path';
                        if (Str::startsWith($profile->$attribute ?? '', $folder.'/')) {
                            $previous[] = $profile->$attribute;
                        }
                        $profile->$attribute = $uploads[$field] ?? null;
                    }
                }

                if ($profile->isDirty(['name', 'logo_path', 'cover_path', 'website']) || $profile->status === EmployerStatus::Rejected) {
                    $profile->status = EmployerStatus::Pending;
                }
                $profile->save();
                if ($profile->status === EmployerStatus::Pending && ($profile->wasRecentlyCreated || $profile->wasChanged('status'))) {
                    BoardNotices::companySubmitted($profile);
                }

                return [$profile, $previous];
            });
        } catch (\Throwable $error) {
            if ($uploads) {
                Storage::disk('public')->delete(array_values($uploads));
            }

            // Two new employers can reserve the same name before either transaction commits.
            if (! $company->exists && $error instanceof UniqueConstraintViolationException && str_contains($error->getMessage(), 'profile_slug')) {
                throw ValidationException::withMessages(['name' => 'Another company just registered this name. Save again to get a unique profile link.']);
            }

            throw $error;
        }

        if ($previous) {
            Storage::disk('public')->delete($previous);
        }

        if ($request->boolean('posting') && PlatformSetting::option('posting') && $request->user()->can('jobs.own.create')) {
            $key = $request->input('template');

            return to_route('employer.listings.create', [
                'company' => $company->id,
                'template' => (is_int($key) || is_string($key)) && preg_match('/^[a-z0-9-]{1,100}$/D', $key) ? $key : null,
            ]);
        }

        return to_route('employer.companies.index')->with('notice', $company->status === EmployerStatus::Pending
            ? 'Company saved and submitted for review. Your profile and jobs are hidden until approval.'
            : 'Company profile saved.');
    }

    public function location(string $zip): array
    {
        return ZipCode::findOrFail($zip)->only('city', 'state_code');
    }
}
