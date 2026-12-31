<?php

namespace App\Services;

use App\Models\HiringMember;
use App\Models\PipelineEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class HiringCollaboration
{
    public static function closed(PipelineEntry $card): bool
    {
        return in_array($card->stage, PipelineEntry::CLOSED, true) || $card->confirmedHire()->exists();
    }

    // A team seat cannot expand access to an application-only card.
    private static function seats(PipelineEntry $card): Builder
    {
        return HiringMember::where('employer_id', $card->employer_id)->where('owner_id', $card->user_id)
            ->whereNotNull('accepted_at')
            ->when(! $card->profile, fn ($q) => $q->where('user_id', $card->assigned_to))
            ->when($card->profile, fn ($q, $profile) => $q->where('user_id', '!=', $profile->user_id));
    }

    public static function recipient(PipelineEntry $card, int $id, bool $edit): User
    {
        if ($id !== $card->user_id) {
            self::seats($card)->where('user_id', $id)->when($edit, fn ($q) => $q->where('role', 'recruiter'))
                ->lockForUpdate()->firstOrFail();
        }
        $member = User::activePortalMember('employer', ...HiringMember::PERMISSIONS)->findOrFail($id);
        abort_unless((! $edit || $member->can('applications.own.update'))
            && PipelineEntry::forTeam($member, $edit)->whereKey($card->id)->exists(), 404);

        return $member;
    }

    public static function panel(Request $request, PipelineEntry $card): array
    {
        $viewer = $request->user();
        $editable = $viewer->can('applications.own.update') && PipelineEntry::forTeam($viewer, true)->whereKey($card->id)->exists();
        $closed = self::closed($card);
        $people = $assignees = collect();
        if ($editable) {
            $seats = self::seats($card)->pluck('role', 'user_id');
            $people = User::activePortalMember('employer', ...HiringMember::PERMISSIONS)
                ->whereKey($seats->keys()->push($card->user_id))->with(['roles.permissions', 'permissions'])
                ->orderBy('name')->get(['id', 'name'])->keyBy('id');
            $assignees = $people->filter(fn ($user) => $user->can('applications.own.update')
                && ($user->id === $card->user_id || $seats->get($user->id) === 'recruiter'));
            $people = $people->except($viewer->id);
        }

        $tasks = $card->tasks()->where('status', 'open')->with('assignee:id,name')->orderBy('due_on')->orderBy('id')->get();
        $notes = $card->activities()->where('team_note', true)->whereNull('recommendation')
            ->with(['actor:id,name', 'mentions:id,name'])->latest('id');
        $focus = $request->integer('note');
        if ($focus) {
            $notes->whereKey($focus);
        }
        $notes = $notes->simplePaginate(8)->appends(['tab' => 'team'])->fragment('team-notes');
        $evaluations = $card->activities()->whereIn('id', $card->activities()->whereNotNull('recommendation')
            ->selectRaw('MAX(id)')->groupBy('actor_id'))->with('actor:id,name')->latest('id')->get();

        return compact('editable', 'closed', 'people', 'assignees', 'tasks', 'notes', 'focus', 'evaluations');
    }
}
