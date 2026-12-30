<?php

use App\Enums\UserStatus;
use App\Models\AdminAuditEvent;
use App\Models\FeatureIdea;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\GuestTicketLink;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->member = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->feedback = ['subject' => 'Private subject 987', 'body' => 'A confidential observation', 'feedback_type' => 'idea'];
    $this->entry = ['title' => 'Filter by shift', 'summary' => 'Find overnight work.', 'stage' => 'review', 'published' => 1];
    $this->queue = route('admin.support.index', ['queue' => 'feedback']);
    $this->board = route('features.index');
});

test('bug screenshots use private support storage and only the owner and support team can preview them', function () {
    $this->actingAs($this->member)->postJson(route('support.feedback'), [
        'feedback_type' => 'bug', 'user_id' => $this->owner->id, 'priority' => 'urgent', 'category' => 'fraud',
        'screenshots' => [UploadedFile::fake()->image('private.png')], 'feature_idea_id' => 800,
    ] + $this->feedback)->assertCreated();
    $ticket = SupportTicket::sole();
    expect($ticket->user_id)->toBe($this->member->id)->and($ticket->feedback_type)->toBe('bug')
        ->and($ticket->category)->toBe('technical')->and($ticket->priority)->toBe('normal')
        ->and($ticket->feature_idea_id)->toBeNull()->and($this->admin->inbox()->count())->toBe(1);
    $params = [$ticket, $ticket->messages()->sole()->id, 0, 'preview' => 1];
    $this->get(route('support.file', $params))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->actingAs($this->owner)->get(route('support.file', $params))->assertNotFound();
    $this->get(route('admin.support.file', $params))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.support.file', $params))->assertOk();
    $this->get($this->queue.'&kind=bug')->assertOk()->assertSee($ticket->subject);
    $this->get($this->queue.'&kind=idea')->assertOk()->assertDontSee($ticket->subject);
    $this->patch(route('admin.support.features.connect', $ticket), ['mode' => 'create', 'revision' => 1] + $this->entry)->assertNotFound();
    $this->get($this->board)->assertOk()->assertDontSee('private.png')->assertDontSee($ticket->subject);
});

test('visitor feedback must be confirmed and unverified tickets cannot be published', function () {
    $this->postJson(route('feedback.store'), $this->feedback)->assertJsonValidationErrors(['name', 'email']);
    $this->postJson(route('feedback.store'), $this->feedback + ['name' => 'Guest', 'email' => 'guest@example.org'])->assertCreated();
    Notification::assertSentOnDemand(GuestTicketLink::class);
    $ticket = SupportTicket::sole();
    expect($ticket->verified_at)->toBeNull()->and($this->admin->inbox()->count())->toBe(0);
    $this->actingAs($this->admin)->get($this->queue)->assertDontSee($ticket->subject);
    $this->patch(route('admin.support.features.connect', $ticket), ['mode' => 'create', 'revision' => 1] + $this->entry)->assertNotFound();
    $this->assertDatabaseCount('feature_ideas', 0);
});

