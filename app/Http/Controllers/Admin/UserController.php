<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ModerateAccount;
use App\Actions\SendAccountLink;
use App\Enums\ListingStatus;
use App\Enums\UserStatus;
use App\Models\AdminAuditEvent;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

final class UserController
{
    private const FILTERS = ['q', 'role', 'status', 'verification', 'sort', 'page'];

    public function index(Request $request): View
    {
        $roles = Role::where('guard_name', 'web')->orderBy('name')->pluck('name');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', 'string', Rule::in($roles)],
            'status' => ['nullable', Rule::enum(UserStatus::class)],
            'verification' => ['nullable', 'in:verified,unverified'],
            'sort' => ['nullable', 'in:newest,name,login'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($filters['q'] ?? '');
        $users = User::select('id', 'name', 'email', 'status', 'email_verified_at', 'created_at', 'last_login_at')
            ->with('roles:id,name');

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $users->where(function ($query) use ($search, $pattern) {
                $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern]);
                if (ctype_digit($search)) {
                    $query->orWhere('id', $search);
                }
            });
        }
        if ($filters['role'] ?? null) {
            $users->role($filters['role']);
        }
        if ($filters['status'] ?? null) {
            $users->where('status', $filters['status']);
        }
        if ($filters['verification'] ?? null) {
            $filters['verification'] === 'verified'
                ? $users->whereNotNull('email_verified_at')
                : $users->whereNull('email_verified_at');
        }
        match ($filters['sort'] ?? 'newest') {
            'name' => $users->orderBy('name'),
            'login' => $users->latest('last_login_at'),
            default => $users->latest('created_at'),
        };

        return view('admin.users.index', [
            'users' => $users->latest('id')->paginate(15)->appends($filters),
            'total' => User::count(), 'unverified' => User::whereNull('email_verified_at')->count(),
            'roleCounts' => Role::where('guard_name', 'web')->whereIn('name', ['employer', 'candidate'])
                ->withCount('users')->pluck('users_count', 'name'),
            'roles' => $roles, 'statuses' => UserStatus::cases(), 'filters' => $filters,
        ]);
    }

    public function show(Request $request, User $user): View
    {
        $admin = $request->user();
        $data = ['account' => $user->load('roles:id,name'), 'filters' => $request->only(self::FILTERS)];

        if ($admin->can('employers.view') && ($user->hasRole('employer') || $user->employers()->exists())) {
            $data['companies'] = $user->employers()->latest('id')->paginate(5, ['*'], 'companies')->withQueryString();
            if ($admin->can(['jobs.view', 'jobs.moderate'])) {
                $data['jobs'] = $user->jobListings()->with('employer')->where('job_listings.status', '!=', ListingStatus::Draft)
                    ->latest('job_listings.updated_at')->latest('job_listings.id')
                    ->paginate(5, ['job_listings.*'], 'jobs')->withQueryString();
            }
        }

        if ($user->hasRole('candidate') && $admin->can('candidates.view')) {
            $data['activity'] = [
                'Saved jobs' => $user->savedJobs()->count(),
                'Employers followed' => $user->employerFollows()->count(),
                'Active job alerts' => $user->jobAlerts()->where('is_enabled', true)->count(),
            ];
            if ($admin->can('applications.view')) {
                $data['activity']['Tracked jobs'] = $user->applications()->count();
            }
        }

        if ($admin->can('users.update')) {
            $data['history'] = AdminAuditEvent::whereMorphedTo('subject', $user)->with('actor:id,name')
                ->whereIn('action', ['verification', 'password-reset'])->latest('id')->limit(5)->get();
        }

        if ($admin->can('users.moderate')) {
            $data['canModerate'] = ModerateAccount::canChangeStatus($admin, $user);
            $data['moderation'] = AdminAuditEvent::whereMorphedTo('subject', $user)->with('actor:id,name')
                ->whereIn('action', ['suspend', 'ban', 'reinstate', 'expired', 'note'])
                ->latest('id')->paginate(5, ['*'], 'history')->withQueryString();
        }

        return view('admin.users.show', $data);
    }

    public function moderate(Request $request, User $user, string $action, ModerateAccount $moderate): RedirectResponse
    {
        $data = $request->validate([
            'comment' => ['required', 'string', 'max:1000'],
            'version' => [Rule::requiredIf($action !== 'note'), 'integer', 'min:0'],
            'days' => [Rule::requiredIf($action === 'suspend'), 'integer', Rule::in(ModerateAccount::DURATIONS)],
        ], [], ['comment' => $action === 'note' ? 'note' : 'reason']);

        $moderate->handle($request->user(), $user, $action, $data);

        return to_route('admin.users.show', ['user' => $user] + $request->only(self::FILTERS))
            ->with('notice', match ($action) {
                'note' => 'Private note saved.',
                'suspend' => 'Account suspended.',
                'ban' => 'Account banned.',
                'reinstate' => 'Account reinstated.',
            });
    }

    public function support(Request $request, User $user, string $action, SendAccountLink $send): RedirectResponse
    {
        $outcome = $send->handle($request->user(), $user, $action);
        $response = to_route('admin.users.show', ['user' => $user] + $request->only(self::FILTERS));

        return match ($outcome) {
            'sent' => $response->with('notice', $action === 'verification'
                ? 'Verification email sent to the account address.' : 'Password reset link sent to the account address.'),
            'throttled' => $response->withErrors(['support' => 'A link was requested recently. Wait a minute before trying again.']),
            'verified' => $response->withErrors(['support' => 'This email address is already verified.']),
            'inactive' => $response->withErrors(['support' => 'Support emails are available only for active accounts.']),
            default => $response->withErrors(['support' => 'The email could not be sent. Check the mail service before trying again.']),
        };
    }
}
