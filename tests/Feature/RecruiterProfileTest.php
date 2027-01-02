<?php

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Enums\UserStatus;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Models\JobInvitation;
use App\Models\JobListing;
use App\Models\RecruiterProfile;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create(['name' => 'Sam Owner'])->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->person = User::factory()->create(['name' => 'Taylor Recruiter'])->assignRole('employer');
    $this->seat = $this->company->hiringMembers()->forceCreate(['user_id' => $this->person->id, 'owner_id' => $this->owner->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addWeek()]);
    $this->teams = route('employer.teams.index');
    $this->store = route('employer.teams.profiles.store', $this->company);
    $this->data = ['title' => 'Service manager', 'intro' => 'I recruit technicians for our service team.', 'consent' => '1'];
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'display_name' => 'Alex Rivera', 'handle' => 'alex-rivera', 'headline' => 'Service advisor',
        'visibility' => 'employers', 'accepts_contact' => true, 'discoverable' => true,
    ]);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create();
    $this->contact = route('employer.contacts.store', $this->profile->handle);
    $this->intro = ['employer_id' => $this->company->id, 'introduction' => 'We are looking for an experienced service advisor.'];
    $this->authorize = function () {
        $this->actingAs($this->person)->post($this->store, $this->data)->assertSessionHasNoErrors();
        $identity = $this->seat->recruiterProfile()->sole();
        $this->actingAs($this->owner)->patch(route('employer.teams.profiles.approve', $identity))->assertSessionHasNoErrors()->assertRedirect();

        return $identity->refresh();
    };
});

test('only an accepted recruiter can consent and only their company owner can authorize the exact submission', function () {
    $this->seat->forceFill(['accepted_at' => null])->save();
    $this->actingAs($this->person)->post($this->store, $this->data)->assertNotFound();
    $this->seat->forceFill(['accepted_at' => now(), 'role' => 'viewer'])->save();
    $this->post($this->store, $this->data)->assertNotFound();
    $this->seat->forceFill(['role' => 'recruiter'])->save();
    $this->post($this->store, ['title' => 'Manager', 'intro' => 'Contact me at name@example.org'])->assertSessionHasErrors(['consent', 'intro']);
    $this->get($this->teams)->assertOk()->assertSee('Create recruiter profile');
    $this->post($this->store, ['name' => 'Someone else', 'approved_at' => now()] + $this->data)->assertSessionHasNoErrors();
    $identity = RecruiterProfile::sole();
    expect($identity->name)->toBe($this->person->name)->and($identity->approved_at)->toBeNull()
        ->and($this->company->authorizedRecruiters()->count())->toBe(0);
    $approve = route('employer.teams.profiles.approve', $identity);
    $this->patch($approve)->assertNotFound();
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->patch($approve)->assertNotFound();
    $this->delete(route('employer.teams.profiles.remove', $identity))->assertNotFound();
    $this->actingAs($this->owner)->get($this->teams)->assertOk()->assertSee('Approve profile')->assertSee($identity->intro);
    $notice = new PortalNotice(NoticeTopic::HiringTeam, $this->owner->notifications()->sole()->data);
    expect($notice->isActionable($this->owner))->toBeTrue();
    $this->postJson($this->contact, $this->intro + ['recruiter_profile_id' => $identity->id])->assertJsonValidationErrors('recruiter_profile_id');
    $this->patch($approve)->assertSessionHasNoErrors();
    expect($notice->isActionable($this->owner))->toBeFalse();
    $this->patch($approve)->assertNotFound();
    $this->actingAs($this->person)->delete(route('employer.teams.profiles.remove', $identity))->assertSessionHasNoErrors();
    $this->post($this->store, $this->data)->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->patch($approve)->assertNotFound();
    expect(RecruiterProfile::authorized()->exists())->toBeFalse();
});

