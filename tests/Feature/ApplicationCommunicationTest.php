<?php

use App\Enums\LinkType;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Services\ListingEvents;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null,
        'link_type' => LinkType::OnSite,
    ]);
    $this->apply = route('candidate.submissions.create', $this->job);
    $this->data = ['version' => $this->job->applicationVersion($this->candidate), 'experience' => 'I have worked on diesel engines for five years.', 'consent' => '1', 'published_at' => $this->job->published_at->timestamp];
    $this->submit = function () {
        $this->actingAs($this->candidate)->post($this->apply, $this->data)->assertSessionHasNoErrors();
        $entry = ApplicationSubmission::sole();
        $this->update = route('employer.applicants.update', $entry);
        $this->reply = route('candidate.submissions.reply', $entry);
        $this->receipt = route('candidate.submissions.show', $entry);
        $this->invite = ['template' => 'video', 'status' => 'Submitted'];

        return $entry;
    };
});

test('Quick Apply sends one private branded receipt and one owner alert even on replay', function () {
    $entry = ($this->submit)();
    $this->post($this->apply, $this->data)->assertRedirect($this->receipt);
    Notification::assertNothingSent();
    foreach ([[$this->candidate, $this->receipt, 'Application submitted'], [$this->owner,
        route('employer.applicants.index', ['application' => $entry->id]), 'New Quick Apply submission']] as [$user, $url, $title]) {
        $notice = $user->inbox()->sole();
        (new DeliverNotice($notice->id))->handle();
        (new DeliverNotice($notice->id))->handle();
        $mail = Notification::sent($user, PortalNotice::class)->sole()->toMail($user);
        expect((string) $mail->render())->toContain('logo_white.png', $title, $url)
            ->not->toContain($this->candidate->email, $this->data['experience'], $this->company->name);
        $this->actingAs($user)->post(route('notifications.open', $notice))->assertRedirect($url);
    }
});

test('review is idempotent and preferences apply to both sides without hiding the receipt', function () {
    $this->owner->forceFill(['notification_preferences' => ['applicant_activity' => ['inbox' => false, 'mail' => false]]])->save();
    $this->candidate->forceFill(['notification_preferences' => ['application_updates' => ['mail' => false]]])->save();
    $entry = ($this->submit)();
    $this->actingAs($this->owner);
    for ($i = 0; $i < 2; $i++) {
        $this->patch(route('employer.applicants.review', $entry))->assertSessionHasNoErrors();
    }
    expect($this->candidate->inbox()->pluck('mail_status')->all())->toBe([null, null])
        ->and($this->owner->notifications()->count())->toBe(0);
    $this->actingAs($this->candidate)->get($this->receipt)->assertOk()->assertSee('Reviewed by employer');
});

test('the candidate can answer a template once without a profile or automatic appointment', function (string $reply) {
    $entry = ($this->submit)();
    $this->patch($this->reply, ['reply' => $reply])->assertSessionHasErrors('reply');
    $this->actingAs($this->owner)->post($this->update, $this->invite + ['message' => 'Untrusted text'])->assertSessionHasNoErrors();
    $this->post($this->update, $this->invite)->assertSessionHasErrors('status');
    $this->get(route('employer.applicants.index', ['status' => 'invited']))->assertSee($this->candidate->email);
    $invite = $this->candidate->inbox()->first();
    expect($invite->data['message'])->toContain('a video interview')->not->toContain('Untrusted text');
    expect($this->candidate->inbox()->count())->toBe(2);
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->patch($this->reply, ['reply' => $reply])->assertNotFound();
    $this->actingAs($this->candidate)->get($this->receipt)->assertOk()->assertSee('Video interview invitation')->assertSee('Decline invitation');
    $this->patch($this->reply, ['reply' => $reply])->assertRedirect($this->receipt)->assertSessionHasNoErrors();
    $this->patch($this->reply, ['reply' => 'declined'])->assertSessionHasErrors('reply');
    $this->get($this->receipt)->assertDontSee('Decline invitation');
    expect($entry->refresh()->interview_reply)->toBe($reply)->and($this->owner->inbox()->count())->toBe(2);
    $this->actingAs($this->owner)->get(route('employer.applicants.index', ['status' => $reply]))->assertSee($this->candidate->email);
    (new DeliverNotice($invite->id))->handle();
    expect($invite->refresh()->mail_status)->toBe('skipped');
    $this->assertDatabaseCount('interviews', 0);
    $this->assertDatabaseCount('contact_requests', 0);
})->with(['interested', 'declined']);

test('final decisions invalidate pending replies and stale employer forms', function () {
    $entry = ($this->submit)();
    $this->actingAs($this->owner)->post($this->update, ['template' => 'other', 'status' => 'Submitted'])->assertSessionHasErrors('template');
    $this->post($this->update, $this->invite)->assertSessionHasNoErrors();
    $this->post($this->update, ['template' => 'rejection', 'status' => 'Submitted'])->assertSessionHasErrors('status');
    $decision = ['template' => 'rejection', 'status' => $entry->refresh()->status()];
    $this->post($this->update, $decision)->assertSessionHasNoErrors();
    $this->post($this->update, $decision)->assertSessionHasErrors('status');
    $this->actingAs($this->candidate)->patch($this->reply, ['reply' => 'interested'])->assertSessionHasErrors('reply');
    $this->get($this->receipt)->assertSee('Not selected')->assertSee('other candidates')->assertDontSee('Decline invitation');
    $this->get(route('candidate.submissions.index'))->assertSee('Not selected');
    expect($this->candidate->inbox()->count())->toBe(3);
});

