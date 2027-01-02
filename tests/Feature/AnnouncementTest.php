<?php

use App\Events\PortalChanged;
use App\Models\AdminAuditEvent;
use App\Models\Announcement;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->employer = User::factory()->create()->assignRole('employer');
    $this->message = [
        'title' => 'Maintenance window', 'body' => 'Save your work before Friday.',
        'audience' => 'all', 'severity' => 'info', 'enabled' => '1',
        'starts_at' => null, 'ends_at' => null,
    ];
});

test('only staff with platform settings access may manage announcements', function () {
    $this->get(route('announcements.index'))->assertRedirect();
    $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->message)->assertRedirectToRoute('admin.announcements.index');
    $post = Announcement::sole();
    $this->get(route('admin.announcements.edit', $post))->assertOk()->assertSee('Save your work');
    $this->get(route('announcements.index'))->assertForbidden();

    foreach ([$this->candidate, $this->employer, User::factory()->create()->givePermissionTo('admin.access')] as $user) {
        $this->actingAs($user)->get(route('admin.announcements.index'))->assertForbidden();
        $this->post(route('admin.announcements.store'), $this->message)->assertForbidden();
        $this->put(route('admin.announcements.update', $post), $this->message + ['revision' => 1])->assertForbidden();
        $this->delete(route('admin.announcements.destroy', $post), ['revision' => 1])->assertForbidden();
    }

    expect(Announcement::sole()->created_by)->toBe($this->admin->id);
});

test('live audiences use current portal access for every list, dashboard and read action', function () {
    $this->actingAs($this->admin);
    foreach (['all' => 'General update', 'employer' => 'Hiring update', 'candidate' => 'Resume update'] as $key => $title) {
        $this->post(route('admin.announcements.store'), ['audience' => $key, 'title' => $title] + $this->message)->assertSessionHasNoErrors();
    }
    $post = Announcement::where('audience', 'employer')->sole();
    $this->actingAs($this->candidate)->get(route('announcements.index'))->assertOk()
        ->assertSee('General update')->assertSee('Resume update')->assertDontSee('Hiring update');
    $this->patch(route('announcements.update', $post), ['read' => 1, 'revision' => 1])->assertNotFound();
    $this->actingAs($this->employer)->get(route('announcements.index'))->assertSee('Hiring update')->assertDontSee('Resume update');
    $this->get(route('dashboard'))->assertOk()->assertSee('Hiring update')->assertDontSee('Resume update');
    $this->actingAs(User::factory()->create()->assignRole(['candidate', 'employer']))->get(route('announcements.index'))
        ->assertSee('General update')->assertSee('Hiring update')->assertSee('Resume update');
    $this->actingAs(User::factory()->unverified()->create()->assignRole('employer'))->get(route('announcements.index'))->assertRedirect();
    $this->assertDatabaseCount('announcement_reads', 0);
});

test('unpublished and out of window announcements stay private and start and end on time', function () {
    $this->travelTo(now()->startOfMinute());
    $schedule = ['starts_at' => now()->addHour()->format('Y-m-d\TH:i'), 'ends_at' => now()->addHours(2)->format('Y-m-d\TH:i')];
    $this->actingAs($this->admin)->post(route('admin.announcements.store'), $schedule + $this->message)->assertSessionHasNoErrors();
    $post = Announcement::sole();
    $this->post(route('admin.announcements.store'), ['enabled' => 0, 'title' => 'Unpublished news'] + $this->message);
    $this->get(route('admin.announcements.index', ['status' => 'scheduled', 'audience' => 'all']))->assertSee($post->title)->assertDontSee('Unpublished news');
    $this->actingAs($this->candidate)->get(route('announcements.index'))->assertDontSee($post->title)->assertDontSee('Unpublished news');
    $this->travel(1)->hour();
    $this->get(route('announcements.index'))->assertSee($post->title)->assertDontSee('Unpublished news');
    $this->travel(1)->hour();
    $this->get(route('announcements.index'))->assertDontSee($post->title);
    $this->patch(route('announcements.update', $post), ['read' => 1, 'revision' => 1])->assertNotFound();
    $this->actingAs($this->admin)->get(route('admin.announcements.index', ['status' => 'expired']))->assertSee($post->title);
});

