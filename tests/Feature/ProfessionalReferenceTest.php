<?php

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\ProfessionalReference;
use App\Models\ProfessionalReferenceShare;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Notifications\ReferenceLink;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'display_name' => 'Sam Park', 'handle' => 'sam-park',
        'headline' => 'Diesel technician', 'intro' => 'Service and repairs', 'visibility' => 'public']);
    $this->connect = function () {
        $user = User::factory()->create()->assignRole('employer');
        $company = Employer::factory()->active()->for($user)->create();

        return ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'employer_id' => $company->id,
            'sender_id' => $user->id, 'status' => 'accepted', 'introduction' => 'We are hiring for a new role.']);
    };
    $this->contact = ($this->connect)();
    $this->library = route('candidate.references.index');
    $this->shared = route('employer.references.index');
    $this->email = 'manager@example.com';
    $this->input = ['email' => $this->email, 'permission' => 1];
    $this->answer = ['action' => 'submit', 'name' => 'Alex Supervisor', 'title' => 'Service director', 'company' => 'West Garage', 'relationship' => 'supervisor',
        'body' => 'Sam independently maintained our diesel fleet for two years.', 'consent' => 1];
    $this->mail = fn () => Notification::sent(new AnonymousNotifiable, ReferenceLink::class)->last();
    $this->invite = function () {
        $this->actingAs($this->candidate)->post($this->library, $this->input)->assertSessionHasNoErrors()->assertRedirect($this->library);
        $this->record = ProfessionalReference::sole();
        $this->manage = $this->library.'/'.$this->record->id;
        $this->page = route('reference.show', $this->record);
        $this->link = ($this->mail)()->toMail(new AnonymousNotifiable)->actionUrl;
        auth()->logout();
    };
    $this->receive = function () {
        ($this->invite)();
        $this->get($this->link)->assertRedirect($this->page);
        $this->post($this->page, $this->answer)->assertSessionHasNoErrors()->assertRedirect(route('reference.done'));
        $this->record->refresh();
    };
    $this->grant = ['action' => 'share', 'state' => 'received', 'contact' => $this->contact->id];
    $this->share = function () {
        ($this->receive)();
        $this->actingAs($this->candidate)->patch($this->manage, $this->grant)->assertSessionHasNoErrors()->assertRedirect($this->library);

        return ProfessionalReferenceShare::sole();
    };
});

test('a verified candidate invites a writer and consent is required before saving a private immutable statement', function () {
    $this->actingAs($this->candidate)->get($this->library)->assertOk()->assertSee('Request a reference');
    $this->post($this->library, ['email' => $this->email])->assertSessionHasErrors('permission');
    $this->post($this->library, ['email' => $this->candidate->email] + $this->input)->assertSessionHasErrors('email');
    Notification::assertNothingSent();
    ($this->invite)();
    $invitation = ($this->mail)();
    expect((string) $invitation->toMail(new AnonymousNotifiable)->render())->toContain('Sam Park', 'Review request');
    expect($this->record->getRawOriginal('email'))->not->toContain($this->email);
    $this->post($this->page, $this->answer)->assertNotFound();
    $this->get($this->link)->assertRedirect($this->page)->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($this->page)->assertOk()->assertSee('Sam Park')->assertDontSee($this->email)->assertDontSee(basename($this->link))
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->post($this->page, ['consent' => 0] + $this->answer)->assertSessionHasErrors('consent');
    $this->post($this->page, ['body' => $this->answer['body'].' Call manager@example.com'] + $this->answer)->assertSessionHasErrors('body');
    $this->post($this->page, $this->answer)->assertRedirect(route('reference.done'));
    $this->get(route('reference.done'))->assertOk()->assertSee('Thank you');
    $this->get($this->link)->assertRedirect(route('reference.done'));
    $this->post($this->page, $this->answer)->assertNotFound();
    expect($invitation->shouldSend(new AnonymousNotifiable, 'mail'))->toBeFalse()
        ->and($this->record->refresh()->getRawOriginal('statement'))->not->toContain('diesel fleet')
        ->and($this->record->consented_at)->not->toBeNull();
    $this->actingAs($this->candidate)->get($this->library)->assertOk()->assertSee('diesel fleet')->assertSee('Private · Only you')
        ->assertDontSee(basename($this->link));
    $this->patch($this->manage, ['action' => 'edit', 'state' => 'received'] + $this->answer)->assertSessionHasErrors('action');
    $this->actingAs($this->contact->sender)->get($this->shared)->assertOk()->assertDontSee('diesel fleet');
    expect(json_encode($this->candidate->inbox()->sole()->data))->not->toContain('diesel fleet', $this->email);
});