test('an assigned recruiter can review but cannot issue a decision and pipeline stages stay private', function () {
    $this->data['share_with_recruiter'] = 1;
    $entry = ($this->submit)();
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->actingAs($this->owner)->post(route('employer.applicants.pipeline', $entry),
        ['revision' => 0, 'assigned_to' => $recruiter->id, 'stage' => 'interested'])->assertSessionHasNoErrors();
    $this->actingAs($recruiter)->get(route('employer.applicants.index'))->assertSee($this->candidate->email)->assertDontSee('Message template');
    $this->post($this->update, $this->invite)->assertNotFound();
    expect($this->candidate->inbox()->count())->toBe(1);
    $this->patch(route('employer.applicants.review', $entry))->assertSessionHasNoErrors();
    expect($this->candidate->inbox()->first()->data['title'])->toBe('Application reviewed');
});

test('withdrawal revokes access and skips queued mail to both parties', function () {
    $entry = ($this->submit)();
    $new = $this->owner->inbox()->sole();
    $this->actingAs($this->owner)->post($this->update, $this->invite)->assertSessionHasNoErrors();
    $invitation = $this->candidate->inbox()->first();
    $this->actingAs($this->candidate)->patch(route('candidate.submissions.withdraw', $entry))->assertSessionHasNoErrors();
    $this->patch($this->reply, ['reply' => 'interested'])->assertNotFound();
    $this->actingAs($this->owner)->post($this->update, $this->invite)->assertNotFound();
    $this->post(route('notifications.open', $new))->assertRedirect(route('notifications.index'));
    foreach ([$new, $invitation] as $notice) {
        (new DeliverNotice($notice->id))->handle();
        expect($notice->refresh()->mail_status)->toBe('skipped');
    }
    expect($this->owner->inbox()->first()->data['title'])->toBe('Application withdrawn');
});

test('loss of company access or a block prevents replies and queued invitations', function (string $reason) {
    ($this->submit)();
    $this->actingAs($this->owner)->post($this->update, $this->invite)->assertSessionHasNoErrors();
    $invitation = $this->candidate->inbox()->first();
    if ($reason === 'block') {
        $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'tech', 'display_name' => 'Private']);
        ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'sender_id' => $this->owner->id, 'employer_id' => $this->company->id,
            'status' => 'blocked', 'introduction' => 'Earlier contact']);
    } else {
        $this->company->user()->associate(User::factory()->create()->assignRole('employer'))->save();
    }
    $this->actingAs($this->candidate)->patch($this->reply, ['reply' => 'interested'])->assertNotFound();
    (new DeliverNotice($invitation->id))->handle();
    expect($invitation->refresh()->mail_status)->toBe('skipped');
})->with(['block', 'transfer']);

test('application rates use ordered sessions on the same job and count actual submissions only once', function () {
    $this->actingAs($this->candidate);
    $this->get($this->job->publicUrl())->assertOk();
    $this->get($this->apply)->assertOk();
    $this->get($this->apply)->assertOk();
    $this->post($this->apply, [])->assertSessionHasErrors();
    expect(DB::table('listing_events')->where('event', 'apply_submit')->count())->toBe(0);
    $entry = ($this->submit)();
    $this->post($this->apply, $this->data);
    $this->patch(route('candidate.submissions.withdraw', $entry));
    expect(DB::table('listing_events')->where('event', 'apply_submit')->count())->toBe(1)
        ->and(DB::table('listing_events')->where('event', 'apply_start')->count())->toBe(1);

    $other = JobListing::factory()->for($this->company)->published()->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null,
    ]);
    $this->get($other->publicUrl())->assertOk();
    session()->forget('job_visitor');
    ListingEvents::record($this->job, 'apply_view', 'direct');
    ListingEvents::record($this->job, 'apply_start', 'direct');
    $this->actingAs($this->owner)->get(route('employer.analytics'))->assertOk()->assertSee('Application conversion')
        ->assertViewHas('applications', fn ($a) => $a->viewers === 2 && $a->starts === 2 && $a->received === 1
            && $a->conversion === '50%' && $a->completion === '50%');
    $this->get(route('employer.analytics', ['listing' => $other->id]))->assertDontSee('Application conversion');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get(route('employer.analytics'))
        ->assertViewHas('applications', fn ($a) => ! $a->received && $a->completion === '—' && $a->conversion === '—');
    $this->travel(9)->days();
    $this->actingAs($this->owner)->get(route('employer.analytics', ['days' => 7]))
        ->assertViewHas('applications', fn ($a) => ! $a->received && ! $a->starts && ! $a->viewers);
});