test('read receipts are per member, urgent posts lead, and only material edits reset receipts', function () {
    $this->actingAs($this->admin)->post(route('admin.announcements.store'), ['severity' => 'urgent', 'body' => '<script>unsafe()</script>'] + $this->message);
    $post = Announcement::sole();
    $this->post(route('admin.announcements.store'), ['title' => 'Later information'] + $this->message);
    $url = route('announcements.update', $post);
    $this->actingAs($this->candidate)->get(route('dashboard'))->assertOk()->assertSee($post->title)->assertDontSee('Later information');
    $this->get(route('announcements.index'))->assertSee('<script>unsafe()</script>')->assertDontSee('<script>unsafe()</script>', false);
    $this->patch($url, ['read' => 1, 'revision' => 1])->assertRedirect();
    $this->patch($url, ['read' => 1, 'revision' => 1])->assertRedirect();
    $this->assertDatabaseCount('announcement_reads', 1);
    $this->get(route('announcements.index', ['unread' => 1]))->assertDontSee($post->title);
    $this->get(route('dashboard'))->assertSee('Later information')->assertDontSee($post->title);
    $this->get(route('announcements.index'))->assertSee('Mark unread');
    $this->patch($url, ['read' => 0, 'revision' => 1])->assertRedirect();
    $this->assertDatabaseCount('announcement_reads', 0);
    $this->patch($url, ['read' => 1, 'revision' => 1]);
    $this->actingAs($this->employer)->get(route('announcements.index', ['unread' => 1]))->assertSee($post->title);

    $edit = route('admin.announcements.update', $post);
    $this->actingAs($this->admin)->put($edit, ['enabled' => 0, 'severity' => 'urgent', 'body' => $post->body, 'revision' => 1] + $this->message)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('announcement_reads', 1);
    $this->put($edit, ['revision' => 2] + $this->message)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('announcement_reads', 0);
    $this->actingAs($this->candidate)->patch($url, ['read' => 1, 'revision' => 1])->assertStatus(409);
    $this->patch($url, ['read' => 1, 'revision' => 3])->assertRedirect();
    $this->actingAs($this->admin)->get(route('admin.audit.index', ['area' => 'Announcements']))->assertOk()->assertSee('Announcement updated');
    $this->delete(route('admin.announcements.destroy', $post), ['revision' => 1])->assertSessionHasErrors('revision');
    $this->delete(route('admin.announcements.destroy', $post), ['revision' => 3])->assertRedirectToRoute('admin.announcements.index');
    $this->assertDatabaseCount('announcement_reads', 0);
    $this->assertDatabaseMissing('announcements', ['id' => $post->id]);
    expect(AdminAuditEvent::where('action', 'announcement-delete')->sole()->outcome)->toBe('completed');
});

test('invalid audience, priority, timing and blank messages cannot be published', function () {
    $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
        'title' => ' ', 'body' => '', 'audience' => 'public', 'severity' => 'error', 'enabled' => 2,
        'starts_at' => '2030-01-01T10:00', 'ends_at' => '2030-01-01T09:59',
    ])->assertSessionHasErrors(['title', 'body', 'audience', 'severity', 'enabled', 'ends_at']);
    $this->assertDatabaseCount('announcements', 0);
});

test('drawer details and bulk reads enforce audience and time windows and keep the bell count independent', function () {
    $this->actingAs($this->admin);
    foreach ([
        ['title' => 'Public to members'],
        ['title' => 'Candidate news', 'audience' => 'candidate'],
        ['title' => 'Employer news', 'audience' => 'employer'],
        ['title' => 'Upcoming', 'starts_at' => now()->addDay()->format('Y-m-d\TH:i')],
        ['title' => 'Draft', 'enabled' => 0],
    ] as $changes) {
        $this->post(route('admin.announcements.store'), $changes + $this->message)->assertSessionHasNoErrors();
    }
    $this->actingAs($this->candidate);
    $this->getJson(route('announcements.panel'))->assertOk()->assertJsonPath('count', 2)
        ->assertSee('Candidate news')->assertDontSee('Employer news')->assertDontSee('Upcoming');
    $this->getJson(route('announcements.panel', ['selected' => Announcement::where('audience', 'employer')->value('id')]))->assertNotFound();
    $url = route('live.state', PortalChanged::channel($this->candidate));
    $this->getJson($url)->assertJsonPath('announcementCount', 2)->assertJsonPath('unread', 0);
    $this->patchJson(route('announcements.read-all'))->assertOk()->assertJsonPath('count', 0);
    $this->assertDatabaseCount('announcement_reads', 2);
    $this->getJson($url)->assertJsonPath('announcementCount', 0);
    $this->actingAs($this->employer)->getJson(route('announcements.panel'))->assertJsonPath('count', 2);
});
