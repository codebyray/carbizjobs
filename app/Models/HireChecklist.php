<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class HireChecklist extends Model
{
    public const MAX_ITEMS = 20;

    protected $hidden = ['items'];

    protected function casts(): array
    {
        return ['items' => 'encrypted:array', 'revision' => 'integer'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public static function availableFor(NewHire $hire): Builder
    {
        $offer = $hire->offer;
        $department = $offer->listing->category->department_id;

        return self::where('owner_id', $offer->owner_id)->where('employer_id', $offer->employer_id)
            ->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', $department))
            ->orderBy('name');
    }

    public static function starters(): array
    {
        $sets = [
            'dealership' => ['Dealership orientation', null, [
                ['Arrange building access and a name badge', 'employer', -3],
                ['Review parking and staff entrance information', 'candidate', -1],
                ['Introduce the team and walk through the dealership', 'employer', 0],
            ]],
            'technicians' => ['Technician shop setup', 'technicians', [
                ['Assign a service bay and arrange shop equipment access', 'employer', -3],
                ['Confirm which hand tools and safety gear to bring', 'candidate', -2],
                ['Schedule a lift and shop safety orientation', 'employer', 0],
                ['Review the inspection and repair order workflow', 'candidate', 1],
            ]],
            'sales' => ['Sales floor orientation', 'sales', [
                ['Prepare CRM access and a sales mentor', 'employer', -2],
                ['Review the current vehicle lineup', 'candidate', -1],
                ['Walk through the test drive and key checkout process', 'employer', 0],
            ]],
            'service' => ['Service drive orientation', 'service', [
                ['Set up service scheduling and repair order access', 'employer', -2],
                ['Review the service drive check-in process', 'candidate', 0],
                ['Arrange a shadow shift with a senior advisor', 'employer', 1],
            ]],
            'parts' => ['Parts counter setup', 'parts', [
                ['Set up the electronic parts catalog', 'employer', -2],
                ['Tour the parts bins and pickup area', 'candidate', 0],
                ['Review core returns and special orders', 'candidate', 1],
            ]],
        ];

        return array_map(function ($set) {
            [$name, $department, $rows] = $set;
            $items = array_map(fn ($row) => array_combine(['title', 'assignee', 'day_offset'], $row), $rows);

            return compact('name', 'department', 'items');
        }, $sets);
    }
}
