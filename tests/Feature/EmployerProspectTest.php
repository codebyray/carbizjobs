<?php

use App\Enums\NoticeTopic;
use App\Jobs\DeliverNotice;
use App\Models\AdminAuditEvent;
use App\Models\EarlyAccessInvitation;
use App\Models\Employer;
use App\Models\EmployerProspect;
use App\Models\FoundingEmployer;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\EarlyAccessInvite;
use App\Notifications\PortalNotice;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->travelTo('2027-03-10 11:00 UTC');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->index = route('admin.prospects.index');
    $this->contact = ['name' => 'Summit Auto', 'email' => 'Pat@Example.Org', 'contact' => 'Pat', 'source' => 'March show'];
    $this->signup = ['name' => 'Pat', 'email' => 'pat@example.org', 'role' => 'employer',
        'password' => 'password', 'password_confirmation' => 'password'];
    $this->createProspect = function () {
        $this->actingAs($this->admin)->post($this->index, $this->contact)->assertSessionHasNoErrors();

        return EmployerProspect::sole();
    };
    $this->settings = function (array $changes) {
        $settings = PlatformSetting::findOrFail(1);
        $settings->options = $changes + $settings->options;
        $settings->save();
        request()->attributes->remove(PlatformSetting::class);
    };
});

test('the internal directory requires authorized staff and invitations require additional access', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    $row = ($this->createProspect)();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->index)->assertForbidden();
    $staff = User::factory()->create()->assignRole(Role::create(['name' => 'Outreach'])->givePermissionTo('admin.access', 'prospects.manage'));
    $this->actingAs($staff)->get($this->index)->assertOk()->assertSee('Summit Auto');
    $this->get(route('admin.prospects.show', $row))->assertOk()->assertDontSee('Send invitation');
    $this->post(route('admin.prospects.invite', $row), ['action' => 'send', 'program' => 'early'])->assertForbidden();
    $staff->givePermissionTo('users.view', 'users.update');
    $this->actingAs($staff->fresh())->post(route('admin.prospects.invite', $row), ['action' => 'send', 'program' => 'founding'])->assertForbidden();
    $staff->roles()->first()->revokePermissionTo('prospects.manage');
    $this->actingAs($staff->fresh())->get($this->index)->assertForbidden();
    $this->get(route('admin.prospects.show', $row))->assertForbidden();
    $this->post(route('admin.prospects.activity', $row))->assertForbidden();
    $this->patch(route('admin.prospects.follow-up', $row))->assertForbidden();
    Notification::assertNothingSent();
});

test('the directory normalizes and protects identities and supports stage owner and literal searches', function () {
    $row = ($this->createProspect)();
    expect($row->owner_id)->toBe($this->admin->id)->and($row->email)->toBe('pat@example.org');
    $this->post($this->index, ['email' => 'PAT@example.org'] + $this->contact)->assertSessionHasErrors('email');
    $this->post($this->index, ['email' => $this->admin->email] + $this->contact)->assertSessionHasErrors('email');
    $this->patch(route('admin.prospects.update', $row), ['name' => 'New Summit', 'stage' => 'interested',
        'email' => 'other@example.org', 'user_id' => $this->admin->id])->assertSessionHasNoErrors();
    expect($row->refresh()->email)->toBe('pat@example.org')->and($row->user_id)->toBeNull();
    $this->get($this->index.'?stage=interested&q=March&owner='.$this->admin->id)->assertOk()->assertSee('New Summit');
    $this->get($this->index.'?q=%25')->assertOk()->assertDontSee('New Summit');
    $this->get($this->index.'?stage=registered')->assertOk()->assertDontSee('New Summit');
    $this->patch(route('admin.prospects.update', $row), ['stage' => 'registered'] + $this->contact)->assertSessionHasErrors('stage');
    Notification::assertNothingSent();
});

test('notes are encrypted, safely rendered and excluded from contact totals and the audit log', function () {
    $row = ($this->createProspect)();
    $activity = route('admin.prospects.activity', $row);
    $note = 'Private information <script>unsafe</script>';
    $this->post($activity, ['kind' => 'note', 'body' => $note])->assertSessionHasNoErrors();
    expect($row->refresh()->last_contact_at)->toBeNull()
        ->and($row->activities()->latest('id')->first()->body)->toBe($note)
        ->and(DB::table('prospect_activities')->where('kind', 'note')->value('body'))->not->toContain('Private information');
    $this->get(route('admin.prospects.show', $row))->assertOk()->assertSee($note)->assertDontSee($note, false);
    $audit = AdminAuditEvent::where('action', 'prospect-contact')->sole();
    $this->get(route('admin.audit.show', $audit))->assertOk()->assertSee('Summit Auto')->assertDontSee('Private information');
    $this->post($activity, ['kind' => 'registered', 'body' => 'fake'])->assertSessionHasErrors('kind');
    $this->post($activity, ['kind' => 'call', 'body' => 'Schedule a meeting'])->assertSessionHasNoErrors();
    expect($row->refresh()->stage)->toBe('contacted')->and($row->last_contact_at)->not->toBeNull();
    Notification::assertNothingSent();
});

