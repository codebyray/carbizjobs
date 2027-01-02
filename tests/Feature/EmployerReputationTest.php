<?php

use App\Enums\EmployerStatus;
use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\JobListing;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->listing = fn () => JobListing::factory()->published()->remote()->for($this->company)->create([
        'link_type' => LinkType::OnSite, 'apply_url' => null,
    ]);
    $this->job = ($this->listing)();
    $this->queue = route('admin.companies.reputations.index');
    $this->ratings = route('employer.companies.ratings', $this->company);
    $this->message = 'We now send applicants a progress update every Friday.';
    $this->respond = fn (array $fields = []) => $this->post(route('employer.companies.ratings.update', $this->company), $fields + [
        'action' => 'submit', 'version' => EmployerReputation::sole()->responseToken(),
        'message' => $this->message, 'acknowledge' => 1,
    ]);
    $this->data = ['overall' => 4, 'communication' => 3, 'professionalism' => 5, 'accuracy' => 'unknown', 'consent' => 1];
    $this->rate = function (int $n, array $changes = []) {
        DB::transaction(function () use ($n, $changes) {
            foreach (User::factory()->count($n)->create() as $candidate) {
                EmployerReputation::contribute($this->company->id, $candidate, $changes + $this->data);
            }
        });
    };
    $this->decide = function (string $action, ?EmployerReputation $profile = null) {
        $profile ??= EmployerReputation::sole();

        return $this->post(route('admin.companies.reputations.decide', $profile->id),
            ['action' => $action, 'version' => $profile->version]);
    };
});

test('verified candidates must opt in separately and can influence a company once across jobs', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate);
    $prepare = function (JobListing $job) use ($candidate) {
        ApplicationSubmission::forceCreate([
            'job_listing_id' => $job->id, 'user_id' => $candidate->id, 'owner_id' => $this->owner->id,
            'company_name' => $this->company->name, 'job_title' => $job->title, 'rejected_at' => now(),
            'applicant' => ['name' => $candidate->name, 'email' => $candidate->email],
        ]);

        return route('candidate.hiring-feedback.store', $job);
    };
    $url = $prepare($this->job);
    $this->post($url, ['share_ratings' => 1, 'consent' => 0] + $this->data)->assertSessionHasErrors('consent');
    $this->post($url, $this->data)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('employer_reputations', 0);
    $this->assertDatabaseCount('reputation_participants', 0);
    $job = ($this->listing)();
    $second = $prepare($job);
    $this->get(route('candidate.hiring-feedback.show', $job))->assertSee('share_ratings');
    $this->post($second, ['share_themes' => 1, 'improvements' => ['pay']] + $this->data)->assertSessionHasErrors('share_themes');
    $this->post($second, ['share_ratings' => 1, 'share_themes' => 1] + $this->data)->assertSessionHasErrors('improvements');
    $this->post($second, ['share_ratings' => 1, 'share_themes' => 1, 'improvements' => ['pay']] + $this->data)->assertSessionHasNoErrors();
    expect(EmployerReputation::sole()->totals['themes'])->toBe(['pay' => 1]);
    $other = ($this->listing)();
    $third = $prepare($other);
    $this->get(route('candidate.hiring-feedback.show', $other))->assertDontSee('share_ratings');
    $this->post($third, ['share_ratings' => 1, 'overall' => 1] + $this->data)->assertSessionHasNoErrors();
    config(['app.previous_keys' => [config('app.key')], 'app.key' => 'rotated-test-key']);
    expect(EmployerReputation::participated($this->company->id, $candidate))->toBeTrue();
    $this->assertDatabaseCount('hiring_feedback', 3);
    $this->assertDatabaseCount('reputation_participants', 1);
    expect(EmployerReputation::sole()->totals['scores']['overall'])->toMatchArray(['count' => 1, 'sum' => 4]);
});

test('only approved batches show publicly and each optional score needs enough numeric answers', function () {
    ($this->rate)(9, ['accuracy' => 3, 'interview' => 4]);
    $url = $this->company->publicUrl();
    $this->get($url)->assertOk()->assertDontSee('Candidate hiring ratings');
    $this->actingAs($this->admin)->get($this->queue)->assertOk()->assertDontSee('Summit Motors');
    ($this->rate)(1, ['overall' => 1]);
    $this->get($this->queue)->assertOk()->assertSee('Summit Motors')->assertSee('Not enough ratings')->assertSee('Publish ratings');
    $this->get($url)->assertOk()->assertDontSee('Candidate hiring ratings');
    ($this->decide)('publish')->assertSessionHasNoErrors()->assertRedirect($this->queue);
    $this->get($this->queue.'?status=public')->assertOk()->assertSee('Summit Motors')->assertDontSee('Publish ratings');
    auth()->logout();
    $this->get(route('companies.index'))->assertOk()->assertSee('10 hiring ratings')->assertSee('3.7/5');
    $this->get($url)->assertOk()->assertSee('Candidate hiring ratings')->assertSee('10 candidates')
        ->assertSee('5.0/5')->assertDontSee('Overall rating history')->assertDontSee('More frequent updates');
    $first = EmployerReputation::sole()->published;
    expect($first['distribution'][4])->toBe(9)
        ->and($first['distribution'][1])->toBe(1)
        ->and($first['categories'])->not->toHaveKeys(['interview', 'accuracy']);
    ($this->rate)(1, ['accuracy' => 3, 'overall' => 2]);
    expect(EmployerReputation::sole()->pending)->toBeNull();
    ($this->rate)(9, ['overall' => 2]);
    expect(EmployerReputation::sole()->published)->toBe($first);
    $this->get($url)->assertDontSee('Overall rating history');
    $this->actingAs($this->admin);
    ($this->decide)('publish')->assertSessionHasNoErrors();
    $this->get($url)->assertOk()->assertSee('Overall rating history')->assertSee('20 candidates')->assertSee('2.0/5');
    $second = EmployerReputation::sole()->published;
    expect($second['categories']['accuracy']['count'])->toBe(10)
        ->and($second['categories'])->not->toHaveKey('interview')
        ->and($second['history'])->toHaveCount(2);
});

