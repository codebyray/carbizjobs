<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\CandidateCertification;
use App\Models\CertificationReview;
use App\Models\User;
use App\Services\NoticeCenter;
use App\Support\AutomotiveDetails;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Throwable;

final class CandidateCertificationController
{
    public function index(Request $request): View
    {
        $owner = $request->user();
        $certifications = $owner->certifications()->with('latestReview')
            ->withExists(['reviews as has_current_decision' => fn ($q) => $q->whereNotNull('reviewed_at')->whereNull('superseded_at')])
            ->orderByRaw('case when expires_on is null then 1 when expires_on < ? then 2 else 0 end', [today()->toDateString()])
            ->orderBy('expires_on')->latest('id')->get();
        $suggestions = [];
        if ($owner->can(['jobs.view', 'profile.own.update'])) {
            $preferences = CandidateCertification::withoutManaged($owner->recommendation_preferences ?? [], $certifications);
            foreach (CandidateCertification::KINDS as $kind => $label) {
                foreach ($preferences[$kind.'_certifications'] ?? [] as $name) {
                    $suggestions[] = compact('kind', 'name');
                }
            }
        }

        return view('candidate.certifications', compact('certifications', 'suggestions'));
    }

    public function history(Request $request, int $id): View
    {
        $item = $request->user()->certifications()->findOrFail($id);
        $history = $item->reviews()->latest('id')->get([
            'id', 'status', 'request_type', 'previous_review_id', 'consented_at', 'reviewed_at',
            'superseded_at', 'feedback', 'appeal_reason',
        ]);

        return view('candidate.certification-history', compact('item', 'history'));
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        $owner = $request->user();
        if ($id !== null) {
            $owner->certifications()->findOrFail($id);
        }
        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in(array_keys(CandidateCertification::KINDS))],
            'name' => ['required', 'string', 'max:80', 'not_regex:/[<>,|\p{C}]/u'],
            'issued_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('issued_on'), 'after_or_equal:issued_on')],
            'visibility' => ['required', 'string', Rule::in(array_keys(CandidateCertification::VISIBILITY))],
            'use_for_matching' => ['sometimes', 'boolean'],
            'file' => ['nullable', 'file', 'extensions:pdf,png,jpg,jpeg', 'max:'.(CandidateCertification::MAX_MB * 1024)],
            'remove_file' => ['sometimes', 'boolean', 'prohibits:file'],
            'revision' => [Rule::requiredIf($id !== null), 'integer', 'min:1'],
        ]);
        $name = Str::squish($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Enter a certification name or code.']);
        }
        if ($data['kind'] === 'ase') {
            $name = Str::upper(AutomotiveDetails::key('ase_certifications', $name));
            if (! preg_match('/^[A-Z]{1,5}[0-9]{1,3}$/D', $name)) {
                throw ValidationException::withMessages(['name' => 'Enter one ASE code, such as A5 or L1.']);
            }
        }
        $data['name'] = $name;

        return $this->persist($owner, $id, $data);
    }

    public function renew(Request $request, int $id): RedirectResponse
    {
        $owner = $request->user();
        $owner->certifications()->where('kind', 'ase')->findOrFail($id);
        $data = $this->validateSubmission($request, [
            'issued_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expires_on' => ['required', 'date_format:Y-m-d', 'after:today'],
            'file' => ['required', 'file', 'extensions:pdf,png,jpg,jpeg', 'max:'.(CandidateCertification::MAX_MB * 1024)],
        ]);

        return $this->persist($owner, $id, $data, renew: true);
    }

    private function persist(User $owner, ?int $id, array $data, bool $renew = false): RedirectResponse
    {
        $file = $data['file'] ?? null;
        $document = $file ? $this->inspect($file) : null;
        $path = $file ? 'certifications/'.$owner->id.'/'.Str::uuid().'.bin' : null;

        try {
            $closed = DB::transaction(function () use ($owner, $id, $data, $file, $document, $path, $renew) {
                $user = User::lockForUpdate()->findOrFail($owner->id);
                $all = $user->certifications()->get();
                if (! $id && $all->count() >= CandidateCertification::LIMIT) {
                    throw ValidationException::withMessages(['name' => 'Your library is full. Edit or delete an existing certification.']);
                }
                $item = $id ? $all->find($id) : $user->certifications()->make();
                abort_unless($item, 404);
                if ($id) {
                    $this->checkRevision($item, $data['revision']);
                    $item->revision++;
                }
                if ($renew) {
                    // Preserve the credential and audience from the locked revision.
                    abort_unless($item->kind === 'ase', 404);
                    $data += $item->only(['name', 'kind', 'visibility', 'use_for_matching']);
                    if ($item->expires_on && $data['expires_on'] <= $item->expires_on->toDateString()) {
                        throw ValidationException::withMessages(['expires_on' => 'Enter an expiration date later than the current one.']);
                    }
                    if (! $item->expired() && $item->reviews()->where('status', 'pending')->exists()) {
                        throw ValidationException::withMessages(['review' => 'Withdraw the pending request before submitting a renewal.']);
                    }
                }
                $wasExpired = $item->expired();
                $previous = $id ? $item->reviewDetails() : null;
                $item->kind = $data['kind'];
                $item->name = $data['name'];
                $key = $item->key();
                if ($all->contains(fn ($other) => $other->id !== $id && $other->kind === $item->kind && $other->key() === $key)) {
                    throw ValidationException::withMessages(['name' => 'You already have this certification. Edit it to record a renewal.']);
                }

                $item->issued_on = $data['issued_on'] ?? null;
                $item->expires_on = $data['expires_on'] ?? null;
                if ($id && $item->visibility !== $data['visibility']) {
                    $item->reviews()->where('badge_visible', true)->update(['badge_visible' => false]);
                }
                $item->visibility = $data['visibility'];
                $item->shared_label = $item->visibility === 'private' ? null : $item->label();
                $item->use_for_matching = (bool) ($data['use_for_matching'] ?? false);
                if ($file || ! empty($data['remove_file'])) {
                    $this->removeAfterCommit($item->path);
                    if ($file && ! Storage::disk('local')->put($path, Crypt::encryptString($file->get()), 'private')) {
                        throw ValidationException::withMessages(['file' => 'Could not save your document. Try again.']);
                    }
                    $item->path = $path;
                    $item->forceFill($document ?? ['filename' => null, 'size' => null, 'mime' => null]);
                }
                $item->save();

                $preferences = $user->recommendation_preferences ?? [];
                $remaining = CandidateCertification::withoutManaged($preferences, [$item]);
                if ($remaining !== $preferences) {
                    $user->recommendation_preferences = $remaining;
                    $user->save();
                }

                if ($previous && $previous !== $item->reviewDetails()) {
                    $item->reviews()->whereNotNull('reviewed_at')->whereNull('superseded_at')->update(['superseded_at' => now(), 'badge_visible' => false]);

                    $closed = $item->reviews()->where('status', 'pending')->update(['status' => $wasExpired ? 'expired' : 'superseded']);
                    if ($renew) {
                        $this->submit($item, 'renewal', $item->latestReview()->first());
                    }

                    return $closed;
                }

                return false;
            });
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        if ($renew) {
            return to_route('candidate.certifications.index')->with('notice', 'Renewal submitted for review. Your badge stays hidden until you share a new approval.');
        }
        if ($closed) {
            return to_route('candidate.certifications.index')->with('notice', 'Certification updated. The previous review request was closed.');
        }

        return to_route('candidate.certifications.index')->with('notice', $id ? 'Certification updated.' : 'Certification added.');
    }

    private function validateSubmission(Request $request, array $rules): array
    {
        return $request->validate($rules + [
            'revision' => ['required', 'integer', 'min:1'],
            'consent' => ['accepted'],
            'consent_version' => ['required', 'integer', Rule::in([CertificationReview::CONSENT_VERSION])],
        ], [
            'consent.accepted' => 'Confirm that review staff may inspect this document.',
            'consent_version.in' => 'The review terms changed. Reload this page and review them again.',
        ]);
    }

    public function requestReview(Request $request, int $id, ?int $review = null): RedirectResponse
    {
        $data = $this->validateSubmission($request, [
            'file' => ['prohibited'],
            'appeal_reason' => $review !== null ? ['required', 'string', 'min:10', 'max:1000'] : ['prohibited'],
        ]);

        DB::transaction(function () use ($request, $id, $review, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $item = $user->certifications()->findOrFail($id);
            $this->checkRevision($item, $data['revision']);

            if ($item->kind !== 'ase' || $item->expired()) {
                throw ValidationException::withMessages(['review' => 'Only current ASE certifications are eligible for review.']);
            }
            if ($item->reviews()->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['review' => 'This certification is already awaiting review.']);
            }
            $previous = $item->latestReview()->first();
            if ($review !== null) {
                abort_unless($previous?->id === $review && $previous->appealable(), 404);
                $this->submit($item, 'appeal', $previous, $data['appeal_reason']);

                return;
            }
            if ($item->reviews()->whereNotNull('reviewed_at')->whereNull('superseded_at')->exists()) {
                throw ValidationException::withMessages(['review' => 'Update the credential or its document before requesting another review.']);
            }
            $this->submit($item, $previous ? 'resubmission' : 'initial', $previous);
        });

        return to_route('candidate.certifications.index')->with('notice', $review ? 'Appeal submitted for review.' : 'Document review requested.');
    }

    // Called with the candidate locked, after validating fresh consent and the saved revision.
    private function submit(CandidateCertification $item, string $type, ?CertificationReview $previous, ?string $reason = null): void
    {
        $digest = CertificationReview::evidenceDigest($item);
        if (! $digest) {
            throw ValidationException::withMessages(['review' => 'Add a readable document to this certification before requesting review.']);
        }
        if ($type === 'appeal' && $digest !== $previous->evidence_digest) {
            throw ValidationException::withMessages(['review' => 'The evidence changed. Correct the certification and resubmit it instead.']);
        }

        $review = $item->reviews()->forceCreate([
            'request_type' => $type,
            'previous_review_id' => $previous?->id,
            'appeal_reason' => $reason,
            'submitted_revision' => $item->revision,
            'consent_version' => CertificationReview::CONSENT_VERSION,
            'consented_at' => now(),
            'evidence_digest' => $digest,
        ]);
        $item->increment('revision');
        NoticeCenter::admins(NoticeTopic::CertificationQueue, 'Certification review requested',
            'A candidate submitted a document for review.', 'admin.certification-reviews.index',
            ['review' => $review->id], $item->user_id, 'credential-request-'.$review->id);
    }

    public function badge(Request $request, int $id, int $review): RedirectResponse
    {
        $request->validate(['revision' => 'required|integer|min:1', 'visible' => 'required|boolean']);
        $visible = $request->boolean('visible');

        DB::transaction(function () use ($request, $id, $review, $visible) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $item = $user->certifications()->findOrFail($id);
            $this->checkRevision($item, $request->integer('revision'));
            $decision = $item->latestReview()->approved()->findOrFail($review);
            if ($visible && ($item->kind !== 'ase' || ! $item->path || $item->expired() || ! $item->shared_label)) {
                throw ValidationException::withMessages(['badge' => 'Choose a shared audience for a current ASE certification first.']);
            }

            $decision->badge_visible = $visible;
            $decision->save();
            $item->increment('revision');
        });

        return to_route('candidate.certifications.index')->with('notice', $visible
            ? 'Badge enabled for your selected audience.' : 'Badge hidden.');
    }

    public function withdrawReview(Request $request, int $id, int $review): RedirectResponse
    {
        DB::transaction(function () use ($request, $id, $review) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $item = $user->certifications()->findOrFail($id);
            $pending = $item->reviews()->where('status', 'pending')->lockForUpdate()->findOrFail($review);
            $pending->status = 'withdrawn';
            $pending->save();
            $item->increment('revision');
        });

        return to_route('candidate.certifications.index')->with('notice', 'Review request withdrawn. Your document stays in your library.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $item = $user->certifications()->findOrFail($id);
            $this->checkRevision($item, $request->integer('revision'));
            $item->delete();
            $this->removeAfterCommit($item->path);
        });

        return to_route('candidate.certifications.index')->with('notice', 'Certification deleted.');
    }

    private function checkRevision(CandidateCertification $item, int $revision): void
    {
        if ($item->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'This certification changed. Reload the page and review the latest version.']);
        }
    }

    private function removeAfterCommit(?string $path): void
    {
        if ($path) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($path));
        }
    }

    private function inspect(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $mime = $file->getMimeType();
        $valid = match ($mime) {
            'application/pdf' => $extension === 'pdf' && str_starts_with($file->get(), '%PDF-') && str_contains(substr($file->get(), -4096), '%%EOF'),
            'image/png', 'image/jpeg' => in_array($extension, $mime === 'image/png' ? ['png'] : ['jpg', 'jpeg'], true)
                && ($image = @getimagesize($file->path())) && $image['mime'] === $mime && $image[0] * $image[1] <= 25000000,
            default => false,
        };
        if (! $valid) {
            throw ValidationException::withMessages(['file' => 'Choose a valid PDF, PNG or JPEG. Images must be 25 megapixels or smaller.']);
        }

        $name = Str::of(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))
            ->replaceMatches('/[\p{C}\/\\\\]+/u', ' ')->squish()->limit(100, '')->toString();

        return ['filename' => ($name ?: 'Certification').'.'.$extension, 'size' => $file->getSize(), 'mime' => $mime];
    }

    public function file(Request $request, int $id): Response
    {
        $item = $request->user()->certifications()->whereNotNull('path')->findOrFail($id);
        $bytes = $item->readDocument();
        abort_if($bytes === null, 404);
        $preview = $request->boolean('preview');

        return response($bytes, 200, [
            'Content-Type' => $preview ? $item->mime : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($preview ? 'inline' : 'attachment', $item->filename, str_replace(['%', '/', '\\'], '_', Str::ascii($item->filename))),
            'Content-Security-Policy' => "default-src 'none'; object-src 'self'; frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