test('the hourly task deduplicates reminders and suppresses stale messages after reassignment and closure', function () {
    $row = ($this->createProspect)();
    $url = route('admin.prospects.follow-up', $row);
    $other = User::factory()->create()->assignRole('admin');
    $guest = User::factory()->create()->assignRole('candidate');
    $day = today()->toDateString();
    $this->patch($url, ['owner_id' => $guest->id, 'follow_up_on' => $day])->assertSessionHasErrors('owner_id');
    $this->patch($url, ['owner_id' => $this->admin->id, 'follow_up_on' => $day])->assertSessionHasNoErrors();
    $this->get($this->index.'?when=due')->assertSee('Summit Auto');
    $this->artisan('notifications:remind --dry-run')->assertSuccessful();
    expect($this->admin->inbox()->count())->toBe(0);
    $this->artisan('notifications:remind')->assertSuccessful();
    $this->artisan('notifications:remind')->assertSuccessful();
    $notice = $this->admin->inbox()->sole();
    $message = new PortalNotice(NoticeTopic::Prospects, $notice->data);
    expect($message->isActionable($this->admin))->toBeTrue()
        ->and(json_encode($notice->data))->not->toContain('pat@example.org', 'Summit Auto');
    $this->patch($url, ['owner_id' => $other->id, 'follow_up_on' => $day])->assertSessionHasNoErrors();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->artisan('notifications:remind')->assertSuccessful();
    $second = $other->inbox()->sole();
    $this->patch(route('admin.prospects.update', $row), ['stage' => 'closed'] + $this->contact)->assertSessionHasNoErrors();
    expect($row->refresh()->follow_up_on)->toBeNull()
        ->and((new PortalNotice(NoticeTopic::Prospects, $second->data))->isActionable($other))->toBeFalse();
    $this->patch($url, ['owner_id' => $other->id, 'follow_up_on' => $day])->assertSessionHasErrors('stage');
    $this->post(route('admin.prospects.invite', $row), ['action' => 'send', 'program' => 'early'])->assertSessionHasErrors('stage');
});

test('the employer waitlist links to the directory without exposing candidates or sending automatically', function () {
    $waitlist = EarlyAccessInvitation::create(['email' => 'pat@example.org', 'role' => 'employer']);
    $candidate = EarlyAccessInvitation::create(['email' => 'candidate@example.org', 'role' => 'candidate']);
    $url = route('admin.prospects.index', ['waitlist' => $waitlist->id]);
    $directory = route('admin.early-access.index');
    $this->actingAs($this->admin)->get($directory)->assertOk()->assertSee($url);
    $this->get($url)->assertOk()->assertSee('value="pat@example.org"', false)->assertSee('Employer waitlist');
    $this->get($this->index.'?waitlist='.$candidate->id)->assertNotFound();
    $row = ($this->createProspect)();
    $this->get($directory)->assertSee(route('admin.prospects.show', $row))->assertDontSee($url);
    Notification::assertNothingSent();
    $this->patch(route('admin.early-access.update', [$waitlist, 'approve']))->assertSessionHasNoErrors();
    expect($row->refresh()->stage)->toBe('contacted')->and($row->activities()->where('kind', 'invite')->count())->toBe(1);
    $this->get($url)->assertNotFound();
    $this->admin->roles()->first()->revokePermissionTo('users.update');
    $this->actingAs($this->admin->fresh())->get($url)->assertForbidden();
});

test('scheduled follow-ups can be cleared or rescheduled without duplicating the same reminder', function () {
    $row = ($this->createProspect)();
    $url = route('admin.prospects.follow-up', $row);
    $data = ['owner_id' => $this->admin->id, 'follow_up_on' => today()->addDay()->toDateString()];
    $this->patch($url, $data)->assertSessionHasNoErrors();
    expect(EmployerProspect::remind(false))->toBe(0);
    $this->get($this->index.'?when=upcoming')->assertSee('Summit Auto');
    $this->travel(1)->day();
    expect(EmployerProspect::remind(false))->toBe(1);
    $this->patch($url, $data)->assertSessionHasNoErrors();
    expect(EmployerProspect::remind(false))->toBe(0);
    $this->patch($url, ['follow_up_on' => null] + $data)->assertSessionHasNoErrors();
    $this->get($this->index.'?when=unscheduled')->assertSee('Summit Auto');
    $this->patch($url, $data)->assertSessionHasNoErrors();
    expect(EmployerProspect::remind(false))->toBe(1);
});