test('only the chosen connection sees a reference and neither a shared profile nor another connection exposes it', function () {
    $other = ($this->connect)();
    $share = ($this->share)();
    $this->get($this->library)->assertOk()->assertSee('Revoke access');
    $this->patch($this->manage, $this->grant)->assertSessionHasErrors('contact');
    $this->get($this->shared)->assertForbidden();
    $this->actingAs($other->sender)->get($this->shared)->assertOk()->assertDontSee('Alex Supervisor');
    $owner = $this->contact->sender;
    $this->actingAs($owner)->get($this->shared)->assertOk()->assertSee('diesel fleet')->assertSee('Alex Supervisor')->assertDontSee($this->email);
    $this->get($this->profile->url())->assertDontSee('diesel fleet');
    auth()->logout();
    $this->get($this->profile->url())->assertDontSee('diesel fleet');
    $notice = new PortalNotice(NoticeTopic::References, $owner->inbox()->sole()->data);
    expect($notice->isActionable($owner, true))->toBeTrue()->and($notice->isActionable($other->sender))->toBeFalse();
    $this->actingAs($this->candidate)->patch($this->manage, ['action' => 'revoke', 'state' => 'received', 'share' => $share->id])->assertRedirect($this->library);
    $this->actingAs($owner)->get($this->shared)->assertDontSee('diesel fleet');
    expect($notice->isActionable($owner, true))->toBeFalse();
});

test('a withdrawal link can erase the statement but cannot rewrite it', function () {
    ($this->share)();
    $mail = ($this->mail)()->toMail(new AnonymousNotifiable);
    expect((string) $mail->render())->toContain('Manage consent');
    auth()->logout();
    $this->get($mail->actionUrl)->assertRedirect($this->page);
    $this->get($this->page)->assertSee('Withdraw reference')->assertDontSee('diesel fleet');
    $this->post($this->page, $this->answer)->assertSessionHasErrors('action');
    $this->post($this->page, ['action' => 'withdraw'])->assertRedirect(route('reference.done'));
    $this->get($mail->actionUrl)->assertRedirect(route('reference.done'));
    expect($this->record->refresh()->status)->toBe('withdrawn')->and($this->record->statement)->toBeNull()
        ->and(ProfessionalReferenceShare::count())->toBe(0);
});

test('resends rotate the token and a decline invalidates all sessions', function () {
    ($this->invite)();
    $this->get($this->link)->assertRedirect($this->page);
    $resend = ['action' => 'resend', 'state' => 'pending'];
    $this->actingAs($this->candidate)->patch($this->manage, $resend)->assertSessionHasErrors('email');
    $this->post($this->library, $this->input)->assertSessionHasErrors('email');
    $this->travel(3)->days();
    $this->patch($this->manage, $resend)->assertRedirect($this->library);
    auth()->logout();
    $this->get($this->link)->assertRedirect(route('reference.done'));
    $this->post($this->page, $this->answer)->assertNotFound();
    $this->get(($this->mail)()->toMail(new AnonymousNotifiable)->actionUrl)->assertRedirect($this->page);
    $this->post($this->page, ['action' => 'decline'])->assertRedirect(route('reference.done'));
    expect($this->record->refresh()->status)->toBe('declined');
    $this->actingAs($this->candidate)->patch($this->manage, ['action' => 'resend', 'state' => 'declined'])->assertNotFound();
});

