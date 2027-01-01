<?php

use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\HiringEvent;
use App\Models\JobListing;
use App\Models\SchoolPartnership;
use App\Models\State;
use App\Models\TradeSchool;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'NV', 'name' => 'Nevada']]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->rep = User::factory()->create()->assignRole('employer');
    $this->org = Employer::factory()->active()->for($this->rep)->create(['name' => 'Valley Auto College', 'business_type' => 'school']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->dealer = Employer::factory()->active()->for($this->owner)->create(['name' => 'Sunset Motors']);
    $this->details = ['city' => 'Fresno', 'state_code' => 'CA', 'website' => 'https://school.example.org', 'summary' => 'Hands-on automotive education.',
        'evidence' => 'Private staff directory reference', 'authorized' => 1, 'revision' => 0];
    $this->program = ['name' => 'Diesel systems', 'credential' => 'Certificate', 'format' => 'Hybrid', 'months' => 14, 'description' => 'Study truck engines.'];
    $this->submit = route('employer.schools.submit', $this->org);
    $this->portal = route('employer.schools.index');
    $this->directory = route('schools.index');
    $this->enroll = function (bool $verify = true) {
        $this->actingAs($this->rep)->post($this->submit, $this->details)->assertSessionHasNoErrors()->assertRedirect();
        $school = TradeSchool::sole();
        if ($verify) {
            $this->actingAs($this->admin)->patch(route('admin.schools.review', $school), ['decision' => 'verified', 'revision' => 1])->assertSessionHasNoErrors();
        }

        return $school->refresh();
    };
});

test('verification requires an approved owner, private evidence and an independent admin decision', function () {
    config(['app.public_indexing' => true]);
    $this->actingAs($this->owner)->post($this->submit, $this->details)->assertNotFound();
    $pending = Employer::factory()->for($this->owner)->create();
    $this->post(route('employer.schools.submit', $pending), $this->details)->assertNotFound();
    $this->actingAs($this->rep)->get($this->portal)->assertOk()->assertSee('Request verification');
    $this->post($this->submit, ['website' => 'javascript:alert(1)', 'authorized' => 0] + $this->details)->assertSessionHasErrors(['website', 'authorized']);
    $school = ($this->enroll)(false);
    $review = route('admin.schools.review', $school);
    $this->get($school->publicUrl())->assertNotFound();
    $this->get($this->directory)->assertOk()->assertDontSee($school->name);
    $this->patch($review, ['decision' => 'verified', 'revision' => 1])->assertForbidden();
    $notice = $this->admin->notifications()->where('topic', NoticeTopic::CompanyQueue)->sole();
    $message = new PortalNotice(NoticeTopic::CompanyQueue, $notice->data);
    expect($message->isActionable($this->admin))->toBeTrue();
    $this->actingAs($this->admin)->get(route('admin.schools.index'))->assertOk()->assertSee($this->details['evidence']);
    $this->patch($review, ['decision' => 'declined', 'revision' => 1])->assertSessionHasErrors('feedback');
    $this->patch($review, ['decision' => 'declined', 'revision' => 1, 'feedback' => 'Check staff link'])->assertSessionHasNoErrors();
    expect($message->isActionable($this->admin))->toBeFalse();
    $this->actingAs($this->rep)->get($this->portal)->assertSee('Check staff link');
    $this->post($this->submit, ['revision' => 2] + $this->details)->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->patch($review, ['decision' => 'verified', 'revision' => 1])->assertSessionHasErrors('decision');
    $this->patch($review, ['decision' => 'verified', 'revision' => 3, 'feedback' => 'Private decision'])->assertSessionHasNoErrors();
    expect(AdminAuditEvent::where('action', 'school-verified')->sole()->subject_id)->toEqual($this->org->id);
    $this->get(route('sitemap'))->assertOk()->assertSee($school->publicUrl());
    $this->get($school->publicUrl())->assertOk()->assertSee('Fresno')->assertDontSee($this->details['evidence'])->assertDontSee('Private decision');
    $this->patch($review, ['decision' => 'suspended', 'revision' => 4, 'feedback' => 'Review required'])->assertSessionHasNoErrors();
    $this->get($school->publicUrl())->assertNotFound();
    $this->get(route('sitemap'))->assertDontSee($school->publicUrl());
    $this->actingAs($this->rep)->post($this->submit, ['revision' => 5] + $this->details)->assertForbidden();
});

test('only a verified school manages searchable programs and profile edits require fresh review', function () {
    $school = ($this->enroll)();
    $create = route('employer.schools.programs.store', $school);
    $this->actingAs($this->owner)->post($create, $this->program)->assertNotFound();
    $this->actingAs($this->rep)->get($this->portal)->assertOk()->assertSee('Add program');
    $this->post($create, ['url' => 'file:///tmp/unsafe'] + $this->program)->assertSessionHasErrors('url');
    $this->post($create, $this->program)->assertSessionHasNoErrors();
    $this->post($create, $this->program)->assertSessionHasErrors('name');
    $this->get($this->portal)->assertOk()->assertSee('Diesel systems');
    $this->get($this->directory.'?q=Diesel&state=CA')->assertOk()->assertSee($school->name)->assertSee('Diesel systems');
    $this->get($this->directory.'?q=Diesel&state=NV')->assertDontSee($school->name);
    $this->get($this->directory.'?q=Private')->assertDontSee($school->name);
    $this->get($school->publicUrl())->assertOk()->assertSee('14 months');
    $manage = route('employer.schools.programs.manage', [$school, $school->programs()->sole()]);
    $this->put($manage, ['months' => 9] + $this->program)->assertSessionHasNoErrors();
    $this->get($school->publicUrl())->assertSee('9 months');
    $this->delete($manage)->assertSessionHasNoErrors();
    $this->get($school->publicUrl())->assertDontSee('Diesel systems');
    $this->post($this->submit, ['revision' => 2] + $this->details)->assertSessionHasNoErrors();
    $this->get($school->publicUrl())->assertNotFound();
    $this->post($create, $this->program)->assertNotFound();
});