test('feedback validates type, screenshot format, size and count', function () {
    $this->actingAs($this->owner);
    foreach ([
        ['feedback_type' => 'appeal'],
        ['screenshots' => [UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf')]],
        ['screenshots' => [UploadedFile::fake()->image('huge.jpg')->size(5121)]],
        ['screenshots' => array_fill(0, 6, UploadedFile::fake()->image('a.png'))],
    ] as $fields) {
        $this->postJson(route('feedback.store'), $fields + $this->feedback)->assertUnprocessable();
    }
    $this->assertDatabaseCount('support_tickets', 0);
});

test('moderation links multiple private tickets to one curated entry and honors visibility and revisions', function () {
    $this->actingAs($this->member)->postJson(route('feedback.store'), $this->feedback)->assertCreated();
    $ticket = SupportTicket::sole();
    $show = route('admin.support.show', $ticket);
    $connect = route('admin.support.features.connect', $ticket);
    $this->get($this->board)->assertOk()->assertDontSee($ticket->subject);
    $this->actingAs($this->owner)->postJson(route('support.feedback'), ['subject' => 'Another request'] + $this->feedback)->assertCreated();
    $second = SupportTicket::latest('id')->first();
    $this->actingAs($this->admin)->get($show)->assertOk()->assertSee('New board entry');
    $create = ['mode' => 'create', 'revision' => 1, 'published' => 0] + $this->entry;
    $this->patch($connect, $create)->assertRedirect($show);
    $this->patch($connect, $create)->assertSessionHasErrors('revision');
    $idea = FeatureIdea::sole();
    $this->get($this->board)->assertDontSee($idea->title);
    $this->put(route('features.vote', $idea))->assertNotFound();
    $this->get(route('admin.support.features'))->assertOk()->assertSee($idea->title);
    $link = route('admin.support.features.connect', $second);
    $this->patch($link, ['mode' => 'link', 'idea_id' => $idea->id, 'revision' => 1])->assertSessionHasNoErrors();
    expect($idea->tickets()->count())->toBe(2);
    $this->patch($link, ['mode' => 'unlink', 'revision' => 2])->assertSessionHasNoErrors();
    expect($idea->tickets()->count())->toBe(1);
    $edit = route('admin.support.features.update', $idea);
    $this->patch($edit, ['revision' => 1] + $this->entry)->assertSessionHas('notice');
    $this->patch($edit, ['revision' => 1, 'published' => 0] + $this->entry)->assertSessionHasErrors('revision');
    $this->get($this->queue.'&feature='.$idea->id)->assertSee($ticket->subject)->assertDontSee($second->subject);
    $this->actingAs($this->member)->get(route('support.show', $ticket))->assertOk()->assertSee($idea->title);
    expect(AdminAuditEvent::where('action', 'ticket-feature')->count())->toBe(3)
        ->and(AdminAuditEvent::where('action', 'feature-updated')->sole()->change_set)->toBe(['published' => [false, true]]);
    auth()->logout();
    $this->get($this->board.'?stage=review&q=overnight')->assertOk()->assertSee($idea->title)
        ->assertDontSee($ticket->subject)->assertDontSee($this->member->name)->assertDontSee($this->feedback['body']);
    $this->get($this->board.'?stage=planned')->assertDontSee($idea->title);
});

test('verified members can vote once and retract only their vote, including after release', function () {
    $idea = FeatureIdea::forceCreate($this->entry);
    $url = route('features.vote', $idea);
    $this->putJson($url)->assertUnauthorized();
    $this->actingAs(User::factory()->unverified()->create())->putJson($url)->assertForbidden();
    $this->actingAs(User::factory()->create(['status' => UserStatus::Banned]))->putJson($url)->assertForbidden();
    $this->actingAs($this->member)->from($this->board)->put($url, ['user_id' => $this->admin->id])->assertRedirect($this->board);
    $this->put($url)->assertSessionHas('notice');
    $this->get($this->board)->assertOk()->assertSee('1 vote')->assertSee('Remove vote');
    $this->actingAs($this->owner)->put($url)->assertSessionHas('notice');
    expect($idea->voters()->count())->toBe(2);
    $idea->forceFill(['stage' => 'shipped'])->save();
    $this->delete($url, ['user_id' => $this->member->id])->assertSessionHas('notice');
    $this->put($url)->assertSessionHasErrors('vote');
    expect($idea->voters()->sole()->is($this->member))->toBeTrue();
    $this->member->delete();
    expect($idea->voters()->count())->toBe(0);
});

test('limited staff cannot read feedback or manage feature requests', function () {
    $this->actingAs($this->member)->postJson(route('support.feedback'), $this->feedback)->assertCreated();
    $limited = User::factory()->create()->givePermissionTo('admin.access');
    $this->actingAs($limited)->get($this->queue)->assertForbidden();
    $this->get(route('admin.support.features'))->assertForbidden();
    $this->patch(route('admin.support.features.connect', SupportTicket::sole()), ['mode' => 'create', 'revision' => 1] + $this->entry)->assertForbidden();
    $this->assertDatabaseCount('feature_ideas', 0);
});