test('the sender and recruiting contact are distinct, verification expires and removing authorization updates a live private thread', function () {
    $identity = ($this->authorize)();
    $this->post($this->store, ['title' => 'Principal', 'consent' => 1])->assertSessionHasNoErrors();
    $this->get($this->profile->url())->assertOk()->assertSee('Recruiting contact (optional)');
    $this->postJson($this->contact, $this->intro + ['recruiter_profile_id' => $identity->id])->assertCreated();
    $contact = ContactRequest::sole();
    $url = route('messages.show', $contact);
    $this->actingAs($this->candidate)->get(route('candidate.contacts.index'))->assertOk()->assertSee('Company authorized')
        ->assertSee($this->owner->name)->assertSee($this->person->name)->assertDontSee('Verified affiliation')
        ->assertDontSee($this->person->email)->assertDontSee($this->owner->email);
    $this->patch(route('candidate.contacts.respond', $contact), ['action' => 'accept'])->assertSessionHasNoErrors();
    $check = EmployerVerification::forceCreate(['owner_id' => $this->owner->id, 'employer_id' => $this->company->id,
        'business_name' => $this->company->name, 'method' => 'manual', 'status' => 'approved', 'expires_at' => now()->addWeek()]);
    $this->get($url)->assertOk()->assertSee('Verified affiliation')->assertSee($identity->intro)->assertDontSee($this->person->email);
    $this->get(route('messages.index'))->assertOk()->assertSee($this->person->name);
    $this->getJson($url.'?after=0')->assertOk()->assertSee('Verified affiliation');
    $check->forceFill(['expires_at' => now()->subDay()])->save();
    $this->getJson($url.'?after=0')->assertOk()->assertDontSee('Verified affiliation')->assertSee('Company authorized');
    $this->actingAs($this->person)->get($url)->assertNotFound();
    $this->actingAs($this->owner)->delete(route('employer.teams.profiles.remove', $identity))->assertRedirect();
    expect($contact->refresh()->recruiter_profile_id)->toBeNull()->and($this->seat->fresh())->not->toBeNull();
    $this->actingAs($this->candidate)->getJson($url.'?after=0')->assertOk()->assertDontSee($this->person->name)->assertSee($this->owner->name);
});

test('invitation contacts must belong to the company and a demotion permanently detaches prior invitations', function () {
    $identity = ($this->authorize)();
    $company = Employer::factory()->active()->for($this->owner)->create();
    $this->postJson($this->contact, ['employer_id' => $company->id, 'recruiter_profile_id' => $identity->id] + $this->intro)
        ->assertJsonValidationErrors('recruiter_profile_id');
    $this->get(route('employer.invitations.compose', [$this->profile, 'job' => $this->job->id]))->assertOk()->assertSee($identity->name);
    $this->post(route('employer.invitations.store', $this->profile), ['employer_id' => $this->company->id,
        'job_listing_id' => $this->job->id, 'message' => 'Would you like to join our service team?', 'recruiter_profile_id' => $identity->id])->assertSessionHasNoErrors();
    $url = route('candidate.invitations.index');
    $this->actingAs($this->candidate)->get($url)->assertOk()->assertSee($identity->name)->assertSee($identity->intro)->assertDontSee($this->person->email);
    $role = route('employer.teams.role', $this->seat);
    $this->actingAs($this->owner)->patch($role, ['role' => 'viewer'])->assertSessionHasNoErrors();
    $this->patch($role, ['role' => 'recruiter'])->assertSessionHasNoErrors();
    expect($identity->fresh())->toBeNull()->and(JobInvitation::sole()->recruiter_profile_id)->toBeNull();
    $this->actingAs($this->candidate)->get($url)->assertOk()->assertDontSee($identity->name);
});

test('identity changes, loss of membership and company suspension end authorization', function () {
    $first = ($this->authorize)();
    $this->person->update(['name' => 'Changed name']);
    expect($first->fresh())->toBeNull();
    $suspended = ($this->authorize)();
    $this->person->forceFill(['status' => UserStatus::Suspended])->save();
    $this->person->forceFill(['status' => UserStatus::Active])->save();
    expect($suspended->fresh())->toBeNull();
    $second = ($this->authorize)();
    $this->actingAs($this->person)->delete(route('employer.teams.remove', $this->seat))->assertRedirect();
    expect($second->fresh())->toBeNull();
    $this->actingAs($this->owner)->post($this->store, $this->data)->assertSessionHasNoErrors();
    expect(RecruiterProfile::authorized()->count())->toBe(1);
    $this->company->forceFill(['status' => EmployerStatus::Suspended])->save();
    expect(RecruiterProfile::count())->toBe(0);
});
