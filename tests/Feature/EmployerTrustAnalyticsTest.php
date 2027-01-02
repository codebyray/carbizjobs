<?php

use App\Models\AdminAuditEvent;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Models\MessageReport;
use App\Models\PrivateMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\ListingEvents;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2027-03-15 12:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Private company name']);
    $this->url = route('admin.analytics.employer-trust', ['days' => 7]);
    $this->verification = fn (array $data = []) => EmployerVerification::forceCreate($data + [
        'employer_id' => $this->company->id, 'owner_id' => $this->owner->id, 'business_name' => $this->company->name,
        'method' => 'manual', 'status' => 'approved', 'submitted_at' => now()->subHours(3),
        'reviewed_at' => now()->subHour(), 'expires_at' => now()->addYear(), 'statement' => 'Sensitive review evidence',
    ]);
    $this->jobReport = fn (array $data = []) => JobReport::forceCreate($data + [
        'report_key' => Str::random(64), 'reason' => 'payment', 'details' => 'Private report details',
    ]);
});

test('only staff with reporting permission see aggregates and queue permissions are independent', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    $this->actingAs($this->owner)->get($this->url)->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.analytics.employer-trust'))->assertOk()->assertViewHas('days', 30)
        ->assertViewHas('current', fn ($data) => $data['completion'] === null && $data['seconds'] === null && $data['engagement']['view']['share'] === null);
    $this->getJson(route('admin.analytics.employer-trust', ['days' => 31]))->assertJsonValidationErrors('days');
    $this->get(route('admin.analytics', ['days' => 7]))->assertSee($this->url);
    ($this->verification)();
    ($this->jobReport)();
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo(['employers.verify', 'jobs.moderate', 'messages.moderate', 'support.manage']);
    $this->actingAs($this->admin->fresh())->get($this->url)->assertOk()
        ->assertDontSee(route('admin.verifications.index'))->assertDontSee(route('admin.reports.index'))
        ->assertDontSee(route('admin.message-reports.index'))->assertDontSee(route('admin.support.index'))
        ->assertDontSee('Private company name')->assertDontSee('Sensitive review evidence')->assertDontSee('Private report details');
    $role->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
});

test('current coverage respects eligibility and renewals while submission and decision dates remain separate', function () {
    ($this->verification)();
    ($this->verification)(['submitted_at' => now()->subDays(8), 'reviewed_at' => now()->subDays(8)->addHours(4),
        'expires_at' => now()->addDays(5), 'status' => 'replaced']);
    ($this->verification)(['submitted_at' => now()->subDays(6)->startOfDay()->subSecond(),
        'reviewed_at' => now()->subDays(6)->startOfDay()->addSeconds(3599), 'status' => 'declined', 'method' => 'domain', 'expires_at' => null]);
    $other = Employer::factory()->active()->for($this->owner)->create();
    ($this->verification)(['employer_id' => $other->id, 'business_name' => $other->name, 'status' => 'pending',
        'submitted_at' => now()->subDays(6)->startOfDay(), 'reviewed_at' => null, 'expires_at' => null, 'renewal' => true]);
    ($this->verification)(['employer_id' => $other->id, 'business_name' => $other->name, 'expires_at' => now(),
        'submitted_at' => now()->subYear(), 'reviewed_at' => now()->subYear()->addHour()]);
    Employer::factory()->active()->create(['user_id' => $this->candidate->id]);
    $page = $this->actingAs($this->admin)->get($this->url)->assertOk();
    expect($page->viewData('coverage'))->toBe(['eligible' => 2, 'verified' => 1, 'pending' => 1, 'adoption' => 50.0])
        ->and($page->viewData('current'))->toMatchArray(['submitted' => 2, 'completed' => 1, 'completion' => 50.0, 'renewals' => 1, 'seconds' => 5400])
        ->and($page->viewData('current')['methods']['domain'])->toMatchArray(['decisions' => 1, 'approved' => 0, 'seconds' => 3600])
        ->and($page->viewData('previous'))->toMatchArray(['submitted' => 2, 'completion' => 100.0, 'seconds' => 14400])
        ->and($page->viewData('previous')['methods']['manual']['approved'])->toBe(1);
});

