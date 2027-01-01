<?php

use App\Actions\ReviewSubmission;
use App\Enums\NoticeTopic;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\GeneralApplication;
use App\Models\TalentPoolEntry;
use App\Models\User;
use App\Services\ApplicationNotices;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Queue::fake();
    Storage::fake('local');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->other = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Summit Motors', 'keep_careers_live' => true, 'accept_general_applications' => true,
    ]);
    $this->form = route('candidate.general.create', $this->company->profile_slug);
    $this->data = [
        'recipient' => GeneralApplication::recipient($this->company, $this->candidate),
        'positions' => 'Diesel technician', 'department' => 'technicians', 'location' => 'Tampa, FL',
        'introduction' => 'I repair fleet trucks.', 'consent' => 1,
    ];
    $this->add = route('employer.pools.add');
    $this->pool = ['source' => 'general', 'destination' => $this->company->id.':new', 'name' => 'Future hires', 'note' => 'Internal comment'];
    $this->actingAs($this->candidate);
});

test('career page intake is opt-in, respects public visibility and rechecks the recipient at submission', function () {
    $this->company->forceFill(['accept_general_applications' => false])->save();
    $this->get($this->company->publicUrl())->assertDontSee($this->form);
    $this->post($this->form, $this->data)->assertNotFound();
    $this->actingAs($this->owner)->put(route('employer.companies.careers.update', $this->company), [
        'version' => ReviewSubmission::version($this->company->fresh()), 'keep_careers_live' => 1, 'accept_general_applications' => 1,
    ])->assertSessionHasNoErrors();
    $this->get($this->form)->assertForbidden();
    $this->actingAs($this->candidate)->get($this->company->publicUrl())->assertOk()->assertSee($this->form);
    $this->get($this->form)->assertOk()->assertSee('Summit Motors')->assertSee('Positions of interest');
    $this->company->forceFill(['user_id' => $this->other->id])->save();
    $this->post($this->form, $this->data)->assertSessionHasErrors('recipient');
    $this->company->forceFill(['keep_careers_live' => false])->save();
    $this->get($this->form)->assertNotFound();
    $this->assertDatabaseCount('general_applications', 0);
});

test('applications require consent and remain separate from job submissions and future outreach', function () {
    $this->post($this->form, ['consent' => 0, 'positions' => '', 'department' => 'fake'] + $this->data)
        ->assertSessionHasErrors(['consent', 'positions']);
    $this->post($this->form, ['department' => 'fake'] + $this->data)->assertSessionHasErrors('department');
    $this->post($this->form, $this->data)->assertSessionHasNoErrors();
    $entry = GeneralApplication::sole();
    $receipt = route('candidate.general.show', $entry);
    $this->get($receipt)->assertOk()->assertSee('Application only')->assertSee('I repair fleet trucks.');
    $this->post($this->form, ['community' => 1] + $this->data)->assertRedirect($receipt);
    $this->get($this->form)->assertRedirect($receipt);
    expect(GeneralApplication::sole()->community_at)->toBeNull()
        ->and(DB::table('general_applications')->value('applicant'))->not->toContain('fleet trucks');
    $this->assertDatabaseCount('application_submissions', 0);
    $this->assertDatabaseCount('candidate_profiles', 0);
    $this->actingAs($this->owner)->get(route('employer.general.show', $entry))->assertSee($this->candidate->email)->assertDontSee('Add to pool');
    $this->post($this->add, ['id' => $entry->id] + $this->pool)->assertNotFound();
    $this->assertDatabaseCount('talent_pools', 0);
    $this->get(route('employer.general.index', ['status' => 'community']))->assertDontSee('Diesel technician');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($receipt)->assertNotFound();
    $this->patch(route('candidate.general.withdraw', $entry), ['action' => 'withdraw'])->assertNotFound();
});