test('review is permissioned, audited, and rejects conflicting owners and stale decisions', function () {
    ($this->rate)(10);
    $old = EmployerReputation::sole();
    $this->actingAs($this->owner)->get($this->queue)->assertForbidden();
    ($this->decide)('publish')->assertForbidden();
    $this->owner->assignRole('admin');
    $this->actingAs($this->owner);
    ($this->decide)('publish')->assertNotFound();
    $participant = User::factory()->create()->assignRole('admin');
    DB::transaction(fn () => EmployerReputation::contribute($this->company->id, $participant, $this->data));
    $this->actingAs($participant);
    ($this->decide)('publish')->assertForbidden();
    $this->actingAs($this->admin);
    ($this->rate)(9);
    ($this->decide)('publish', $old)->assertSessionHasErrors('action');
    expect(EmployerReputation::sole()->published)->toBeNull();
    ($this->decide)('publish')->assertSessionHasNoErrors();
    $this->assertDatabaseHas('admin_audit_events', ['action' => 'reputation-publish', 'subject_id' => $this->company->id]);
    ($this->decide)('hide')->assertSessionHasNoErrors();
    $this->get($this->queue.'?status=hidden')->assertOk()->assertSee('Lift hold');
    $this->get($this->company->publicUrl())->assertOk()->assertDontSee('Candidate hiring ratings');
    $this->get(route('companies.index'))->assertOk()->assertDontSee('20 hiring ratings');
    ($this->rate)(10);
    ($this->decide)('publish')->assertSessionHasErrors('action');
    ($this->decide)('restore')->assertSessionHasNoErrors();
    $this->get($this->company->publicUrl())->assertOk()->assertSee('20 candidates')->assertDontSee('30 candidates');
});

test('ratings cannot be transferred to a different company identity or shown while suspended', function () {
    ($this->rate)(10);
    $this->actingAs($this->admin);
    ($this->decide)('publish')->assertSessionHasNoErrors();
    $visible = fn () => EmployerReputation::publishedFor([$this->company->id]);
    expect($visible())->toHaveCount(1);
    $this->company->forceFill(['status' => EmployerStatus::Suspended])->save();
    expect($visible())->toBeEmpty();
    $this->company->forceFill(['status' => EmployerStatus::Active, 'name' => 'Different company'])->save();
    expect($visible())->toBeEmpty();
    $this->company->forceFill(['name' => 'Summit Motors', 'user_id' => User::factory()->create()->id])->save();
    expect($visible())->toBeEmpty();
});

test('only separately consented recurring topics reach owners after publication', function () {
    ($this->rate)(9, ['improvements' => ['pay', 'updates'], 'share_themes' => true]);
    ($this->rate)(1, ['improvements' => ['pay', 'updates']]);
    $this->actingAs($this->owner)->get($this->ratings)->assertOk()->assertSee('No published hiring ratings')
        ->assertDontSee('Improvement recommendations')->assertDontSee('Send for review');
    $this->actingAs($this->admin);
    ($this->decide)('publish')->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get($this->ratings)->assertOk()->assertSee('Communication · 3.0/5')
        ->assertSee('View public ratings')->assertDontSee('Recurring theme')->assertDontSee('Clearer pay and benefits');
    ($this->rate)(1, ['improvements' => ['pay', 'updates'], 'share_themes' => true]);
    ($this->rate)(9);
    $this->get($this->ratings)->assertDontSee('Recurring theme');
    $this->actingAs($this->admin);
    ($this->decide)('publish')->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get($this->ratings)->assertOk()->assertSee('Recurring theme')
        ->assertSee('Clearer pay and benefits')->assertSee('More frequent updates')
        ->assertDontSee('Communication · 3.0/5')->assertDontSee('Faster decisions');
    $this->get($this->company->publicUrl())->assertOk()->assertDontSee('Recurring theme')->assertDontSee('Clearer pay and benefits');
    expect(EmployerReputation::publishedFor([$this->company->id])[$this->company->id])->not->toHaveKey('themes');
});

