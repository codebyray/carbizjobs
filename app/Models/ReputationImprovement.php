<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ReputationImprovement extends Model
{
    protected $hidden = ['plan'];

    protected function casts(): array
    {
        return [
            'plan' => 'encrypted', 'review_on' => 'immutable_date', 'finished_at' => 'immutable_datetime',
            'baseline' => 'float', 'target' => 'float', 'final_score' => 'float',
        ];
    }

    public function progress(array $current): array
    {
        $count = $this->final_count ?? $current['count'];
        $score = $this->final_score ?? $current['average'];
        $new = $count - $this->baseline_count;

        return [
            'score' => $score,
            'additional' => $new,
            'change' => $new > 0 ? round($score - $this->baseline, 1) : null,
            'met' => $new > 0 && $score >= $this->target,
        ];
    }
}
