<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\PipelineEntry;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class ApplicantSelection
{
    public const LIMIT = 4;

    // Persist only source IDs. A session selection never grants access to a record.
    public function current(Request $request, ?string $add = null, ?string $remove = null, bool $clear = false): Collection
    {
        $viewer = $request->user();
        $key = 'applicant_comparison.'.$viewer->id;
        $saved = $request->session()->get($key, []);
        $keys = $clear ? collect() : collect($saved)->reject(fn ($id) => $id === $remove);
        if ($add) {
            $keys->push($add);
        }

        $items = $this->resolve($viewer, $keys->unique());
        if ($add) {
            abort_unless($items->has($add), 404);
            if ($items->pluck('listing.id')->unique()->count() > 1) {
                throw ValidationException::withMessages(['add' => 'Choose people for the same job listing or clear your comparison first.']);
            }
            if ($items->duplicates('candidate')->isNotEmpty()) {
                throw ValidationException::withMessages(['add' => 'This person is already in the comparison.']);
            }
            if ($items->count() > self::LIMIT) {
                throw ValidationException::withMessages(['add' => 'Remove someone before adding a fifth person.']);
            }
        }

        $items = $items->where('listing.id', $items->first()['listing']->id ?? null)->unique('candidate');
        if ($saved !== $items->keys()->all()) {
            $request->session()->put($key, $items->keys()->all());
        }

        return $items;
    }

    private function resolve(User $viewer, Collection $keys): Collection
    {
        $ids = fn ($source) => $keys->filter(fn ($key) => str_starts_with($key, $source.'-'))
            ->map(fn ($key) => (int) explode('-', $key)[1])->all();
        $items = [];
        if ($applications = $ids('application')) {
            $entries = ApplicationSubmission::readableByEmployer($viewer)->whereKey($applications)
                ->with('listing.employer:id,user_id,name')->get();
            foreach ($entries as $entry) {
                $items['application-'.$entry->id] = [
                    'candidate' => $entry->user_id, 'name' => $entry->applicant['name'],
                    'listing' => $entry->listing, 'entry' => $entry,
                    'url' => route('employer.applicants.record', $entry),
                ];
            }
        }
        if ($pipeline = $ids('pipeline')) {
            // Linked submissions must come through the application access check above.
            $cards = PipelineEntry::forTeam($viewer)->whereKey($pipeline)->whereNull('application_submission_id')
                ->whereHas('profile')->with(['profile:id,user_id,display_name', 'listing.employer:id,user_id,name'])->get();
            foreach ($cards as $card) {
                $items['pipeline-'.$card->id] = [
                    'candidate' => $card->profile->user_id, 'name' => $card->profile->display_name,
                    'listing' => $card->listing, 'entry' => null,
                    'url' => route('employer.pipeline.record', $card),
                ];
            }
        }

        return $keys->filter(fn ($key) => isset($items[$key]))->mapWithKeys(fn ($key) => [$key => $items[$key]]);
    }
}
