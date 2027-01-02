<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Models\JobSource;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\RecruitmentSafety;
use App\Services\TicketDesk;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Ridge Motors', 'website' => 'https://www.ridgemotors.example']);
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create(['apply_url' => 'https://bit.ly/private-query?ref=secret']);
    $this->out = route('jobs.out', ['direct', $this->job, 'via' => 'search']);
    $this->ticket = ['category' => 'impersonation', 'reported_company' => $this->company->profile_slug,
        'subject' => 'Please check this business', 'priority' => 'normal', 'body' => 'Someone is using their name.'];
});

test('only suspicious destinations and recruiting requests raise contextual prompts', function () {
    foreach (['http://example.org', 'https://BIT.LY/job', 'https://wa.me/hiring', 'https://paypal.me/job',
        'https://ridgemotors.example.other.org', 'https://www.ridgemotorss.example', 'https://docs.google.com/forms/d/form', 'https://xn--exmple-cua.org'] as $link) {
        expect(RecruitmentSafety::destination($link, 'ridgemotors.example'))->not->toBeEmpty();
    }
    foreach (['https://careers.ridgemotors.example', 'https://jobs.example.org/bit.ly', 'https://notbit.ly/apply'] as $link) {
        expect(RecruitmentSafety::destination($link, 'ridgemotors.example'))->toBeEmpty();
    }
    expect(RecruitmentSafety::prompts('Please leave us a five-star review before the interview.'))->toHaveCount(1)
        ->and(RecruitmentSafety::prompts('Show me a screenshot of your rating.'))->toHaveCount(1)
        ->and(RecruitmentSafety::prompts('We welcome honest feedback about the interview.'))->toBeEmpty();
    expect(RecruitmentSafety::prompts('Pay a fee and send your SSN via WhatsApp.'))->toHaveCount(3)
        ->and(RecruitmentSafety::prompts('Send $250 for supplies'))->toHaveCount(1)
        ->and(RecruitmentSafety::prompts('We pay $25 per hour plus benefits.'))->toBeEmpty()
        ->and(RecruitmentSafety::prompts('Our pay is $25 per hour. Can we meet Tuesday?'))->toBeEmpty();
});

test('Quick Apply questions and employer follow-ups warn before a candidate responds', function () {
    $job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'link_type' => LinkType::OnSite, 'application_questions' => ['What is your bank account number?'],
    ]);
    $this->actingAs($this->candidate)->get(route('candidate.submissions.create', $job))->assertOk()
        ->assertSee('Do not share identity documents');
    $application = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => $job->title, 'company_name' => $this->company->name,
        'applicant' => ['name' => 'Alex Rivera', 'email' => $this->candidate->email],
    ]);
    $application->communications()->forceCreate(['kind' => 'question', 'body' => 'Can you pay the processing fee?']);
    $this->get(route('candidate.submissions.show', $application))->assertOk()->assertSee('Do not pay to apply');
});

test('flagged applications require explicit signed confirmation before attribution and never expose the full URL', function () {
    $this->get($this->job->publicUrl())->assertOk()->assertSee('shortened link')->assertDontSee('private-query');
    $response = $this->get($this->out)->assertOk()->assertSee('bit.ly')->assertDontSee('private-query')->assertSee('Report a concern');
    $continue = $response->viewData('continue');
    $this->post($this->out)->assertForbidden();
    $this->post($continue.'&extra=1')->assertForbidden();
    expect($this->job->clicks()->count())->toBe(0);
    $this->post($continue)->assertStatus(303)->assertRedirect($this->job->apply_url)->assertHeader('Referrer-Policy', 'no-referrer');
    expect($this->job->clicks()->count())->toBe(1);
    $this->assertDatabaseHas('listing_events', ['job_listing_id' => $this->job->id, 'source' => 'search', 'event' => 'click']);
    $this->travel(11)->minutes();
    $this->post($continue)->assertForbidden();
    $next = $this->get($this->out)->viewData('continue');
    JobListing::whereKey($this->job)->update(['apply_url' => 'https://t.me/new']);
    $this->post($next)->assertStatus(409);
    $this->job->delete();
    $this->post($next)->assertNotFound();
});

