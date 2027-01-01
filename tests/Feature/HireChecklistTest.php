<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Department;
use App\Models\Employer;
use App\Models\HireChecklist;
use App\Models\HireTask;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\NewHire;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-05 12:00 UTC'));
    Notification::fake();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $company = Employer::factory()->active()->for($this->owner)->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create(['link_type' => LinkType::OnSite, 'apply_url' => null]);
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => 'Service advisor', 'company_name' => $company->name, 'applicant' => ['name' => 'Casey Candidate'],
        'hired_at' => now(),
    ]);
    $offer = JobOffer::forceCreate([
        'job_listing_id' => $job->id, 'employer_id' => $company->id, 'owner_id' => $this->owner->id,
        'candidate_id' => $this->candidate->id, 'application_submission_id' => $entry->id,
        'status' => 'accepted', 'hired_at' => now(), 'resolved_at' => now(), 'expires_at' => now()->addDay(),
        'terms' => ['candidate' => 'Casey Candidate', 'title' => 'Service advisor', 'company' => $company->name,
            'fields' => ['zone' => 'America/Denver', 'start' => now()->addWeek()->toDateString(), 'location' => 'Denver, CO']],
    ]);
    $this->hire = NewHire::forceCreate(['job_offer_id' => $offer->id])->refresh();
    $this->company = $company;
    $this->workspace = route('hires.show', $offer);
    $this->add = route('hires.tasks.store', $offer);
    $this->templates = route('hires.templates.store', $company);
    $this->tasks = [
        ['title' => 'Prepare diagnostic scanner', 'assignee' => 'employer', 'day_offset' => -8],
        ['title' => 'Review shop rules', 'assignee' => 'candidate', 'day_offset' => 0],
    ];
    $this->plan = ['name' => 'Shop setup', 'department_id' => $job->category->department_id, 'items' => $this->tasks];
    $this->actingAs($this->owner);
});

test('company and matching department checklists copy once and survive template edits and deletion', function () {
    $this->get(route('hires.templates.index'))->assertOk()->assertSee('Automotive starters');
    $this->get(route('hires.templates.create', ['company' => $this->company, 'starter' => 'technicians']))->assertOk()->assertSee('Technician shop setup');
    $this->post($this->templates, $this->plan)->assertSessionHasNoErrors();
    $template = HireChecklist::sole();
    $update = route('hires.templates.update', [$this->company, $template]);
    $this->get(route('hires.templates.edit', [$this->company, $template]))->assertOk()->assertSee('Shop setup');
    $this->post($this->templates, ['department_id' => null, 'name' => 'Store opening'] + $this->plan)->assertSessionHasNoErrors();
    $this->get($this->workspace)->assertOk()->assertSee('Shop setup')->assertSee('Store opening');
    $apply = ['version' => 1, 'action' => 'apply', 'template' => $template->id, 'template_revision' => 1];
    $this->post($this->add, $apply)->assertSessionHasNoErrors()->assertRedirect($this->workspace.'#checklist');
    $this->post($this->add, $apply)->assertSessionHasNoErrors();
    expect(HireTask::count())->toBe(2)
        ->and(DB::table('hire_checklists')->value('items'))->not->toContain('diagnostic scanner')
        ->and(DB::table('hire_tasks')->value('title'))->not->toContain('diagnostic scanner');
    $this->get($this->workspace)->assertOk()->assertSee('Overdue')->assertSee('1 of 5 steps complete');
    $this->patch($update, ['revision' => 1, 'items' => [['title' => 'Updated task'] + $this->tasks[0]]] + $this->plan)->assertSessionHasNoErrors();
    $this->post($this->add, $apply)->assertSessionHasErrors('template');
    $this->delete($update, ['revision' => 1])->assertSessionHasErrors('revision');
    $this->delete($update, ['revision' => 2])->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->get($this->workspace)->assertOk()->assertSee('Prepare diagnostic scanner')
        ->assertDontSee('Updated task')->assertDontSee('Use template')->assertDontSee('Store opening');
});

test('templates require current ownership and matching departments even on direct posts', function () {
    $this->post($this->templates, ['department_id' => Department::where('slug', 'sales')->sole()->id] + $this->plan)->assertSessionHasNoErrors();
    $template = HireChecklist::sole();
    $this->get($this->workspace)->assertDontSee('Shop setup');
    $apply = ['version' => 1, 'action' => 'apply', 'template' => $template->id, 'template_revision' => 1];
    $this->post($this->add, $apply)->assertNotFound();
    $other = Employer::factory()->active()->for($this->owner)->create();
    $this->post(route('hires.templates.store', $other), $this->plan)->assertSessionHasNoErrors();
    $this->post($this->add, ['template' => HireChecklist::latest('id')->first()->id] + $apply)->assertNotFound();
    $this->actingAs($this->candidate)->get(route('hires.templates.index'))->assertForbidden();
    $this->post($this->add, $apply)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->post($this->templates, $this->plan)->assertNotFound();
    $this->delete(route('hires.templates.update', [$this->company, $template]), ['revision' => 1])->assertNotFound();
    $this->post($this->add, $apply)->assertNotFound();
    $this->assertDatabaseCount('hire_tasks', 0);
});