test('fraud trends count intake by channel, ignore unverified cases and do not blame reported companies', function () {
    ($this->jobReport)();
    ($this->jobReport)(['reason' => 'misleading']);
    ($this->jobReport)(['reason' => 'destination', 'created_at' => now()->subDays(8)]);
    foreach (['scam', 'spam', 'sensitive'] as $reason) {
        MessageReport::forceCreate(['reason' => $reason, 'evidence' => 'Private allegation', 'sent_at' => now()]);
    }
    foreach (['fraud', 'impersonation', 'dispute', 'impersonation'] as $i => $category) {
        SupportTicket::forceCreate(['reference' => Str::uuid(), 'subject' => 'Private complaint', 'category' => $category,
            'related_company_id' => $this->company->id, 'last_activity_at' => now(), 'verified_at' => $i === 3 ? null : now()]);
    }
    $page = $this->actingAs($this->admin)->get($this->url)->assertOk()->assertDontSee('Private allegation')->assertDontSee('Private complaint');
    $series = $page->viewData('series');
    expect(array_column($series, 'total'))->toBe([1, 2, 1, 1])
        ->and($series['jobs']['previous'])->toBe(1)
        ->and($series['jobs']['points'][6])->toBe([1, 0])
        ->and($page->viewData('current')['violations']['total'])->toBe(0);
});

test('confirmed employer findings combine distinct listings and employer messages only', function () {
    $job = JobListing::factory()->published()->remote()->for($this->company)->create();
    $report = ($this->jobReport)(['job_listing_id' => $job->id]);
    $this->actingAs($this->admin)->get(route('admin.reports.index'))->assertSee('Confirm employer violation');
    $this->patch(route('admin.reports.resolve', $report), ['resolution' => 'confirmed'])->assertRedirect(route('admin.reports.index'));
    expect(AdminAuditEvent::where('action', 'report-confirmed')->count())->toBe(1);
    $this->patch(route('admin.reports.resolve', ($this->jobReport)()), ['resolution' => 'confirmed'])->assertForbidden();
    $own = JobListing::factory()->remote()->for(Employer::factory()->active()->for($this->admin))->create();
    $mine = ($this->jobReport)(['job_listing_id' => $own->id]);
    $this->patch(route('admin.reports.resolve', $mine), ['resolution' => 'confirmed'])->assertForbidden();
    expect($mine->refresh()->reviewed_at)->toBeNull();
    ($this->jobReport)(['job_listing_id' => $job->id, 'resolution' => 'confirmed', 'reviewed_at' => now()]);
    ($this->jobReport)(['job_listing_id' => JobListing::factory()->remote()->for($this->company)->create()->id,
        'resolution' => 'resolved', 'reviewed_at' => now()]);
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'sam-hill', 'display_name' => 'Sam Hill', 'headline' => 'Tech']);
    $thread = ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'introduction' => 'Join our shop.']);
    foreach ([[$this->owner, $this->candidate], [$this->candidate, $this->owner]] as [$from, $to]) {
        $message = PrivateMessage::forceCreate(['contact_request_id' => $thread->id, 'sender_id' => $from->id,
            'recipient_id' => $to->id, 'client_id' => Str::uuid(), 'body' => 'Private conversation']);
        MessageReport::forceCreate(['private_message_id' => $message->id, 'sender_id' => $from->id, 'sent_at' => now(),
            'reason' => 'scam', 'evidence' => 'Private conversation', 'resolution' => 'confirmed', 'reviewed_at' => now()]);
    }
    $this->get($this->url)->assertOk()->assertDontSee('Private conversation')
        ->assertViewHas('current', fn ($data) => $data['violations'] === ['total' => 2, 'companies' => 1, 'repeats' => 1]);
});

test('candidate actions retain the original badge status and exclude unknown, confidential and sample activity', function () {
    $job = JobListing::factory()->published()->remote()->for($this->company)->create();
    ListingEvents::record($job, 'save', 'direct');
    $this->actingAs($this->owner);
    ListingEvents::record($job, 'save', 'direct');
    $case = ($this->verification)();
    $this->actingAs($this->candidate)->get($job->publicUrl())->assertOk();
    ListingEvents::record($job, 'save', 'direct');
    $case->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();
    ListingEvents::record($job, 'save', 'direct');
    ListingEvents::record($job, 'apply_submit', 'direct');
    $job->is_confidential = true;
    ListingEvents::record($job, 'save', 'direct');
    $job->is_confidential = false;
    $job->apply_url = 'https://carbizjobs.invalid/sample';
    ListingEvents::record($job, 'save', 'direct');
    $page = $this->actingAs($this->admin)->get($this->url)->assertOk();
    $stats = $page->viewData('current')['engagement'];
    expect($stats['view']['verified'])->toBe(1)
        ->and($stats['save'])->toBe(['verified' => 1, 'other' => 1, 'share' => 50.0])
        ->and($stats['apply_submit']['share'])->toBe(0.0)
        ->and(DB::table('listing_events')->where('event', 'save')->whereNull('candidate_verified_business')->count())->toBe(4);
});