test('school verification follows the approved organization and never grants candidates or read-only staff write access', function () {
    $school = ($this->enroll)();
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate)->get($this->portal)->assertForbidden();
    $this->get($school->publicUrl())->assertOk()->assertDontSee('Request partnership');
    $reader = User::factory()->create()->givePermissionTo(['admin.access', 'employers.view']);
    $this->actingAs($reader)->get(route('admin.schools.index'))->assertOk()->assertDontSee('Suspend verification');
    $this->patch(route('admin.schools.review', $school), ['decision' => 'suspended', 'feedback' => 'Reason', 'revision' => 2])->assertForbidden();
    $this->actingAs($this->rep)->get(route('employer.companies.index'))->assertSee('School profile');
    $this->org->forceFill(['name' => 'Other school'])->save();
    $this->get($school->publicUrl())->assertNotFound();
    $this->org->forceFill(['name' => $school->name, 'user_id' => $this->owner->id])->save();
    $this->get($school->publicUrl())->assertNotFound();
    $this->actingAs($this->owner)->get($this->portal.'?company='.$this->org->id)->assertDontSee($this->details['evidence']);
    $this->post($this->submit, $this->details)->assertForbidden();
});

test('schools can feature only public opportunities and visible campus events from accepted partners', function () {
    $school = ($this->enroll)();
    $apply = route('employer.schools.apply', $school);
    $request = ['company' => $this->dealer->id, 'message' => 'Private request to host interviews'];
    $job = JobListing::factory()->published()->remote()->for($this->dealer)->create(['title' => 'Junior mechanic']);
    $own = JobListing::factory()->published()->remote()->for($this->org)->create(['title' => 'Lab assistant']);
    $event = HiringEvent::forceCreate(['employer_id' => $this->dealer->id, 'owner_id' => $this->owner->id,
        'title' => 'Campus hiring day', 'slug' => 'campus-hiring-day', 'description' => 'Recruiting', 'instructions' => 'Join us',
        'format' => 'virtual', 'timezone' => 'America/Los_Angeles', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHour(), 'published_at' => now()]);
    $jobs = route('employer.schools.feature', [$school, 'jobs']);
    $events = route('employer.schools.feature', [$school, 'events']);
    $this->actingAs($this->rep)->post($apply, ['company' => $this->org->id] + $request)->assertForbidden();
    $this->post($jobs, ['item' => $own->id])->assertSessionHasNoErrors();
    $this->get($school->publicUrl())->assertOk()->assertSee('Lab assistant');
    $this->delete($jobs, ['item' => $own->id])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get($this->portal.'?school='.$school->id)->assertOk()->assertSee('Send partnership request');
    $this->post($apply, $request)->assertSessionHasNoErrors();
    $this->post($apply, $request)->assertSessionHasErrors('company');
    $link = SchoolPartnership::sole();
    $decide = route('employer.schools.decide', [$school, $link]);
    $accept = ['decision' => 'accepted', 'revision' => 1];
    $this->patch($decide, $accept)->assertForbidden();
    $this->actingAs($this->rep)->get($this->portal)->assertOk()->assertSee($request['message'])->assertDontSee('Junior mechanic');
    $this->post($jobs, ['item' => $job->id])->assertNotFound();
    $this->post($events, ['item' => $event->id])->assertNotFound();
    $this->patch($decide, $accept)->assertSessionHasNoErrors();
    $this->get($this->portal)->assertOk()->assertSee('Junior mechanic')->assertSee('Campus hiring day');
    $this->post($jobs, ['item' => $job->id])->assertSessionHasNoErrors();
    $this->post($events, ['item' => $event->id])->assertSessionHasNoErrors();
    $this->get($school->publicUrl())->assertOk()->assertSee($job->publicUrl())->assertSee($event->publicUrl())
        ->assertDontSee('Lab assistant')->assertDontSee($request['message']);
    $job->forceFill(['is_confidential' => true])->save();
    $event->forceFill(['cancelled_at' => now()])->save();
    $this->get($school->publicUrl())->assertDontSee('Junior mechanic')->assertDontSee('Campus hiring day');
    $this->post($jobs, ['item' => $job->id])->assertNotFound();
    $this->post($events, ['item' => $event->id])->assertNotFound();
    $this->actingAs($this->owner)->patch($decide, ['decision' => 'ended', 'revision' => 2])->assertSessionHasNoErrors();
    expect($school->jobs()->count())->toBe(0)->and($school->events()->count())->toBe(0);
    $this->post($apply, $request)->assertSessionHasNoErrors();
    $this->actingAs($this->rep)->patch($decide, $accept)->assertSessionHasErrors('decision');
    $this->patch($decide, ['decision' => 'declined', 'revision' => 4])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post($apply, $request)->assertSessionHasNoErrors();
    $this->patch($decide, ['decision' => 'withdrawn', 'revision' => 6])->assertSessionHasNoErrors();
    expect($link->refresh()->status)->toBe('withdrawn');
});
