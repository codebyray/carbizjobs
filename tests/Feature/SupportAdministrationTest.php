<?php

use App\Models\AdminAuditEvent;
use App\Models\JobListing;
use App\Models\SupportReply;
use App\Models\User;
use App\Services\TicketDesk;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    Storage::fake('local');
    $this->staff = User::factory()->create()->assignRole('admin');
    $this->agent = User::factory()->create()->givePermissionTo(['admin.access', 'support.manage']);
    $this->member = User::factory()->create(['name' => 'Taylor Mason'])->assignRole('candidate');
    $this->data = ['subject' => 'Posting issue', 'body' => 'Could you check this?', 'priority' => 'normal', 'category' => 'listing'];
    $this->desk = app(TicketDesk::class);
    $this->ticket = $this->desk->create($this->member, $this->data);
    $this->actingAs($this->staff);
});

test('staff manage shared reply drafts with placeholders, archiving and optimistic locking', function () {
    $library = route('admin.support.replies');
    $show = route('admin.support.show', $this->ticket);
    $this->get($library)->assertOk()->assertSee('Team library')->assertSee('Sign-in help');
    $data = ['title' => 'Check opening', 'body' => 'Hello [first_name], checking [ticket_number].', 'category' => 'listing'];
    $this->post(route('admin.support.replies.store'), $data)->assertRedirect($library);
    $draft = SupportReply::whereTitle($data['title'])->sole();
    $this->get($show)->assertOk()->assertSee('Hello Taylor, checking '.$this->ticket->number().'.')->assertSee('data-insert-reply', false);
    $this->post(route('admin.support.replies.store'), $data)->assertSessionHasErrors('title');
    $update = route('admin.support.replies.update', $draft);
    $this->put($update, ['revision' => 1, 'body' => 'Changed draft'] + $data)->assertRedirect($library);
    $this->put($update, ['revision' => 1] + $data)->assertSessionHasErrors('revision');
    $toggle = route('admin.support.replies.availability', $draft);
    $this->patch($toggle, ['revision' => 2, 'active' => 0])->assertRedirect($library);
    $this->get($show)->assertDontSee('Changed draft');
    $this->patch($toggle, ['revision' => 3, 'active' => 1])->assertRedirect($library);
    $this->get($show)->assertSee('Changed draft');
    $this->assertDatabaseCount('support_messages', 1);
    $this->assertDatabaseCount('admin_audit_events', 4);
    $this->get(route('admin.audit.show', AdminAuditEvent::first()))->assertOk()->assertSee('Check opening')->assertDontSee('Changed draft');
    $this->actingAs($this->member)->get(route('support.show', $this->ticket))->assertDontSee('Changed draft');
    $this->get($library)->assertForbidden();
    $this->put($update, $data)->assertForbidden();
});

test('linked records stay permission scoped and never grant conversation access or expose drafts', function () {
    $this->seed(JobTaxonomySeeder::class);
    $remote = ['workplace' => 'remote', 'state_code' => null, 'zip_code' => null, 'city' => null];
    $job = JobListing::factory()->published()->create($remote + ['title' => 'Linked opening']);
    $draft = JobListing::factory()->create($remote + ['title' => 'Private opening']);
    $other = User::factory()->create();
    $search = fn ($type, $q) => route('admin.support.records', ['type' => $type, 'q' => $q]);
    $link = fn ($type) => route('admin.support.link', [$this->ticket, $type]);
    $this->getJson($search('job', 'opening'))->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $job->id);
    $this->getJson($search('user', $other->email))->assertOk()->assertJsonPath('0.id', $other->id);
    $this->getJson($search('company', '#'.$job->employer_id))->assertJsonPath('0.id', $job->employer_id);
    $this->patch($link('job'), ['revision' => 1, 'record' => $draft->id])->assertNotFound();
    $this->patch($link('job'), ['revision' => 1, 'record' => $job->id])->assertSessionHas('notice');
    $this->patch($link('user'), ['revision' => 1, 'record' => $other->id])->assertSessionHasErrors('revision');
    $this->patch($link('user'), ['revision' => 2, 'record' => $other->id])->assertSessionHas('notice');
    $this->patch($link('company'), ['revision' => 3, 'record' => $job->employer_id])->assertSessionHas('notice');
    $show = route('admin.support.show', $this->ticket);
    $this->get($show)->assertSee(route('admin.listings.show', $job))->assertSee(route('admin.users.show', $other))
        ->assertSee(route('admin.companies.show', $job->employer))->assertSee(route('admin.users.show', $this->member));
    $this->actingAs($this->agent)->get($show)->assertOk()->assertDontSee('Linked opening')->assertDontSee($other->email)->assertDontSee('Related records');
    $this->getJson($search('job', 'opening'))->assertForbidden();
    $this->patch($link('user'), ['revision' => 4, 'record' => null])->assertForbidden();
    $this->actingAs($other)->get(route('support.show', $this->ticket))->assertNotFound();
    $this->actingAs($this->member)->get(route('support.show', $this->ticket))->assertDontSee('Linked opening')->assertDontSee($other->email);
    $this->actingAs($this->staff)->patch($link('user'), ['revision' => 4, 'record' => null])->assertSessionHas('notice');
    expect($this->ticket->refresh()->related_user_id)->toBeNull()->and($this->ticket->user_id)->toBe($this->member->id)
        ->and($this->ticket->first_response_at)->toBeNull()->and($this->member->inbox()->count())->toBe(1);
    $this->assertDatabaseHas('admin_audit_events', ['action' => 'ticket-link-job']);
});

