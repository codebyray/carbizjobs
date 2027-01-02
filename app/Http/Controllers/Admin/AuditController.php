<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\Announcement;
use App\Models\CertificationReview;
use App\Models\ContentDispute;
use App\Models\EarlyAccessInvitation;
use App\Models\Employer;
use App\Models\EmployerFeed;
use App\Models\EmployerProspect;
use App\Models\EmployerVerification;
use App\Models\ExternalJob;
use App\Models\FeatureIdea;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\InterviewQuestion;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Models\JobSource;
use App\Models\MarketingCampaign;
use App\Models\MessageReport;
use App\Models\ProfileReport;
use App\Models\ProviderMonth;
use App\Models\SubscriptionPlan;
use App\Models\SupportReply;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

final class AuditController
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $permitted = AuditLog::permittedActions($request->user());
        $query = AdminAuditEvent::query();
        foreach (['outcome', 'action'] as $key) {
            if (isset($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if (isset($filters['area'])) {
            $query->whereIn('action', array_keys(AuditLog::AREAS[$filters['area']]));
        }
        if ($actor = $filters['actor'] ?? null) {
            $actor === 'system' ? $query->whereIn('action', AuditLog::AUTOMATIC) : $query->where('actor_id', $actor);
        }
        if (isset($filters['from'])) {
            $query->where('created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (isset($filters['to'])) {
            $query->where('created_at', '<', $request->date('to', 'Y-m-d', 'UTC')->startOfDay()->addDay());
        }
        if ($subject = $filters['subject'] ?? null) {
            [$type, $id] = explode(':', $subject);
            $query->where('subject_type', AuditLog::TYPES[$type])->where('subject_id', $id);
        }
        if (filled($filters['q'] ?? null)) {
            $this->search($query, $filters['q'], $permitted, $request->user()->can('users.view'));
        }

        $events = $query->select(['id', 'actor_id', 'subject_id', 'subject_type', 'reference', 'action', 'outcome', 'created_at'])
            ->with('actor:id,name')->latest('created_at')->latest('id')->paginate(20)->appends($filters);
        $events->getCollection()->whereIn('action', $permitted)->load(['subject' => $this->subjectFields(...)]);
        $actors = User::whereIn('id', AdminAuditEvent::select('actor_id'))->orderBy('name')->pluck('name', 'id');

        return view('admin.audit.index', compact('events', 'actors', 'filters', 'permitted'));
    }

    private function subjectFields(MorphTo $subject): void
    {
        $name = fn ($query) => $query->select('id', 'name');
        $title = fn ($query) => $query->select('id', 'title');
        $id = fn ($query) => $query->select('id');
        $subject->constrain([
            Announcement::class => $title, InterviewQuestion::class => $title,
            ContentDispute::class => $id,
            EmployerVerification::class => $id,
            CertificationReview::class => $id,
            FeatureIdea::class => $title,
            SupportReply::class => $title,
            SupportTicket::class => fn ($query) => $query->select('id', 'reference'),
            EmployerProspect::class => $name, MarketingCampaign::class => $name, SubscriptionPlan::class => $name, HelpCategory::class => $name, HelpArticle::class => $title,
            User::class => $name, Employer::class => $name, Role::class => $name,
            JobListing::class => $title, ExternalJob::class => $title,
            EarlyAccessInvitation::class => $id, MessageReport::class => $id, ProfileReport::class => $id, JobReport::class => $id, EmployerFeed::class => $id, JobSource::class => $id, ProviderMonth::class => $id,
        ]);
    }

    private function filters(Request $request): array
    {
        return array_filter($request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'area' => ['nullable', 'string', Rule::in(array_keys(AuditLog::AREAS))],
            'action' => ['nullable', 'string', Rule::in(array_keys(AuditLog::actions()))],
            'outcome' => ['nullable', 'string', Rule::in(array_keys(AuditLog::OUTCOMES))],
            'actor' => ['nullable', 'string', 'regex:/^(system|[1-9][0-9]{0,17})$/D'],
            'subject' => ['nullable', 'string', 'regex:/^('.implode('|', array_keys(AuditLog::TYPES)).'):[1-9][0-9]{0,17}$/D'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]), fn ($value) => $value !== null);
    }

    private function search(Builder $query, string $term, array $permitted, bool $emails): void
    {
        $like = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $person = function ($user) use ($like, $emails) {
            $user->whereRaw("name LIKE ? ESCAPE '!'", [$like]);
            if ($emails) {
                $user->orWhereRaw("email LIKE ? ESCAPE '!'", [$like]);
            }
        };
        $matches = collect(AuditLog::actions())->filter(fn ($label, $key) => str_contains(strtolower($label.' '.$key), strtolower($term)))->keys();

        $query->where(function ($q) use ($matches, $like, $term, $permitted, $person) {
            $q->whereIn('action', $matches)->orWhereHas('actor', $person);
            if (preg_match('/^#?([0-9]{1,18})$/D', $term, $match)) {
                $q->orWhere('id', $match[1])->orWhere('actor_id', $match[1])->orWhere('subject_id', $match[1]);
            }
            // Restrict matches as well as rendering. Never search encrypted notes or change values.
            $q->orWhere(function ($targets) use ($permitted, $person, $like) {
                $targets->whereIn('action', $permitted)->where(function ($visible) use ($person, $like) {
                    $visible->whereRaw("reference LIKE ? ESCAPE '!'", [$like])
                        ->orWhereHasMorph('subject', User::class, $person)
                        ->orWhereHasMorph('subject', [Role::class, Employer::class, EmployerProspect::class, HelpCategory::class, MarketingCampaign::class, SubscriptionPlan::class], fn ($row) => $row->whereRaw("name LIKE ? ESCAPE '!'", [$like]))
                        ->orWhereHasMorph('subject', [JobListing::class, ExternalJob::class, HelpArticle::class, Announcement::class, InterviewQuestion::class], fn ($row) => $row->whereRaw("title LIKE ? ESCAPE '!'", [$like]));
                });
            });
        });
    }

    public function show(Request $request, AdminAuditEvent $event): View|JsonResponse
    {
        $filters = $this->filters($request);
        $permitted = AuditLog::permittedActions($request->user());
        $event->load('actor:id,name');
        if (in_array($event->action, $permitted, true)) {
            $event->load(['subject' => $this->subjectFields(...)]);
        }
        $details = AuditLog::describe($event, $permitted);
        $link = $details['allowed'] ? AuditLog::link($event) : null;
        $changes = [];
        if ($details['allowed']) {
            if ($event->new_status) {
                $changes['Status'] = [str($event->previous_status)->headline(), str($event->new_status)->headline()];
            }
            $changes += $event->change_set ?? [];
        }

        $data = compact('event', 'details', 'filters', 'link', 'changes');
        if ($request->expectsJson()) {
            return response()->json([
                'html' => view('admin.audit.details', $data + ['modal' => true])->render(),
            ])->header('Cache-Control', 'private, no-store');
        }

        return view('admin.audit.show', $data);
    }
}
