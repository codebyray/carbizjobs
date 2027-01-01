<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\TradeSchool;
use App\Services\NoticeCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SchoolPartnershipController
{
    public function apply(Request $request, int $id): RedirectResponse
    {
        $message = $request->validate(['message' => 'required|string|min:15|max:1000', 'company' => 'required|integer'])['message'];
        $company = $request->integer('company');
        DB::transaction(function () use ($request, $id, $company, $message) {
            $school = TradeSchool::verified()->lockForUpdate()->findOrFail($id);
            abort_if($school->owner_id === $request->user()->id, 403);
            $employer = $request->user()->employers()->where('status', EmployerStatus::Active)->findOrFail($company);
            $partnership = $school->partnerships()->where('employer_id', $company)->first() ?? $school->partnerships()->make();
            if (in_array($partnership->status, ['pending', 'accepted'], true)) {
                throw ValidationException::withMessages(['company' => 'There is already an open request or partnership with this school.']);
            }
            $partnership->employer_id = $company;
            $partnership->owner_id = $employer->user_id;
            $partnership->message = $message;
            $partnership->status = 'pending';
            $partnership->revision++;
            $partnership->saveOrFail();
            NoticeCenter::send($school->company->user, NoticeTopic::Companies, 'New school partnership request',
                $employer->name.' would like to partner with '.$school->name.'.', 'employer.schools.index', ['company' => $school->employer_id]);
        }, 3);

        return to_route('employer.schools.index', compact('company'))->with('notice', 'Partnership request sent.');
    }

    public function decide(Request $request, int $id, int $partnership): RedirectResponse
    {
        $data = $request->validate(['decision' => 'required|in:accepted,declined,withdrawn,ended', 'revision' => 'required|integer']);
        DB::transaction(function () use ($request, $id, $partnership, $data) {
            $school = TradeSchool::lockForUpdate()->findOrFail($id);
            $link = $school->partnerships()->lockForUpdate()->findOrFail($partnership);
            $schoolSide = $school->owner_id === $request->user()->id;
            $own = $schoolSide ? $school : $link;
            $other = $schoolSide ? $link : $school;
            abort_unless($own->owner_id === $request->user()->id && $own->company?->user_id === $own->owner_id, 403);
            $decision = $data['decision'];
            $allowed = $schoolSide ? ['accepted', 'declined', 'ended'] : ['withdrawn', 'ended'];
            abort_unless(in_array($decision, $allowed, true), 403);
            if ($link->revision !== (int) $data['revision'] || $link->status !== ($decision === 'ended' ? 'accepted' : 'pending')) {
                throw ValidationException::withMessages(['decision' => 'This request has changed. Check its current status.']);
            }
            if ($decision === 'accepted') {
                abort_unless(TradeSchool::verified()->whereKey($school)->exists() && $school->partnerships()->eligible()->whereKey($link)->exists(), 404);
            }
            if ($decision === 'ended') {
                foreach (['school_job_listings', 'school_hiring_events'] as $table) {
                    DB::table($table)->where('trade_school_id', $id)->where('employer_id', $link->employer_id)->delete();
                }
            }
            $link->status = $decision;
            $link->revision++;
            $link->saveOrFail();
            if ($other->company?->user_id === $other->owner_id) {
                NoticeCenter::send($other->company->user, NoticeTopic::Companies, 'School partnership '.$decision,
                    $own->company->name.' · Partnership '.$decision.'.', 'employer.schools.index', ['company' => $other->employer_id]);
            }
        }, 3);

        return back()->with('notice', 'Partnership '.$data['decision'].'.');
    }
}
