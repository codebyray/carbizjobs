<?php

namespace App\Models;

use App\Enums\HiringStage;
use Illuminate\Database\Eloquent\Model;

final class PipelineActivity extends Model
{
    protected $hidden = ['note'];

    protected function casts(): array
    {
        return ['stage' => HiringStage::class, 'previous_stage' => HiringStage::class, 'note' => 'encrypted', 'follow_up_on' => 'immutable_date'];
    }
}
