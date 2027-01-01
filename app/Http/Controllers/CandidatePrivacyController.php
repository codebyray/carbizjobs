<?php

namespace App\Http\Controllers;

use App\Models\CandidateProfile;
use App\Models\PortfolioProject;
use App\Models\ProfessionalReferenceShare;
use App\Models\SkillEndorsement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CandidatePrivacyController
{
    private function grants(User $user): Builder
    {
        return ProfessionalReferenceShare::where('expires_at', '>', now())
            ->whereHas('reference', fn ($q) => $q->ownedBy($user)->where('status', 'received')->whereNotNull('consented_at'))
            ->whereHas('contact.profile', fn ($q) => $q->where('user_id', $user->id));
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $profile = CandidateProfile::with('moderation')->where('user_id', $user->id)->first();
        $shared = $profile && CandidateProfile::shared()->whereKey($profile->id)->exists();
        $projects = PortfolioProject::where('user_id', $user->id)->where('visibility', '!=', 'private')
            ->withExists(['moderation as held' => fn ($q) => $q->whereNotNull('hidden_at')])
            ->latest('id')->get()->keyBy('id');
        $grants = $this->grants($user)
            ->with(['reference:id,statement', 'contact.company:id,name'])
            ->withExists(['contact as connected' => fn ($q) => $q->professionalConnection()])
            ->orderBy('expires_at')->orderBy('id')->paginate(10, ['*'], 'references')->withQueryString()->fragment('references');

        $applications = $user->can('applications.own.view') ? $user->submissions()
            ->whereNull('withdrawn_at')->whereHas('portfolioProjects', fn ($q) => $q->whereKey($projects->modelKeys()))
            ->with(['portfolioProjects' => fn ($q) => $q->whereKey($projects->modelKeys())->select('portfolio_projects.id')])
            ->latest('id')->paginate(10, ['id', 'job_title', 'company_name', 'created_at'], 'applications')
            ->withQueryString()->fragment('applications') : null;

        $certificates = $user->certifications()->where('visibility', '!=', 'private')
            ->orderBy('shared_label')->get(['id', 'shared_label', 'expires_on', 'visibility', 'revision']);
        $skills = $profile ? SkillEndorsement::skills($profile) : [];
        $endorsements = $profile ? SkillEndorsement::forProfile($profile)->where('status', 'endorsed')
            ->where('visibility', '!=', 'private')->with('contact.company:id,name')
            ->withExists(['contact as connected' => fn ($q) => $q->professionalConnection()])
            ->latest('id')->paginate(10, ['*'], 'endorsements')->withQueryString()->fragment('endorsements') : null;

        return response()->view('candidate.privacy', compact('profile', 'shared', 'projects', 'applications',
            'grants', 'certificates', 'skills', 'endorsements'))->header('Cache-Control', 'private, no-store');
    }

    public function revoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items' => 'required|array|list|min:1|max:200',
            'items.*' => ['required', 'string', 'distinct:strict', 'max:65',
                'regex:/\A(?:(?:application|project|certificate):[1-9]\d*:[1-9]\d*|reference:[1-9]\d*|endorsement:[1-9]\d*:(?:profile|employers))\z/'],
        ]);
        $user = $request->user();
        $items = $data['items'];
        // Unlink individual applications before a project-wide revocation removes all links.
        sort($items, SORT_STRING);
        DB::transaction(function () use ($user, $items) {
            User::lockForUpdate()->findOrFail($user->id);
            $profile = CandidateProfile::where('user_id', $user->id)->lockForUpdate()->first();
            foreach ($items as $key) {
                [$type, $id, $state] = array_pad(explode(':', $key), 3, null);
                if ($type === 'application') {
                    abort_unless($user->can(['applications.own.view', 'applications.own.withdraw']), 403);
                    $entry = $user->submissions()->whereNull('withdrawn_at')->lockForUpdate()->findOrFail($id);
                    $project = $entry->portfolioProjects()->where('portfolio_projects.user_id', $user->id)->lockForUpdate()->find($state);
                    if (! $project || ! $entry->portfolioProjects()->detach($project->id)) {
                        $this->stale();
                    }

                    continue;
                }

                abort_unless($user->can('profile.own.update'), 403);
                if ($type === 'reference') {
                    $grant = $this->grants($user)->lockForUpdate()->findOrFail($id);
                    $grant->delete();
                } elseif ($type === 'endorsement') {
                    abort_unless($profile, 404);
                    $item = SkillEndorsement::forProfile($profile)->lockForUpdate()->findOrFail($id);
                    if ($item->status !== 'endorsed' || $item->visibility !== $state) {
                        $this->stale();
                    }
                    $item->visibility = 'private';
                    $item->saveOrFail();
                } else {
                    $query = $type === 'project' ? PortfolioProject::where('user_id', $user->id) : $user->certifications();
                    $item = $query->lockForUpdate()->findOrFail($id);
                    if ($item->visibility === 'private' || $item->revision !== (int) $state) {
                        $this->stale();
                    }
                    if ($item instanceof PortfolioProject) {
                        $item->updateAudience('private');
                    } else {
                        $item->setAudience('private');
                        $item->revision++;
                        $item->saveOrFail();
                    }
                }
            }
        }, 3);

        return to_route('candidate.privacy.index')->with('notice', 'Selected sharing permissions revoked.');
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['items' => 'Sharing changed. Refresh and review your selections. No changes were made.']);
    }
}
