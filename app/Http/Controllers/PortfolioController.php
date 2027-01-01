<?php

namespace App\Http\Controllers;

use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\PortfolioProject;
use App\Models\User;
use App\Services\PortfolioAnalytics;
use App\Services\PortfolioEngagement;
use App\Services\ProfileImage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PortfolioController
{
    public function activity(Request $request, int $id, int $revision): Response
    {
        PortfolioEngagement::record($request, $id, $revision);

        return response()->noContent();
    }

    public function analytics(Request $request): View
    {
        $data = $request->validate(['days' => 'sometimes|integer|in:7,30,90']);

        return view('candidate.portfolio.analytics', PortfolioAnalytics::candidate($request->user(), (int) ($data['days'] ?? 30)));
    }

    public function index(Request $request): View
    {
        $profile = CandidateProfile::where('user_id', $request->user()->id)->first();
        $projects = PortfolioProject::where('user_id', $request->user()->id)->latest('id')->get();

        return view('candidate.portfolio.index', compact('profile', 'projects'));
    }

    public function edit(Request $request, ?int $id = null): View
    {
        $project = $id ? $this->own($request, $id) : new PortfolioProject;

        return view('candidate.portfolio.edit', compact('project'));
    }

    private function own(Request $request, int $id, bool $lock = false): PortfolioProject
    {
        return PortfolioProject::where('user_id', $request->user()->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function current(Request $request, int $id): PortfolioProject
    {
        $project = $this->own($request, $id, true);
        if ($request->integer('revision') !== $project->revision) {
            throw ValidationException::withMessages(['revision' => 'This project changed in another tab. Reload before making changes.']);
        }

        return $project;
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        $image = 'nullable|file|max:4096|mimes:jpg,jpeg,png,webp|dimensions:min_width=100,min_height=100,max_width=4096,max_height=4096';
        $data = $request->validate([
            'revision' => 'required|integer|min:0',
            'title' => 'required|string|max:100',
            'description' => 'required|string|max:2000',
            'result' => 'nullable|string|max:600',
            'completed' => 'nullable|date_format:Y-m|after_or_equal:1900-01|before_or_equal:'.today()->format('Y-m'),
            'skills' => 'nullable|string|max:400',
            'tools' => 'nullable|string|max:400',
            'before_photo' => $image,
            'after_photo' => $image,
            'remove_before_photo' => 'sometimes|boolean',
            'remove_after_photo' => 'sometimes|boolean',
            'visibility' => 'prohibited',
        ]);
        $details = ['description' => $data['description'], 'result' => $data['result'] ?? null, 'completed' => $data['completed'] ?? null];
        foreach (['skills', 'tools'] as $field) {
            $tags = collect(explode(',', $data[$field] ?? ''))->map(fn ($tag) => trim($tag))
                ->filter(fn ($tag) => $tag !== '')->uniqueStrict()->values();
            if ($tags->count() > 12 || $tags->contains(fn ($tag) => mb_strlen($tag) > 60)) {
                throw ValidationException::withMessages([$field => "Enter up to 12 $field, each 60 characters or fewer."]);
            }
            $details[$field] = $tags->all();
        }

        $written = [];
        try {
            DB::transaction(function () use ($request, $id, $data, $details, &$written) {
                $user = User::lockForUpdate()->findOrFail($request->user()->id);
                if ($id) {
                    $project = $this->current($request, $id);
                    $project->revision++;
                } else {
                    if (PortfolioProject::where('user_id', $user->id)->count() >= PortfolioProject::LIMIT) {
                        throw ValidationException::withMessages(['title' => 'Your portfolio is full. Remove a project before adding another.']);
                    }
                    $project = new PortfolioProject;
                    $project->user_id = $user->id;
                }
                $project->title = $data['title'];
                $project->details = $details;
                $old = $project->photoIds();
                foreach (PortfolioProject::PHOTOS as $field => $label) {
                    if ($request->hasFile($field)) {
                        $project->$field = (string) Str::uuid();
                        $path = $project->path($project->$field);
                        $written[] = $path;
                        ProfileImage::store($request->file($field), $path, false, $field);
                    } elseif ($request->boolean('remove_'.$field)) {
                        $project->$field = null;
                    }
                }
                $project->saveOrFail();
                $this->removePhotos($project, array_diff($old, $project->photoIds()));
            });
        } catch (\Throwable $error) {
            if ($written) {
                Storage::disk('local')->delete($written);
            }
            throw $error;
        }

        return to_route('candidate.portfolio.index')->with('notice', $id ? 'Project saved.' : 'Private project created.');
    }

    public function visibility(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['revision' => 'required|integer|min:1', 'visibility' => ['required', Rule::in(array_keys(PortfolioProject::AUDIENCES))]]);
        DB::transaction(function () use ($request, $id, $data) {
            $project = $this->current($request, $id);
            if ($data['visibility'] !== 'private' && ! CandidateProfile::where('user_id', $project->user_id)->exists()) {
                throw ValidationException::withMessages(['visibility' => 'Create your professional profile before choosing a project audience.']);
            }
            $project->visibility = $data['visibility'];
            if ($project->visibility === 'private') {
                PortfolioProject::unlinkApplications(PortfolioProject::whereKey($project->id));
            }
            $project->revision++;
            $project->saveOrFail();
        });

        return to_route('candidate.portfolio.index')->with('notice', 'Project visibility updated.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $request->validate(['revision' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $id) {
            $project = $this->current($request, $id);
            $project->delete();
            $this->removePhotos($project, $project->photoIds());
        });

        return to_route('candidate.portfolio.index')->with('notice', 'Project deleted.');
    }

    private function removePhotos(PortfolioProject $project, array $ids): void
    {
        if ($ids) {
            $paths = array_map($project->path(...), $ids);
            DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
        }
    }

    public function photo(Request $request, int $id, string $photo): StreamedResponse
    {
        return $this->image($this->own($request, $id), $photo);
    }

    public function applicationPhoto(Request $request, int $id, int $project, string $photo): StreamedResponse
    {
        $entry = ApplicationSubmission::readableByEmployer($request->user())->findOrFail($id);
        $sample = $entry->portfolioProjects()->readableBy($request->user())
            ->where('portfolio_projects.user_id', $entry->user_id)->findOrFail($project);

        return $this->image($sample, $photo);
    }

    public function sharedPhoto(Request $request, string $handle, int $id, string $photo): StreamedResponse
    {
        $profile = CandidateProfile::readableBy($request->user())->where('handle', $handle)->firstOrFail();
        $project = PortfolioProject::onProfile($profile, CandidateProfile::approvedEmployer($request->user()))->findOrFail($id);

        return $this->image($project, $photo);
    }

    private function image(PortfolioProject $project, string $photo): StreamedResponse
    {
        abort_unless(in_array($photo, $project->photoIds(), true), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($project->path($photo)), 404);

        return $disk->response($project->path($photo), 'project.jpg', ['Content-Type' => 'image/jpeg']);
    }
}