test('only assignees complete and reopen tasks and the dashboard follows both responsibilities', function () {
    $this->hire->forceFill(['stage' => 'ready'])->save();
    $this->post($this->add, ['action' => 'add', 'version' => 1, 'due_on' => '2027-01-12'] + $this->tasks[1])->assertSessionHasNoErrors();
    $task = HireTask::sole();
    $url = route('hires.tasks.update', [$this->hire, $task]);
    $action = route('hires.index', ['view' => 'action']);
    $ready = route('hires.index', ['view' => 'ready']);
    $this->get($action)->assertOk()->assertDontSee($this->workspace);
    $this->get($ready)->assertOk()->assertDontSee($this->workspace);
    $this->get(route('hires.index', ['view' => 'waiting']))->assertSee('Waiting for candidate tasks');
    $complete = ['version' => 1, 'revision' => 1, 'action' => 'complete'];
    $this->patch($url, $complete)->assertForbidden();
    $this->actingAs($this->candidate)->get($action)->assertOk()->assertSee('1 task for you');
    $this->patch($url, ['action' => 'remove'] + $complete)->assertForbidden();
    $this->patch($url, $complete)->assertSessionHasNoErrors();
    $this->patch($url, $complete)->assertSessionHasErrors('task');
    $this->get($ready)->assertOk()->assertSee($this->workspace);
    $this->get($this->workspace)->assertSee('4 of 4 steps complete');
    $this->actingAs($this->owner)->patch($url, ['action' => 'remove', 'revision' => 2] + $complete)->assertSessionHasErrors('task');
    $this->actingAs($this->candidate)->patch($url, ['action' => 'reopen', 'revision' => 2] + $complete)->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->patch($url, ['action' => 'edit', 'revision' => 3, 'due_on' => '2027-01-11'] + $complete + $this->tasks[0])->assertSessionHasNoErrors();
    $this->get($action)->assertSee('1 task for you');
    $this->patch($url, ['action' => 'remove', 'revision' => 4] + $complete)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('hire_tasks', 0);
});

test('changed start dates shift open deadlines but preserve completed ones and reject stale requests', function () {
    foreach ($this->tasks as $item) {
        $this->post($this->add, ['action' => 'add', 'version' => 1, 'due_on' => $this->hire->startDay()->addDays($item['day_offset'])->toDateString()] + $item)->assertSessionHasNoErrors();
    }
    $task = HireTask::where('assignee', 'employer')->sole();
    $url = route('hires.tasks.update', [$this->hire, $task]);
    $this->patch($url, ['version' => 1, 'revision' => 1, 'action' => 'complete'])->assertSessionHasNoErrors();
    $this->patch($this->workspace, ['action' => 'share', 'version' => 1, 'location' => 'Service drive',
        'contact' => 'Taylor', 'email' => 'work@example.com', 'start' => '2027-01-20'])->assertSessionHasNoErrors();
    $this->patch($url, ['version' => 1, 'revision' => 2, 'action' => 'reopen'])->assertSessionHasErrors('task');
    $this->get($this->workspace)->assertOk()->assertSee('Due Jan 4, 2027')->assertSee('Due Jan 20, 2027');
    $this->patch($url, ['version' => 2, 'revision' => 2, 'action' => 'reopen'])->assertSessionHasNoErrors();
    $this->get($this->workspace)->assertOk()->assertSee('Due Jan 12, 2027');
});

test('templates and individual tasks reject invalid assignments, offsets, duplicates and empty lists', function () {
    $this->postJson($this->templates, ['items' => []] + $this->plan)->assertJsonValidationErrors('items');
    $this->postJson($this->templates, ['items' => [$this->tasks[0], ['title' => 'PREPARE  diagnostic scanner'] + $this->tasks[1]]] + $this->plan)
        ->assertJsonValidationErrors('items');
    $this->postJson($this->add, ['action' => 'add', 'version' => 1, 'title' => 'Invalid', 'assignee' => 'admin', 'due_on' => '2027-06-01'])
        ->assertJsonValidationErrors(['assignee', 'due_on']);
    $this->assertDatabaseCount('hire_tasks', 0);
    $this->assertDatabaseCount('hire_checklists', 0);
});
