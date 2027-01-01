<?php

namespace App\Http\Controllers\Employer;

use App\Actions\ReviewSubmission;
use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\ZipCode;
use App\Services\BoardNotices;
use App\Services\CareerMedia;
use App\Services\ProfileImage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class CareerPageController
{
    private function authorizeEdit(Request $request, Employer $company): void
    {
        abort_unless($request->user()->id === $company->user_id && $company->status !== EmployerStatus::Suspended, 403);
    }

    public function edit(Request $request, Employer $company): View
    {
        $this->authorizeEdit($request, $company);

        return view('employer.companies.careers', [
            'company' => $company, 'media' => CareerMedia::allowed($company),
            'version' => ReviewSubmission::version($company),
            'live' => Employer::publicCareers()->whereKey($company)->exists(),
        ]);
    }

    public function update(Request $request, Employer $company): RedirectResponse
    {
        $this->authorizeEdit($request, $company);
        $data = $request->validate([
            'version' => ['required', 'string', 'size:64'],
            'keep_careers_live' => ['required', 'boolean'],
            'accept_general_applications' => ['sometimes', 'boolean'],
            'career_growth' => ['nullable', 'string', 'max:2000'],
            'locations_ready' => ['sometimes', 'boolean'],
            'locations' => ['sometimes', 'array', 'list', 'max:20'],
            'locations.*' => ['array:name,zip'],
            'locations.*.name' => ['required', 'string', 'max:80'],
            'locations.*.zip' => ['required', 'string', 'regex:/^\d{5}$/'],
            'career_video' => ['nullable', 'string', 'max:500'],
            'remove_video' => ['sometimes', 'boolean'],
            'remove' => ['sometimes', 'array', 'list', 'max:6'],
            'remove.*' => ['required', 'uuid', 'distinct', Rule::in(array_column($company->career_photos ?? [], 'id'))],
            'captions' => ['sometimes', 'array', 'max:6'],
            'captions.*' => ['required', 'string', 'max:140'],
            'uploads' => ['sometimes', 'array', 'max:6'],
            'uploads.*' => ['array:image,caption'],
            'uploads.*.image' => ['nullable', 'required_with:uploads.*.caption', 'file', 'image', 'mimes:png,jpg,jpeg,webp',
                'max:4096', 'dimensions:min_width=320,min_height=200,max_width=4096,max_height=4096'],
            'uploads.*.caption' => ['nullable', 'required_with:uploads.*.image', 'string', 'max:140'],
        ], [
            'uploads.*.caption.required_with' => 'Add a short description for each workplace photo.',
            'uploads.*.image.required_with' => 'Choose a photo for each new description.',
            'locations.*.zip.regex' => 'Enter a five-digit US ZIP code for each location.',
        ]);

        $locations = $this->locations($data['locations'] ?? []);
        $photos = array_values(array_filter($company->career_photos ?? [],
            fn ($photo) => ! in_array($photo['id'], $data['remove'] ?? [], true)));
        $uploads = array_filter($data['uploads'] ?? [], fn ($row) => isset($row['image']));
        if (count($photos) + count($uploads) > 6) {
            throw ValidationException::withMessages(['uploads' => 'Keep up to six photos. Remove a photo before adding another.']);
        }
        $video = CareerMedia::canonical($data['career_video'] ?? null);
        if ($request->filled('career_video') && ! $video) {
            throw ValidationException::withMessages(['career_video' => 'Enter a public HTTPS YouTube or Vimeo video link.']);
        }
        $editingMedia = $video || $uploads || ! empty($data['captions']);
        $this->checkChanges($company, $data['version'], $editingMedia);
        $newFiles = [];
        try {
            foreach ($uploads as $key => $upload) {
                $id = (string) Str::uuid();
                $newFiles[] = $path = CareerMedia::path($company, $id);
                ProfileImage::store($upload['image'], $path, false, "uploads.$key.image");
                $photos[] = ['id' => $id, 'caption' => $upload['caption']];
            }

            $profile = DB::transaction(function () use ($company, $request, $data, $locations, $photos, $video, $newFiles, $editingMedia) {
                $profile = Employer::lockForUpdate()->findOrFail($company->id);
                $this->authorizeEdit($request, $profile);
                $this->checkChanges($profile, $data['version'], $editingMedia);
                foreach ($photos as $key => $photo) {
                    $photos[$key]['caption'] = $data['captions'][$photo['id']] ?? $photo['caption'];
                }
                $profile->keep_careers_live = $data['keep_careers_live'];
                if (isset($data['accept_general_applications'])) {
                    $profile->accept_general_applications = $data['accept_general_applications'];
                }
                $profile->career_growth = $data['career_growth'] ?? null;
                if ($request->boolean('locations_ready') || array_key_exists('locations', $data)) {
                    $profile->career_locations = $locations ?: null;
                }
                $profile->career_photos = $photos ?: null;
                if ($request->boolean('remove_video') || array_key_exists('career_video', $data)) {
                    $profile->career_video = $request->boolean('remove_video') ? null : $video;
                }
                if ($newFiles || ($profile->career_video && $profile->isDirty('career_video')) || $profile->status === EmployerStatus::Rejected) {
                    $profile->status = EmployerStatus::Pending;
                }
                $profile->saveOrFail();
                if ($profile->status === EmployerStatus::Pending && $profile->wasChanged('status')) {
                    BoardNotices::companySubmitted($profile);
                }

                return $profile;
            });
        } catch (Throwable $error) {
            if ($newFiles) {
                Storage::disk('local')->delete($newFiles);
            }
            throw $error;
        }

        foreach ($data['remove'] ?? [] as $id) {
            DB::afterCommit(fn () => Storage::disk('local')->delete(CareerMedia::path($profile, $id)));
        }

        return to_route('employer.companies.careers', $profile)->with('notice', $profile->status === EmployerStatus::Pending
            ? 'Career page saved. Your profile and listings are hidden until approval.' : 'Career page saved.');
    }

    // Reject stale or unauthorized uploads before decoding, then recheck under the row lock.
    private function checkChanges(Employer $company, string $version, bool $editingMedia): void
    {
        if (! hash_equals(ReviewSubmission::version($company), $version)) {
            throw ValidationException::withMessages(['version' => 'This company changed. Reload and check the saved page before editing.']);
        }
        if ($editingMedia && ! CareerMedia::allowed($company)) {
            throw ValidationException::withMessages(['uploads' => 'This company needs career page media access. Check your plan.']);
        }
    }

    private function locations(array $rows): array
    {
        $zips = ZipCode::whereIn('code', array_column($rows, 'zip'))->get()->keyBy('code');
        $locations = [];
        foreach ($rows as $key => $row) {
            $zip = $zips->get($row['zip']);
            if (! $zip) {
                throw ValidationException::withMessages(["locations.$key.zip" => 'Choose a valid US ZIP code for each location.']);
            }
            $locations[] = ['name' => $row['name'], 'zip' => $zip->code, 'city' => $zip->city, 'state' => $zip->state_code];
        }

        return $locations;
    }

    public function previewPhoto(Request $request, Employer $company, string $photo): StreamedResponse
    {
        abort_unless($company->user_id === $request->user()->id, 403);

        return CareerMedia::photo($company, $photo);
    }

    public function reviewPhoto(Employer $company, string $photo): StreamedResponse
    {
        return CareerMedia::photo($company, $photo);
    }
}
