<?php

namespace App\Http\Controllers;

use App\Models\Employer;
use App\Support\EmployerDiscovery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmployerShortlistController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $lists = $user->employerShortlists()->withCount('entries')->orderBy('id')->get();
        $list = $lists->firstWhere('id', $request->integer('list'));
        abort_if($request->filled('list') && ! $list, 404);
        $entries = $user->savedEmployers()
            ->when($list, fn ($query) => $query->whereAttachedTo($list, 'shortlists'))
            ->when($request->filled('company'), fn ($query) => $query->where('employer_id', $request->integer('company')))
            ->with([
                'shortlists' => fn ($query) => $query->where('user_id', $user->id),
                'employer' => fn ($query) => $query->publicCareers()->select('id', 'name', 'business_type', 'profile_slug', 'logo_path')
                    ->withBusinessBadge()->withCount('publicOpenings'),
            ])->latest('id')->paginate(12)->appends($request->only('list', 'company'));
        $follows = $user->can('job-alerts.own.view')
            ? $user->employerFollows()->whereIn('employer_id', $entries->pluck('employer_id'))->get()->keyBy('employer_id')
            : collect();

        return response()->view('candidate.saved-employers', compact('lists', 'list', 'entries', 'follows'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $company): RedirectResponse
    {
        $employer = Employer::publicCareers()->findOrFail($company);
        $entry = $request->user()->savedEmployers()->firstOrCreate(['employer_id' => $company]);
        $url = match ($request->input('from')) {
            'directory' => EmployerDiscovery::directoryUrl($request, $company),
            'profile' => $employer->publicUrl(),
            'comparison' => route('companies.compare'),
            'matches' => route('candidate.employers.index'),
            'following' => route('candidate.following.index', ['page' => max(1, $request->integer('page'))]),
            default => route('candidate.employers.saved'),
        };

        return redirect()->to($url)->with('savedCompany', $company)->with('notice', $entry->wasRecentlyCreated
            ? 'Employer saved privately.' : 'Employer already saved.');
    }

    public function update(Request $request, int $company): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['present', 'nullable', 'string', 'max:2000'],
            'lists' => ['sometimes', 'array', 'list', 'max:30'],
            'lists.*' => ['integer', 'distinct', 'min:1'],
            'new_list' => ['nullable', 'string', 'max:60'],
        ]);
        DB::transaction(function () use ($request, $company, $data) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            $entry = $user->savedEmployers()->where('employer_id', $company)->lockForUpdate()->firstOrFail();
            $ids = $data['lists'] ?? [];
            abort_unless($user->employerShortlists()->whereKey($ids)->count() === count($ids), 404);
            if (filled($data['new_list'] ?? null)) {
                $ids[] = $this->writeList($request, $data['new_list']);
            }
            $entry->note = $data['note'];
            $entry->save();
            $entry->shortlists()->sync($ids);
        });

        return to_route('candidate.employers.saved', ['company' => $company])->with('notice', 'Private note and shortlists saved.');
    }

    public function remove(Request $request, int $company): RedirectResponse
    {
        $request->user()->savedEmployers()->where('employer_id', $company)->firstOrFail()->delete();

        return to_route('candidate.employers.saved')->with('notice', 'Employer and private note removed.');
    }

    public function listName(Request $request, ?int $list = null): RedirectResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:60']])['name'];
        $id = DB::transaction(function () use ($request, $name, $list) {
            $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);

            return $this->writeList($request, $name, $list);
        });

        return to_route('candidate.employers.saved', ['list' => $id])->with('notice', $list ? 'Shortlist renamed.' : 'Shortlist created.');
    }

    private function writeList(Request $request, string $name, ?int $list = null): int
    {
        $lists = $request->user()->employerShortlists()->get();
        $target = $list ? $lists->find($list) : $request->user()->employerShortlists()->make();
        abort_unless($target, 404);
        if (! $list && $lists->count() >= 30) {
            throw ValidationException::withMessages(['name' => 'You can keep up to 30 employer shortlists.']);
        }
        if ($lists->contains(fn ($other) => $other->id !== $list && mb_strtolower($other->name) === mb_strtolower($name))) {
            throw ValidationException::withMessages(['name' => 'Choose a different shortlist name.']);
        }
        $target->name = $name;
        $target->save();

        return $target->id;
    }

    public function deleteList(Request $request, int $list): RedirectResponse
    {
        $request->user()->employerShortlists()->findOrFail($list)->delete();

        return to_route('candidate.employers.saved')->with('notice', 'Shortlist deleted. Your saved employers and notes were kept.');
    }
}