test('owners can revise a returned response while drafts and staff notes remain private', function () {
    ($this->rate)(10);
    $this->actingAs($this->admin);
    ($this->decide)('publish')->assertSessionHasNoErrors();
    $this->actingAs($this->owner);
    ($this->respond)()->assertSessionHasNoErrors()->assertRedirect($this->ratings);
    $this->get(route('employer.companies.index'))->assertOk()->assertSee('Response in review')->assertDontSee($this->message);
    $this->get($this->ratings)->assertSee('Awaiting review')->assertSee($this->message);
    $this->get($this->company->publicUrl())->assertDontSee($this->message);
    $profile = EmployerReputation::sole();
    expect($profile->getRawOriginal('response_draft'))->not->toContain($this->message);
    $this->actingAs($this->admin)->get($this->queue.'?status=responses')->assertOk()->assertSee($this->message);
    ($this->decide)('return-response')->assertSessionHasErrors('reason');
    $reason = 'Please describe the new process more clearly.';
    $this->post(route('admin.companies.reputations.decide', $profile->id), [
        'action' => 'return-response', 'version' => $profile->version, 'reason' => $reason,
    ])->assertSessionHasNoErrors();
    $this->get($this->queue.'?status=responses')->assertDontSee($this->message);
    $this->actingAs($this->owner)->get($this->ratings)->assertSee('Changes requested')->assertSee($reason);
    $this->get(route('employer.companies.index'))->assertOk()->assertSee('Response needs changes')->assertDontSee($reason);
    $new = 'We now schedule a weekly meeting to follow up with all applicants.';
    ($this->respond)(['message' => $new])->assertSessionHasNoErrors();
    $this->actingAs($this->admin);
    ($this->decide)('approve-response')->assertSessionHasNoErrors();
    $this->assertDatabaseHas('admin_audit_events', ['action' => 'reputation-approve-response']);
    $this->get($this->queue.'?status=public')->assertOk()->assertSee($new)->assertDontSee($reason);
    auth()->logout();
    $this->get($this->company->publicUrl())->assertOk()->assertSee($new)->assertSee('Responding to 10 ratings')
        ->assertDontSee($this->message)->assertDontSee($reason);
});

test('editing, withdrawing and removing a reply respect approval and stale form boundaries', function () {
    ($this->rate)(10);
    $this->actingAs($this->admin);
    ($this->decide)('publish');
    $this->actingAs($this->owner);
    ($this->respond)()->assertSessionHasNoErrors();
    $previous = EmployerReputation::sole();
    $this->actingAs($this->admin);
    ($this->decide)('approve-response')->assertSessionHasNoErrors();
    $this->actingAs($this->owner);
    ($this->respond)(['action' => 'remove', 'version' => $previous->responseToken()])->assertSessionHasErrors('action');
    ($this->respond)(['message' => 'Our new interview guide will be available to everyone next month.'])->assertSessionHasNoErrors();
    $draft = EmployerReputation::sole();
    ($this->respond)(['message' => 'We are providing interview guides to every applicant.'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin);
    ($this->decide)('approve-response', $draft)->assertSessionHasErrors('action');
    $this->get($this->company->publicUrl())->assertSee($this->message)->assertDontSee('providing interview guides');
    $this->actingAs($this->owner);
    ($this->respond)(['action' => 'withdraw'])->assertSessionHasNoErrors();
    $this->get($this->company->publicUrl())->assertSee($this->message);
    $this->actingAs($this->admin);
    ($this->decide)('approve-response')->assertSessionHasErrors('action');
    ($this->decide)('hide')->assertSessionHasNoErrors();
    $this->get($this->company->publicUrl())->assertDontSee($this->message);
    $this->actingAs($this->owner);
    ($this->respond)()->assertNotFound();
    $this->actingAs($this->admin);
    ($this->decide)('restore');
    $this->actingAs($this->owner);
    ($this->respond)(['action' => 'remove'])->assertSessionHasNoErrors();
    $this->get($this->company->publicUrl())->assertDontSee($this->message)->assertSee('Candidate hiring ratings');
});

test('only the current owner may respond to published ratings and contacts and markup are rejected', function () {
    ($this->rate)(10);
    $this->actingAs($this->owner);
    ($this->respond)()->assertNotFound();
    $this->actingAs($this->admin);
    ($this->decide)('publish');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->ratings)->assertNotFound();
    ($this->respond)()->assertNotFound();
    $this->actingAs($this->owner);
    foreach (['https://example.org', 'name@example.com', '(303) 555-0100', '<b>Hello</b>'] as $contact) {
        ($this->respond)(['message' => $this->message.' '.$contact])->assertSessionHasErrors('message');
    }
    ($this->respond)(['acknowledge' => 0])->assertSessionHasErrors('acknowledge');
    expect(EmployerReputation::sole()->response_draft)->toBeNull();
    ($this->respond)()->assertSessionHasNoErrors();
    $this->actingAs($this->admin);
    ($this->decide)('approve-response')->assertSessionHasNoErrors();
    ($this->decide)('remove-response')->assertSessionHasNoErrors();
    $this->get($this->company->publicUrl())->assertDontSee($this->message)->assertSee('Candidate hiring ratings');
});
