<?php

use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\HiringReviewCase;
use App\Models\JobListing;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->reporter = User::factory()->create()->assignRole('candidate');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    JobListing::factory()->published()->remote()->for($this->company)->create();
    $this->report = route('disputes.ratings.store', $this->company);
    $this->mine = route('disputes.ratings.index');
    $this->queue = route('admin.disputes.ratings.index');
    $this->ratings = route('admin.companies.reputations.index');
    $this->details = 'The manager demanded that we change our ratings.';
    $this->request = ['reason' => 'retaliation', 'details' => $this->details];
    $this->reply = 'We are adding a second interviewer to our hiring process.';
    $this->batch = function (int $score = 4) {
        DB::transaction(function () use ($score) {
            foreach (User::factory()->count(10)->create() as $user) {
                EmployerReputation::contribute($this->company->id, $user, [
                    'overall' => $score, 'communication' => 3, 'professionalism' => 4, 'accuracy' => 4,
                ]);
            }
        });
    };
    $this->moderate = function (string $action, array $extra = []) {
        $profile = EmployerReputation::sole();

        return $this->actingAs($this->admin)->post(route('admin.companies.reputations.decide', $profile->id),
            $extra + ['action' => $action, 'version' => $profile->version]);
    };
    $this->submit = function (string $reply) {
        return $this->actingAs($this->owner)->post(route('employer.companies.ratings.update', $this->company), [
            'action' => 'submit', 'message' => $reply, 'version' => EmployerReputation::sole()->responseToken(), 'acknowledge' => 1,
        ]);
    };
    $this->resolve = function (string $action, array $extra = []) {
        $case = HiringReviewCase::sole();

        return $this->patch(route('admin.disputes.ratings.resolve', $case->id), $extra + [
            'action' => $action, 'version' => $case->version, 'profile_version' => EmployerReputation::first()?->version,
            'decision' => 'We completed our private investigation of your concern.',
        ]);
    };
});

test('extreme groups and score swings require review and never publish internal flags', function () {
    ($this->batch)(5);
    $this->actingAs($this->admin)->get($this->ratings)->assertOk()->assertSee('same extreme rating');
    ($this->moderate)('publish')->assertSessionHasErrors('action');
    expect(EmployerReputation::sole()->published)->toBeNull();
    ($this->moderate)('publish', ['review_note' => 'Reviewed the hiring event and volume.'])->assertSessionHasNoErrors();
    expect(EmployerReputation::sole()->published)->not->toHaveKey('warnings');
    $this->get($this->company->publicUrl())->assertOk()->assertDontSee('extreme rating')->assertDontSee('Reviewed the hiring event');
    ($this->batch)(2);
    $this->get($this->ratings)->assertOk()->assertSee('shifted by at least')->assertDontSee('same extreme rating');
    ($this->moderate)('publish')->assertSessionHasErrors('action');
    ($this->moderate)('hide')->assertSessionHasNoErrors();
});

test('reports are private, encrypted, deduplicated and allow a single independent appeal', function () {
    $this->get($this->mine)->assertRedirect(route('login'));
    $this->actingAs($this->reporter)->get($this->queue)->assertForbidden();
    $this->post($this->report, ['reason' => 'moderation'] + $this->request)->assertSessionHasErrors('reason');
    $this->post($this->report, $this->request)->assertRedirect($this->mine);
    $this->post($this->report, $this->request)->assertSessionHasErrors('reason');
    $this->get($this->mine)->assertOk()->assertSee($this->details);
    $case = HiringReviewCase::sole();
    expect($case->getRawOriginal('history'))->not->toContain($this->details);
    $this->assertDatabaseCount('hiring_feedback_receipts', 0);
    $this->actingAs($this->owner)->get($this->mine)->assertDontSee($this->details);
    $this->owner->assignRole('admin');
    $this->get($this->queue)->assertOk()->assertDontSee($this->details);
    ($this->resolve)('dismiss')->assertNotFound();
    $this->actingAs($this->admin)->get($this->queue)->assertOk()->assertSee($this->details)->assertDontSee($this->reporter->email);
    ($this->resolve)('dismiss')->assertSessionHasNoErrors();
    $this->assertDatabaseHas('admin_audit_events', ['action' => 'rating-case-dismiss', 'subject_id' => $case->id]);
    $appeal = route('disputes.ratings.appeal', $case->id);
    $body = ['version' => $case->refresh()->version, 'details' => 'The demand was also made in writing.'];
    $this->actingAs($this->owner)->post($appeal, $body)->assertNotFound();
    $this->actingAs($this->reporter)->post($appeal, $body)->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get($this->queue)->assertDontSee($this->details);
    ($this->resolve)('dismiss')->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    ($this->resolve)('uphold')->assertSessionHasNoErrors();
    $this->actingAs($this->reporter)->post($appeal, ['version' => $case->refresh()->version] + $body)->assertSessionHasErrors('details');
    $this->get($this->mine)->assertSee('Concern confirmed')->assertDontSee('Appeal decision');
});