test('partner links and impersonation reports use existing moderation without automatic takedowns', function () {
    $provider = JobSource::factory()->create(['is_enabled' => true]);
    $partner = ExternalJob::factory()->for($provider, 'source')->create(['workplace' => 'remote', 'zip_code' => null,
        'city' => null, 'state_code' => null, 'apply_url' => 'https://wa.me/123']);
    $out = route('jobs.out', ['partner', $partner]);
    $continue = $this->get($out)->assertOk()->assertSee('messaging service')->viewData('continue');
    expect($partner->clicks()->count())->toBe(0);
    $this->post($continue)->assertRedirect($partner->apply_url);
    $this->postJson(route('jobs.report.store', ['direct', $this->job]), ['reason' => 'impersonation'])->assertOk();
    expect(JobReport::sole()->reason)->toBe('impersonation');
    $this->actingAs($this->admin)->get(route('admin.reports.index'))->assertOk()->assertSee('Company impersonation')->assertSee('shortened link');
    $this->get($this->job->publicUrl())->assertOk();
});

test('an impersonation report can only link a publicly visible business and requires a responsible reviewer', function () {
    $hidden = Employer::factory()->active()->for($this->owner)->create();
    $this->get(route('guest.support.create', ['reported_company' => $hidden->profile_slug]))->assertNotFound();
    $this->actingAs($this->candidate)->post(route('support.store'), ['reported_company' => $hidden->profile_slug] + $this->ticket)->assertNotFound();
    $this->post(route('support.store'), ['company_id' => $hidden->id] + $this->ticket)->assertSessionHas('notice');
    $ticket = SupportTicket::sole();
    expect($ticket->related_company_id)->toBe($this->company->id)->and($ticket->priority)->toBe('high');
    $this->actingAs($this->admin)->get(route('admin.support.show', $ticket))->assertOk()->assertSee(route('admin.companies.show', $this->company));
    $this->patch(route('admin.support.link', [$ticket, 'company']), ['revision' => 1, 'record' => $hidden->id])->assertForbidden();
    $decision = ['mode' => 'reply', 'decision' => 'confirmed', 'body' => 'We reviewed the documents.', 'revision' => 1];
    $agent = User::factory()->create()->givePermissionTo(['admin.access', 'support.manage']);
    $this->actingAs($agent)->post(route('admin.support.reply', $ticket), $decision)->assertSessionHasErrors('decision');
    $this->actingAs($this->admin)->post(route('admin.support.reply', $ticket), $decision)->assertSessionHas('notice');
    $this->actingAs($this->candidate)->get(route('support.show', $ticket))->assertSee('Report confirmed')->assertDontSee('Related records');
    expect($this->company->refresh()->status->value)->toBe('active');
});

test('guest reports are private until confirmed and hidden companies cannot be reported using stale links', function () {
    $request = ['email' => 'guest@example.org', 'name' => 'Chris'] + $this->ticket;
    $this->post(route('guest.support.store'), $request)->assertSessionHas('notice');
    $ticket = SupportTicket::sole();
    expect($ticket->verified_at)->toBeNull();
    $this->job->delete();
    $this->post(route('guest.support.store'), $request)->assertNotFound();
    app(TicketDesk::class)->confirmGuest($ticket, 1);
    $this->actingAs($this->admin)->get(route('admin.support.index', ['queue' => 'safety']))->assertSee($ticket->number());
});

test('an active company owner can appeal revoked business verification without restoring the badge', function () {
    $case = EmployerVerification::forceCreate(['owner_id' => $this->owner->id, 'employer_id' => $this->company->id,
        'business_name' => $this->company->name, 'method' => 'manual', 'status' => 'revoked', 'reviewed_at' => now(), 'submitted_at' => now()]);
    $this->actingAs($this->owner)->get(route('employer.companies.verification', $this->company))->assertSee('Dispute verification decision');
    $this->post(route('support.store'), ['category' => 'dispute', 'company_id' => $this->company->id] + $this->ticket)->assertSessionHas('notice');
    expect(SupportTicket::sole()->related_company_id)->toBe($this->company->id)->and($case->refresh()->status)->toBe('revoked');
});
