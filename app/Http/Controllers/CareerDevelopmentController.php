<?php

namespace App\Http\Controllers;

use App\Models\CareerGoal;
use App\Models\TrainingRecord;
use App\Services\SkillGapAnalysis;
use App\Support\CareerPaths;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CareerDevelopmentController
{
    private const TITLE = ['required', 'string', 'max:120', 'not_regex:/[<>\p{C}]/u'];

    public function index(Request $request, SkillGapAnalysis $analysis): View
    {
        $user = $request->user();
        $editable = $user->can('profile.own.update');
        $guides = CareerPaths::guides();
        $roles = CareerPaths::roles($guides);
        $goals = $user->careerGoals()->orderByRaw('target_on is null')->orderBy('target_on')->latest('id')->get();
        [$finished, $active] = $goals->partition(fn ($goal) => $goal->completed_on !== null);
        $selected = $request->query('role');
        abort_if($selected !== null && (! is_string($selected) || ! isset($roles[$selected])), 404);
        $selected ??= $active->pluck('role')->merge($user->recommendation_preferences['categories'] ?? [])
            ->first(fn ($key) => isset($roles[$key]));
        $role = $roles[$selected] ?? null;
        $suggestions = [];
        if ($role && $user->can('jobs.view')) {
            $gap = $analysis->analyze($user, $role, false);
            $suggestions = array_slice($gap['required'] + $gap['ideas'], 0, 3);
        }

        $certificates = $user->certifications()->whereNotNull('expires_on')
            ->orderByRaw('expires_on < ?', [today()->toDateString()])->orderBy('expires_on')->get();
        $renewals = $certificates->filter(fn ($cert) => ! $cert->expired() && $cert->expires_on->lte(today()->addDays(30)))->count();
        $records = $user->trainingRecords()->latest('completed_on')->latest('id')->paginate(6)
            ->appends(['role' => $selected])->fragment('training-history');
        $hours = (float) $user->trainingRecords()->sum('hours');

        return view('candidate.development', compact('editable', 'guides', 'roles', 'goals', 'active', 'finished',
            'selected', 'role', 'suggestions', 'certificates', 'renewals', 'records', 'hours'));
    }

    public function saveGoal(Request $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => self::TITLE,
            'role' => ['nullable', 'string', Rule::in(array_keys(CareerPaths::roles(CareerPaths::guides())))],
            'target_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'milestones' => ['nullable', 'string', 'max:1600'],
        ]);
        $steps = preg_split('/\R/u', $data['milestones'] ?? '');
        $titles = array_values(array_filter(array_map(Str::squish(...), $steps), fn ($title) => $title !== ''));
        validator(['milestones' => $titles], [
            'milestones' => ['array', 'max:'.CareerGoal::STEPS],
            'milestones.*' => [...self::TITLE, 'distinct:ignore_case'],
        ])->validate();

        DB::transaction(function () use ($request, $id, $data, $titles) {
            $user = $request->user();
            if ($id) {
                $goal = $user->careerGoals()->lockForUpdate()->findOrFail($id);
                $this->checkRevision($request, $goal);
                if ($goal->completed_on) {
                    throw ValidationException::withMessages(['goal' => 'Reopen the goal before editing it.']);
                }
            } else {
                $user->newQuery()->lockForUpdate()->findOrFail($user->id);
                if ($user->careerGoals()->count() >= CareerGoal::LIMIT) {
                    throw ValidationException::withMessages(['goal' => 'Delete an old goal before adding another.']);
                }
                $goal = $user->careerGoals()->make();
            }
            $goal->title = $data['title'];
            $goal->target_on = $data['target_on'] ?? null;
            $goal->role = $data['role'] ?? null;
            $goal->setSteps($titles);
            $goal->save();
        });

        return $this->saved($id ? 'Goal updated.' : 'Goal added.');
    }

    public function toggle(Request $request, int $id, ?int $step = null): RedirectResponse
    {
        $complete = DB::transaction(function () use ($request, $id, $step) {
            $goal = $request->user()->careerGoals()->lockForUpdate()->findOrFail($id);
            $this->checkRevision($request, $goal);
            $goal->toggle($step);
            $goal->save();

            return $step === null ? (bool) $goal->completed_on : (bool) $goal->milestones[$step]['completed_on'];
        });

        return $this->saved(($step === null ? 'Goal' : 'Milestone').($complete ? ' completed.' : ' reopened.'));
    }

    public function saveTraining(Request $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => self::TITLE,
            'provider' => ['nullable', 'string', 'max:120', 'not_regex:/[<>\p{C}]/u'],
            'completed_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:today'],
            'hours' => ['nullable', 'numeric', 'decimal:0,2', 'between:0.01,9999.99'],
        ]);
        DB::transaction(function () use ($request, $id, $data) {
            $records = $request->user()->trainingRecords();
            if ($id) {
                $record = $records->lockForUpdate()->findOrFail($id);
                $this->checkRevision($request, $record);
            } else {
                $record = $records->make();
            }
            $record->forceFill($data)->save();
        });

        return $this->saved($id ? 'Training updated.' : 'Training recorded.');
    }

    public function deleteGoal(Request $request, int $id): RedirectResponse
    {
        return $this->remove($request, $request->user()->careerGoals()->findOrFail($id));
    }

    public function deleteTraining(Request $request, int $id): RedirectResponse
    {
        return $this->remove($request, $request->user()->trainingRecords()->findOrFail($id));
    }

    private function remove(Request $request, CareerGoal|TrainingRecord $item): RedirectResponse
    {
        $revision = $request->validate(['revision' => 'required|integer|min:1'])['revision'];
        if (! $item->newQuery()->where('user_id', $request->user()->id)->whereKey($item->id)->where('revision', $revision)->delete()) {
            $this->stale();
        }

        return $this->saved($item instanceof CareerGoal ? 'Goal deleted.' : 'Training deleted.');
    }

    private function checkRevision(Request $request, CareerGoal|TrainingRecord $item): void
    {
        $revision = $request->validate(['revision' => 'required|integer|min:1'])['revision'];
        if ((int) $revision !== $item->revision) {
            $this->stale();
        }
        $item->revision++;
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['revision' => 'This entry has changed. Review the latest version and try again.']);
    }

    private function saved(string $notice): RedirectResponse
    {
        return to_route('candidate.development.index')->with('notice', $notice);
    }
}