test('bulk assignment and priority changes update the queue atomically with deadlines and notices', function () {
    $second = $this->desk->create($this->member, ['subject' => 'Second request'] + $this->data);
    $queue = route('admin.support.index');
    $bulk = route('admin.support.bulk');
    $first = $this->ticket->id.':1';
    $data = ['tickets' => [$first, $second->id.':1'], 'assignee' => $this->agent->id, 'priority' => 'urgent'];
    $this->get($queue)->assertOk()->assertSee('Select page');
    $this->patch($bulk, ['tickets' => [$first, $second->id.':2']] + $data)->assertSessionHasErrors('revision');
    expect($this->ticket->refresh()->priority)->toBe('normal');
    $this->assertDatabaseCount('admin_audit_events', 0);
    $this->patch($bulk, ['assignee' => $this->member->id] + $data)->assertSessionHasErrors('assigned_to');
    $this->from($queue)->patch($bulk, $data)->assertRedirect($queue);
    expect($this->ticket->refresh()->assigned_to)->toBe($this->agent->id)
        ->and($second->refresh()->priority)->toBe('urgent')
        ->and($second->response_due_at->equalTo($second->verified_at->addHours(4)))->toBeTrue()
        ->and($this->agent->inbox()->count())->toBe(4);
    $this->get($queue.'?priority=normal')->assertDontSee('Posting issue');
    $this->get($queue.'?agent=0')->assertDontSee('Posting issue');
    $this->get($queue.'?agent='.$this->agent->id.'&q=Mason&sort=priority')->assertSee('Posting issue')->assertSee('Second request');
    $this->patch($bulk, ['assignee' => '0', 'tickets' => [$second->id.':2']])->assertSessionHas('notice');
    expect($second->refresh()->assigned_to)->toBeNull()->and($second->priority)->toBe('urgent');
    $this->actingAs($this->member)->patch($bulk, $data)->assertForbidden();
});

test('reports measure verified cohorts, exclude internal notes and keep the live backlog independent', function () {
    $report = route('admin.support.report');
    $this->desk->create(null, ['email' => 'guest@example.invalid', 'name' => 'Guest'] + $this->data);
    $this->travel(20)->minutes();
    $this->desk->reply($this->ticket, $this->staff, ['body' => 'Private note'], true, true);
    $this->travel(10)->minutes();
    $this->desk->reply($this->ticket, $this->staff, ['body' => 'Public reply'], true, false);
    $this->travel(9)->days();
    $this->get($report.'?days=7')->assertOk()->assertViewHas('received', 0)->assertViewHas('average', '—')
        ->assertViewHas('workload', fn ($rows) => (int) $rows->first()->waiting === 1);
    $this->get($report)->assertOk()->assertViewHas('received', 1)->assertViewHas('answered', 1)
        ->assertViewHas('average', '30 min')->assertViewHas('guests', 0)->assertSee('Job listings');
    $this->get($report.'?days=8')->assertSessionHasErrors('days');
    $this->actingAs($this->agent)->get($report)->assertForbidden();
    $this->get(route('admin.support.index'))->assertDontSee($report);
});

test('support attachments open in a shared in-page viewer and other formats remain downloads', function () {
    $this->desk->reply($this->ticket, $this->member, [
        'body' => 'Supporting documents', 'attachments' => [
            UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->image('screenshot.png'),
            UploadedFile::fake()->create('notes.txt', 2, 'text/plain'),
        ],
    ], false, false);
    $message = $this->ticket->messages()->latest('id')->first();
    foreach (['admin.support.' => $this->staff, 'support.' => $this->member] as $prefix => $user) {
        $file = fn ($i) => route($prefix.'file', [$this->ticket, $message->id, $i]);
        $this->actingAs($user)->get(route($prefix.'show', $this->ticket))
            ->assertOk()->assertSee('id="ticket-preview"', false)->assertSee('data-preview="'.$file(0).'?preview=1"', false)
            ->assertSee('data-preview="'.$file(1).'?preview=1"', false)->assertDontSee($file(2).'?preview=1')
            ->assertDontSee('?preview=1" target="_blank"', false)->assertSee('No preview');
        $this->get($file(0).'?preview=1')->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=proof.pdf');
        $this->get($file(0))->assertDownload('proof.pdf');
        $this->get($file(2).'?preview=1')->assertDownload('notes.txt');
        $this->post(route($prefix.'reply', $this->ticket), [])->assertSessionHasErrors('body')
            ->assertRedirect(route($prefix.'show', $this->ticket));
    }
});