test('staff can remove a reported response without exposing the reporter or losing ratings', function () {
    ($this->batch)();
    ($this->moderate)('publish');
    ($this->submit)($this->reply)->assertSessionHasNoErrors();
    ($this->moderate)('approve-response')->assertSessionHasNoErrors();
    $this->actingAs($this->reporter)->post($this->report, $this->request)->assertSessionHasNoErrors();
    $this->get($this->company->publicUrl())->assertSee($this->reply)->assertDontSee($this->details);
    $this->actingAs($this->admin)->get($this->queue)->assertOk()->assertSee($this->reply);
    $this->get($this->ratings.'?status=public')->assertOk()->assertSee('open hiring ratings case')->assertDontSee($this->details);
    ($this->resolve)('remove', ['version' => 0])->assertSessionHasErrors('action');
    ($this->resolve)('remove')->assertSessionHasNoErrors();
    $this->get($this->company->publicUrl())->assertOk()->assertDontSee($this->reply)->assertSee('Candidate hiring ratings');
    ($this->resolve)('dismiss')->assertSessionHasErrors('action');
});

test('a replacement response cannot be removed by an earlier report and publication checks open cases', function () {
    ($this->batch)();
    ($this->moderate)('publish');
    ($this->submit)($this->reply);
    ($this->moderate)('approve-response');
    $this->actingAs($this->reporter)->post($this->report, $this->request);
    $new = 'We now schedule an extra follow-up after every interview.';
    ($this->submit)($new);
    ($this->moderate)('approve-response')->assertSessionHasErrors('action');
    ($this->moderate)('approve-response', ['review_note' => 'New response reviewed for all safety concerns.'])->assertSessionHasNoErrors();
    ($this->resolve)('remove')->assertSessionHasErrors('action');
    $this->get($this->company->publicUrl())->assertSee($new);
});

test('owners can dispute a hold without seeing the underlying report', function () {
    ($this->batch)();
    ($this->moderate)('publish');
    ($this->moderate)('hide');
    $this->actingAs($this->owner)->post($this->report, $this->request)->assertSessionHasErrors('reason');
    $this->post($this->report, ['reason' => 'moderation', 'details' => 'Please review the hold on our hiring summary.'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get($this->queue)->assertOk()->assertSee('Lift ratings hold');
    ($this->resolve)('restore')->assertSessionHasNoErrors();
    $this->get($this->company->publicUrl())->assertSee('Candidate hiring ratings');
});

test('reviewers on the hiring team or in the rating group cannot access the case', function () {
    $this->actingAs($this->reporter)->post($this->report, $this->request)->assertSessionHasNoErrors();
    $seat = $this->company->hiringMembers()->forceCreate([
        'owner_id' => $this->owner->id, 'user_id' => $this->admin->id, 'role' => 'recruiter',
        'accepted_at' => now(), 'expires_at' => now()->addDay(),
    ]);
    $this->actingAs($this->admin)->get($this->queue)->assertOk()->assertDontSee($this->details);
    ($this->resolve)('uphold')->assertNotFound();
    $seat->delete();
    DB::transaction(fn () => EmployerReputation::contribute($this->company->id, $this->admin, ['overall' => 3]));
    $this->get($this->queue)->assertOk()->assertDontSee($this->details);
    ($this->resolve)('uphold')->assertForbidden();
});

test('a dispute cannot lift a subsequent hold on the same summary', function () {
    ($this->batch)();
    ($this->moderate)('publish');
    ($this->moderate)('hide');
    $this->actingAs($this->owner)->post($this->report, ['reason' => 'moderation'] + $this->request)->assertSessionHasNoErrors();
    ($this->moderate)('restore', ['review_note' => 'The original concern was addressed.'])->assertSessionHasNoErrors();
    ($this->moderate)('hide')->assertSessionHasNoErrors();
    ($this->resolve)('restore')->assertSessionHasErrors('action');
    expect(EmployerReputation::sole()->on_hold)->toBeTrue();
});

test('retaliatory replies and unsafe legacy drafts cannot be published', function () {
    ($this->batch)();
    ($this->moderate)('publish');
    foreach (['We know who wrote the review and will blacklist you.', 'Please remove your rating to continue with this application.', 'Applicants must send us your passport before the interview.'] as $text) {
        ($this->submit)($text)->assertSessionHasErrors('message');
    }
    $profile = EmployerReputation::sole();
    $profile->forceFill(['response_draft' => ['body' => 'We know who you are and will never hire you.', 'count' => 10], 'response_pending' => true])->save();
    ($this->moderate)('approve-response')->assertSessionHasErrors('action');
    expect($profile->refresh()->published_response)->toBeNull();
});
