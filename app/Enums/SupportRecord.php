<?php

namespace App\Enums;

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

enum SupportRecord: string
{
    case Account = 'user';
    case Company = 'company';
    case Job = 'job';
    case Report = 'report';

    public function allowed(User $user): bool
    {
        return match ($this) {
            self::Account => $user->can('users.view'),
            self::Company => $user->can('employers.view'),
            self::Report => $user->can(['reports.view', 'jobs.moderate']),
            self::Job => $user->can(['employers.view', 'jobs.view', 'jobs.moderate']),
        };
    }

    public function column(): string
    {
        return 'related_'.$this->value.'_id';
    }

    public function query(): Builder
    {
        return match ($this) {
            self::Account => User::select('id', 'name', 'email'),
            self::Company => Employer::select('id', 'name'),
            self::Report => JobReport::select('id', 'reason', 'resolution'),
            self::Job => JobListing::select('id', 'title', 'employer_id')->where('status', '!=', ListingStatus::Draft)
                ->has('employer')->with('employer:id,name'),
        };
    }

    public function label(Model $record): string
    {
        $name = match ($this) {
            self::Account => $record->name.' · '.$record->email,
            self::Company => $record->name,
            self::Report => JobReport::REASONS[$record->reason].' · '.($record->resolution ?? 'Open'),
            self::Job => $record->title.' · '.$record->employer->name,
        };

        return '#'.$record->id.' · '.$name;
    }

    public static function links(User $user, SupportTicket $ticket): array
    {
        $links = [];
        foreach (self::cases() as $type) {
            if (! $type->allowed($user)) {
                continue;
            }
            $id = $ticket->{$type->column()};
            $record = $id ? $type->query()->find($id) : null;
            $route = match ($type) {
                self::Account => 'admin.users.show',
                self::Company => 'admin.companies.show',
                self::Job => 'admin.listings.show',
                self::Report => 'admin.reports.index',
            };
            $links[$type->value] = $record ? ['label' => $type->label($record), 'url' => route($route, $type === self::Report ? ['report' => $id] : $id)] : null;
        }

        return $links;
    }
}