test('only the original company owner can pool a consenting member and leaving deletes linked notes', function () {
    $this->company->hiringMembers()->forceCreate([
        'owner_id' => $this->owner->id, 'user_id' => $this->other->id, 'role' => 'recruiter',
        'accepted_at' => now(), 'expires_at' => now()->addDay(),
    ]);
    $this->post($this->form, ['community' => 1] + $this->data)->assertSessionHasNoErrors();
    $entry = GeneralApplication::sole();
    $show = route('employer.general.show', $entry);
    $pool = route('employer.pools.index', ['company' => $this->company->id, 'source' => 'general', 'q' => 'diesel']);
    $payload = ['id' => $entry->id] + $this->pool;
    $this->actingAs($this->other)->get($show)->assertNotFound();
    $this->post($this->add, $payload)->assertNotFound();
    $this->actingAs($this->owner)->get($show)->assertSee('Add to pool');
    $elsewhere = Employer::factory()->active()->for($this->owner)->create();
    $this->post($this->add, ['destination' => $elsewhere->id.':new'] + $payload)->assertNotFound();
    $this->post($this->add, $payload)->assertSessionHasNoErrors();
    expect(TalentPoolEntry::sole()->general_application_id)->toBe($entry->id);
    $this->get($pool)->assertOk()->assertSee('Internal comment')->assertSee('Diesel technician');
    $this->actingAs($this->other)->get($pool)->assertOk()->assertDontSee('Internal comment')->assertDontSee('Diesel technician');
    $this->actingAs($this->candidate)->get(route('candidate.general.show', $entry))->assertDontSee('Internal comment');
    $this->patch(route('candidate.general.withdraw', $entry), ['action' => 'leave'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('talent_pool_entries', 0);
    $this->actingAs($this->owner)->get($show)->assertSee('Diesel technician')->assertDontSee('Add to pool');
    $this->post($this->add, ['name' => 'Another pool'] + $payload)->assertNotFound();
});

test('review and closure update the receipt, respect owner changes and invalidate stale notices', function () {
    $this->post($this->form, ['community' => 1] + $this->data);
    $entry = GeneralApplication::sole();
    $show = route('employer.general.show', $entry);
    $review = route('employer.general.review', $entry);
    $this->actingAs($this->owner)->get(route('employer.general.index', ['status' => 'new']))->assertSee('Tampa, FL');
    $this->patch($review, ['action' => 'review'])->assertRedirect($show);
    $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->candidate->id, 'topic' => 'application_updates']);
    $this->company->forceFill(['user_id' => $this->other->id])->save();
    $this->get($show)->assertNotFound();
    $this->actingAs($this->other)->get($show)->assertNotFound();
    $this->company->forceFill(['user_id' => $this->owner->id, 'accept_general_applications' => false])->save();
    $this->actingAs($this->owner)->post($this->add, ['id' => $entry->id] + $this->pool)->assertSessionHasNoErrors();
    $this->patch($review, ['action' => 'close'])->assertRedirect(route('employer.general.index'));
    $this->get($show)->assertNotFound();
    $this->assertDatabaseCount('talent_pool_entries', 0);
    $this->actingAs($this->candidate)->get(route('candidate.general.index'))->assertSee('Closed')->assertDontSee('Diesel technician');
    expect(ApplicationNotices::current($this->owner, NoticeTopic::ApplicantActivity, ['general' => $entry->id], true))->toBeFalse()
        ->and($entry->refresh()->applicant)->toBeNull();
});

test('a candidate block hides application data and pooled notes without taking away withdrawal', function () {
    $this->post($this->form, ['community' => 1] + $this->data);
    $entry = GeneralApplication::sole();
    $this->actingAs($this->owner)->post($this->add, ['id' => $entry->id] + $this->pool)->assertSessionHasNoErrors();
    $profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'alex-rivera', 'display_name' => 'Alex Rivera',
        'headline' => 'Service Advisor', 'visibility' => 'private', 'discoverable' => false, 'intro' => 'Advisor',
    ]);
    $profile->contactRequests()->forceCreate([
        'sender_id' => $this->owner->id, 'employer_id' => $this->company->id, 'status' => 'blocked', 'introduction' => 'Introduction',
    ]);
    $this->get(route('employer.general.show', $entry))->assertNotFound();
    $this->get(route('employer.pools.index'))->assertOk()->assertDontSee('Internal comment');
    $this->actingAs($this->candidate)->get($this->form)->assertNotFound();
    $this->patch(route('candidate.general.withdraw', $entry), ['action' => 'withdraw'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('talent_pool_entries', 0);
    expect($entry->fresh()->withdrawn)->toBeTrue();
});

test('resume sharing is private, version bound and revoked on withdrawal', function () {
    $pdf = "%PDF-1.4\nOriginal\n%%EOF";
    $this->post(route('candidate.resumes.store'), ['label' => 'My private label', 'file' => UploadedFile::fake()->createWithContent('Diesel.pdf', $pdf)]);
    $resume = $this->candidate->resumes()->sole();
    $this->post($this->form, ['resume' => str_repeat('a', 64)] + $this->data)->assertSessionHasErrors('resume');
    $this->post($this->form, ['resume' => $resume->selectionKey()] + $this->data)->assertSessionHasNoErrors();
    $entry = GeneralApplication::sole();
    $file = route('employer.general.resume', $entry);
    $this->actingAs($this->other)->get($file)->assertNotFound();
    $this->actingAs($this->owner)->get($file.'?preview=1')->assertOk()->assertContent($pdf);
    $this->get(route('employer.general.show', $entry))->assertSee('Diesel.pdf')->assertDontSee('My private label');
    $this->actingAs($this->candidate)->put(route('candidate.resumes.update', $resume), [
        'label' => 'Updated', 'file' => UploadedFile::fake()->createWithContent('Second.pdf', "%PDF-1.4\nSecond\n%%EOF"),
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get($file)->assertNotFound();
    $this->actingAs($this->candidate)->patch(route('candidate.general.withdraw', $entry), ['action' => 'withdraw'])->assertSessionHasNoErrors();
    $this->get(route('candidate.general.show', $entry))->assertSee('Withdrawn')->assertDontSee('Diesel.pdf');
    $this->get($this->form)->assertOk();
    $this->actingAs($this->owner)->get(route('employer.general.show', $entry))->assertNotFound();
});
