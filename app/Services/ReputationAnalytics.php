<?php

namespace App\Services;

use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\HiringReviewCase;
use App\Models\ReputationImprovement;
use Carbon\CarbonImmutable;

final class ReputationAnalytics
{
    public const MIN_OWNERS = 5;

    // Only companies with public career pages contribute to benchmarks. Weight owners
    // equally so one multi-location operator can't supply a whole comparison group.
    public function benchmarks(?Employer $company = null): array
    {
        $query = EmployerReputation::current()->where('on_hold', false)->whereNotNull('published')
            ->whereIn('employer_id', Employer::publicCareers()->select('id'))
            ->when($company, fn ($query) => $query->where('owner_id', '!=', $company->user_id))
            ->select(['owner_id', 'employers.business_type', 'published']);

        $groups = [];
        $type = $company?->business_type;
        foreach ($query->cursor() as $peer) {
            foreach ($peer->published['categories'] as $key => $score) {
                if ($score['count'] < EmployerReputation::MINIMUM) {
                    continue;
                }
                $groups[$key]['platform'][$peer->owner_id][] = $score['average'];
                if ($type && $peer->business_type === $type->value) {
                    $groups[$key]['type'][$peer->owner_id][] = $score['average'];
                }
            }
        }
        $results = [];
        foreach ($groups as $key => $group) {
            $matched = count($group['type'] ?? []) >= self::MIN_OWNERS;
            $owners = $matched ? $group['type'] : $group['platform'];
            if (count($owners) >= self::MIN_OWNERS) {
                $results[$key] = [
                    'group' => $matched ? $type->label() : 'Platform-wide',
                    'owners' => count($owners),
                    'median' => round(collect($owners)->map(fn ($values) => array_sum($values) / count($values))->median(), 1),
                ];
            }
        }

        return $results;
    }

    public function overview(): array
    {
        $rows = EmployerReputation::current()->select(['on_hold', 'response_pending', 'published', 'previous_scores'])
            ->selectRaw('pending IS NOT NULL AS waiting, published_response IS NOT NULL AS replied')->cursor();
        $coverage = ['profiles' => 0, 'ratings' => 0, 'interviews' => 0, 'responses' => 0, 'held' => 0, 'waiting' => 0, 'drafts' => 0];
        $trends = [];
        foreach ($rows as $row) {
            if ($row->on_hold) {
                $coverage['held']++;

                continue;
            }
            $coverage['waiting'] += $row->waiting;
            $coverage['drafts'] += $row->response_pending;
            if (! $row->published) {
                continue;
            }
            $categories = $row->published['categories'];
            $coverage['profiles']++;
            $coverage['ratings'] += $categories['overall']['count'];
            $coverage['interviews'] += $categories['interview']['count'] ?? 0;
            $coverage['responses'] += $row->replied;
            foreach ($categories as $key => $score) {
                $trends[$key] ??= ['total' => 0, 'higher' => 0, 'same' => 0, 'lower' => 0];
                $trends[$key]['total']++;
                if ($previous = $row->previous_scores[$key] ?? null) {
                    $direction = match ($score['average'] <=> $previous['average']) {
                        1 => 'higher', -1 => 'lower', default => 'same',
                    };
                    $trends[$key][$direction]++;
                }
            }
        }
        $coverage['cases'] = HiringReviewCase::where('status', 'open')->count();

        return compact('coverage', 'trends');
    }

    public function activity(CarbonImmutable $start, CarbonImmutable $until): array
    {
        $events = AdminAuditEvent::where('outcome', 'completed')->where('created_at', '>=', $start)->where('created_at', '<', $until)
            ->where(fn ($q) => $q->where('action', 'like', 'reputation-%')->orWhere('action', 'like', 'rating-case-%'))
            ->selectRaw('action, count(*) as total')->groupBy('action')->pluck('total', 'action');
        $finished = ReputationImprovement::where('finished_at', '>=', $start)->where('finished_at', '<', $until)
            ->where('status', 'completed')
            ->selectRaw('count(*) as completed, count(case when final_count > baseline_count then 1 end) as measured,
                count(case when final_count > baseline_count and final_score >= target then 1 end) as met')->first();

        return [
            'Summaries published' => $events->get('reputation-publish', 0),
            'Responses approved' => $events->get('reputation-approve-response', 0),
            'Responses returned' => $events->get('reputation-return-response', 0),
            'Reports and disputes filed' => HiringReviewCase::where('created_at', '>=', $start)->where('created_at', '<', $until)->count(),
            'Holds placed' => $events->get('reputation-hide', 0) + $events->get('rating-case-hold', 0),
            'Holds lifted' => $events->get('reputation-restore', 0) + $events->get('rating-case-restore', 0),
            'Improvement plans started' => ReputationImprovement::where('created_at', '>=', $start)->where('created_at', '<', $until)->count(),
            'Plans completed' => $finished->completed,
            'Completed with new ratings' => $finished->measured,
            'Met target with new ratings' => $finished->met,
        ];
    }
}