test('founding invitations approve only pending employer requests and preserve program approvals', function () {
    $row = ($this->createProspect)();
    ($this->settings)(['employer_invite_only' => true]);
    $waitlist = EarlyAccessInvitation::create(['email' => $row->email, 'role' => 'employer']);
    $other = EarlyAccessInvitation::create(['email' => $row->email, 'role' => 'candidate']);
    $this->get(route('admin.prospects.show', $row))->assertOk()->assertSee('Approve & invite');
    $url = route('admin.prospects.invite', $row);
    $this->post($url, ['program' => 'founding', 'action' => 'send'])->assertSessionHasErrors('action');
    $this->post($url, ['program' => 'founding', 'action' => 'approve'])->assertSessionHasNoErrors();
    $this->post($url, ['program' => 'early', 'action' => 'approve'])->assertSessionHasErrors('action');
    Notification::assertSentOnDemandOnce(EarlyAccessInvite::class);
    $mail = Notification::sent(new AnonymousNotifiable, EarlyAccessInvite::class)->sole()->toMail(new AnonymousNotifiable);
    expect((string) $mail->render())->toContain('Founding Employer program', '90 days of Pro', 'does not reserve')
        ->and($other->refresh()->status)->toBe('pending')->and($waitlist->refresh()->status)->toBe('invited');
    auth()->logout();
    $this->get($mail->actionUrl)->assertRedirect();
    $this->post(route('register.store'), $this->signup + ['invitation' => $waitlist->id])->assertSessionHasNoErrors();
    expect($row->refresh()->stage)->toBe('registered')->and($row->user_id)->toBe(auth()->id())
        ->and(FoundingEmployer::count())->toBe(0)->and($waitlist->refresh()->uses)->toBe(1);
    $company = Employer::factory()->active()->for(auth()->user())->create();
    auth()->logout();
    $this->flushSession();
    $this->actingAs($this->admin)->get(route('admin.prospects.show', $row))->assertOk()
        ->assertSee(route('admin.founding.index', ['company' => $company->id]))->assertDontSee('Send invitation');
    $this->patch(route('admin.prospects.update', $row), ['stage' => 'new'] + $this->contact)->assertSessionHasErrors('stage');
});

test('invitation controls respect registration and founding settings and never silently replace a link', function () {
    $row = ($this->createProspect)();
    $url = route('admin.prospects.invite', $row);
    ($this->settings)(['employer_registration' => false]);
    $this->post($url, ['program' => 'early', 'action' => 'send'])->assertSessionHasErrors('role');
    ($this->settings)(['employer_registration' => true, 'founding_applications' => false]);
    $this->post($url, ['program' => 'founding', 'action' => 'send'])->assertSessionHasErrors('program');
    Notification::assertNothingSent();
    $this->post($url, ['program' => 'early', 'action' => 'send', 'email' => 'wrong@example.org'])->assertSessionHasNoErrors();
    $entry = EarlyAccessInvitation::sole();
    $original = $entry->token_hash;
    expect($entry->email)->toBe($row->email)->and($entry->role)->toBe('employer');
    $this->post($url, ['program' => 'early', 'action' => 'send'])->assertSessionHasErrors('action');
    expect($entry->refresh()->token_hash)->toBe($original);
    Notification::assertSentOnDemandOnce(EarlyAccessInvite::class);
});

test('only matching employer registrations convert and retire a follow-up', function (string $role, bool $registered) {
    $row = ($this->createProspect)();
    $row->update(['follow_up_on' => today()->toDateString()]);
    $other = EmployerProspect::create(['name' => 'Other', 'email' => 'other@example.org']);
    auth()->logout();
    $this->post(route('register.store'), ['role' => $role, 'prospect_id' => $other->id] + $this->signup)->assertSessionHasNoErrors();
    expect($row->refresh()->registered_at !== null)->toBe($registered)
        ->and($row->follow_up_on === null)->toBe($registered)
        ->and($other->refresh()->registered_at)->toBeNull();
})->with([['employer', true], ['candidate', false]]);