test('expired invitations and cancelled requests cannot be opened or delivered', function () {
    ($this->invite)();
    $this->travel(15)->days();
    $this->get($this->link)->assertRedirect(route('reference.done'));
    $this->actingAs($this->candidate)->get($this->library)->assertSee('Expired');
    $this->patch($this->manage, ['action' => 'resend', 'state' => 'expired'])->assertRedirect($this->library);
    $new = ($this->mail)();
    $this->patch($this->manage, ['action' => 'remove', 'state' => 'pending'])->assertRedirect($this->library);
    expect($new->shouldSend(new AnonymousNotifiable, 'mail'))->toBeFalse()->and($this->record->refresh()->email)->toBeNull();
});

test('privacy, approval, expiration and contact restrictions gate every employer read', function () {
    ($this->share)();
    $owner = $this->contact->sender;
    $this->contact->company->forceFill(['status' => EmployerStatus::Suspended])->save();
    $this->actingAs($owner)->get($this->shared)->assertDontSee('diesel fleet');
    $this->contact->company->forceFill(['status' => EmployerStatus::Active])->save();
    $this->get($this->shared)->assertSee('diesel fleet');
    $this->travel(31)->days();
    $this->get($this->shared)->assertDontSee('diesel fleet');
    $this->actingAs($this->candidate)->patch($this->manage, $this->grant)->assertRedirect($this->library);
    $this->patch(route('candidate.profile.visibility'), ['revision' => 1, 'visibility' => 'private'])->assertRedirect();
    expect(ProfessionalReferenceShare::count())->toBe(0);
    $this->patch($this->manage, $this->grant)->assertNotFound();
    $this->patch(route('candidate.profile.visibility'), ['revision' => 2, 'visibility' => 'public'])->assertRedirect();
    $this->patch($this->manage, $this->grant)->assertRedirect($this->library);
    $this->patch(route('candidate.contacts.respond', $this->contact), ['action' => 'block'])->assertRedirect();
    expect(ProfessionalReferenceShare::count())->toBe(0);
    $this->patch($this->manage, $this->grant)->assertNotFound();
});

test('a blocked employer cannot receive an invitation and a private profile cannot share', function () {
    $this->actingAs($this->candidate)->patch(route('candidate.contacts.respond', $this->contact), ['action' => 'block'])->assertRedirect();
    $this->post($this->library, ['email' => $this->contact->sender->email] + $this->input)->assertSessionHasErrors('email');
    Notification::assertNothingSent();
    $this->profile->forceFill(['visibility' => 'private'])->save();
    ($this->receive)();
    $this->actingAs($this->candidate)->get($this->library)->assertSee('diesel fleet')->assertDontSee('Share reference');
    $this->patch($this->manage, $this->grant)->assertNotFound();
});

test('another candidate’s connection cannot be selected even when it belongs to the same company', function () {
    ($this->receive)();
    $profile = CandidateProfile::forceCreate(['user_id' => User::factory()->create()->assignRole('candidate')->id,
        'display_name' => 'Another candidate', 'handle' => 'other-person', 'visibility' => 'public']);
    $thread = $this->contact->replicate();
    $thread->candidate_profile_id = $profile->id;
    $thread->save();
    $this->actingAs($this->candidate)->patch($this->manage, ['contact' => $thread->id] + $this->grant)->assertNotFound();
    expect(ProfessionalReferenceShare::count())->toBe(0);
});

test('other accounts cannot manage a reference and deletion cascades to all grants', function () {
    ($this->share)();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->patch($this->manage, ['action' => 'remove', 'state' => 'received'])->assertNotFound();
    $this->actingAs($this->contact->sender)->patch($this->manage, $this->grant)->assertForbidden();
    $this->candidate->delete();
    expect(ProfessionalReference::count())->toBe(0)->and(ProfessionalReferenceShare::count())->toBe(0);
});
