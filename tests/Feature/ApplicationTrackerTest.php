<?php

use App\Enums\ApplicationStatus;
use App\Enums\ListingStatus;
use App\Jobs\DeliverNotice;
use App\Models\ExternalJob;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Notifications\PortalNotice;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo('2026-12-21 13:00:00');
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->job = JobListing::factory()->published()->create(['title' => 'Fleet service advisor']);
    $this->index = route('candidate.applications.index');
    $this->track = route('candidate.applications.track', ['direct', $this->job->id]);
    $this->bookmark = route('candidate.bookmark', ['direct', $this->job->id]);
    $this->fields = ['status' => 'applied', 'notes' => 'Ask Mia about shifts', 'label' => 'My weekend role', 'follow_up_on' => '2026-12-21'];
    $this->add = function () {
        $this->actingAs($this->candidate)->post($this->track, $this->fields)->assertRedirect($this->index)->assertSessionHasNoErrors();

        return $this->candidate->applications()->sole();
    };
    Notification::fake();
});

test('bookmark tracking is idempotent and only an explicit status change confirms an external application', function () {
    $this->actingAs($this->candidate);
    $this->get($this->index)->assertOk()->assertSee('Start tracking a job');
    $this->get($this->job->publicUrl())->assertOk()->assertSee($this->track);
    $this->get($this->track)->assertOk()->assertSee('Add to tracker');
    $this->get(route('jobs.out', ['direct', $this->job->id]))->assertRedirect($this->job->apply_url);
    $this->assertDatabaseCount('job_applications', 0);
    $this->put($this->bookmark)->assertRedirect();
    $this->put($this->bookmark)->assertRedirect();
    $item = $this->candidate->applications()->sole();
    expect($item->status)->toBe(ApplicationStatus::Saved)->and($item->applied_on)->toBeNull();
    $this->get(route('candidate.saved'))->assertSee($this->track);
    $edit = route('candidate.applications.edit', $item);
    $this->get($this->track)->assertRedirect($edit);
    $this->get($this->index)->assertOk()->assertSee($this->job->title)->assertSee($edit);
    $this->get($edit)->assertOk()->assertSee('Private notes');
    $this->patch($edit, $this->fields)->assertRedirect($this->index);
    $this->delete($this->bookmark);
    expect($item->refresh()->status)->toBe(ApplicationStatus::Applied)
        ->and($item->applied_on->toDateString())->toBe('2026-12-21')
        ->and($item->saved_job_id)->toBeNull()->and($item->notes)->toBe($this->fields['notes']);
    $this->put($this->bookmark);
    expect($this->candidate->applications()->sole()->status)->toBe(ApplicationStatus::Applied);
    $this->delete($edit)->assertRedirect($this->index);
    $this->assertDatabaseCount('job_applications', 0);
    $this->assertDatabaseCount('saved_jobs', 1);
    $this->assertDatabaseCount('job_clicks', 1);
});

test('unsaving an untouched bookmark removes the automatic tracker entry', function () {
    $this->actingAs($this->candidate)->put($this->bookmark);
    $this->assertDatabaseCount('job_applications', 1);
    $this->delete($this->bookmark);
    $this->assertDatabaseCount('job_applications', 0);
});

test('private entries and edits are owner scoped with encrypted notes and labels', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    $item = ($this->add)();
    $edit = route('candidate.applications.edit', $item);
    $raw = DB::table('job_applications')->first();
    expect($raw->notes)->not->toContain($this->fields['notes']);
    expect($raw->label)->not->toContain($this->fields['label']);
    $this->post($this->track, ['status' => 'offer'])->assertRedirect($edit);
    expect($item->refresh()->status)->toBe(ApplicationStatus::Applied);
    $this->get($edit)->assertSee($this->fields['notes']);
    $this->get($this->job->publicUrl())->assertDontSee($this->fields['notes'])->assertDontSee($this->fields['label']);
    foreach (['employer', 'admin'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role));
        $this->get($this->index)->assertForbidden();
        $this->get($edit)->assertForbidden();
        $this->post($this->track, $this->fields)->assertForbidden();
        $this->patch($edit, ['status' => 'offer'])->assertForbidden();
        $this->delete($edit)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->get($this->index)->assertRedirect(route('verification.notice'));
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $this->get($this->index)->assertDontSee($this->fields['label']);
    $this->get($edit)->assertNotFound();
    $this->patch($edit, ['status' => 'offer'])->assertNotFound();
    $this->delete($edit)->assertNotFound();
    $this->post($this->track, ['status' => 'saved', 'user_id' => $this->candidate->id])->assertRedirect($this->index);
    expect($this->candidate->applications()->sole()->status)->toBe(ApplicationStatus::Applied);
    $this->candidate->delete();
    $this->assertDatabaseCount('job_applications', 1);
});

test('application statuses, dates, reminder filters and dashboard links stay in sync', function () {
    $entry = ($this->add)();
    $edit = route('candidate.applications.edit', $entry);
    $this->get(route('dashboard'))->assertOk()->assertSee('Application follow-ups')->assertSee($edit)->assertDontSee($entry->notes);
    $this->get($this->index.'?status=saved')->assertDontSee($entry->label);
    $this->get($this->index.'?reminders=1')->assertSee($entry->label)->assertSee('Today');
    foreach (['interviewing', 'offer', 'hired', 'rejected', 'archived'] as $status) {
        $this->patch($edit, ['status' => $status, 'applied_on' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->get($this->index.'?status='.$status)->assertSee($entry->label);
        expect($entry->refresh()->status->value)->toBe($status);
    }
    expect($entry->follow_up_on)->toBeNull()->and($entry->applied_on->toDateString())->toBe('2026-12-20');
    $this->get($this->index)->assertDontSee($entry->label);
    $this->get(route('dashboard'))->assertDontSee('Application follow-ups');
    $this->patch($edit, ['status' => 'saved'])->assertRedirect($this->index);
    expect($entry->refresh()->applied_on)->toBeNull();
    $this->patch($edit, ['status' => 'unknown', 'notes' => str_repeat('n', 5001), 'label' => str_repeat('x', 151),
        'applied_on' => '2026-12-22', 'follow_up_on' => '2026-12-20'])
        ->assertSessionHasErrors(['status', 'notes', 'label', 'applied_on', 'follow_up_on']);
});

test('unavailable direct listings never disclose an employer and edits survive listing deletion', function () {
    $this->job->update(['is_confidential' => true]);
    $item = ($this->add)();
    $edit = route('candidate.applications.edit', $item);
    $this->get($this->index)->assertSee('Confidential')->assertDontSee($this->job->employer->name);
    $this->get($edit)->assertSee('Confidential')->assertDontSee($this->job->employer->name);
    $this->job->forceFill(['status' => ListingStatus::Draft])->save();
    $this->get($this->track)->assertNotFound();
    $this->post($this->track, $this->fields)->assertNotFound();
    $this->get($edit)->assertSee('no longer on the board')->assertDontSee($this->job->title)->assertDontSee($this->job->publicUrl());
    $this->job->forceDelete();
    $this->patch($edit, ['status' => 'interviewing'])->assertRedirect();
    expect($item->refresh()->job_listing_id)->toBeNull()->and($item->notes)->toBe($this->fields['notes']);
});

test('stored partner jobs use their own tracking record and respect provider visibility and cleanup', function () {
    ($this->add)();
    $source = JobSource::factory()->create(['is_enabled' => true]);
    $partner = ExternalJob::factory()->for($source, 'source')->create(['title' => 'Parts specialist']);
    $track = route('candidate.applications.track', ['partner', $partner->id]);
    $this->get($track)->assertOk()->assertSee($partner->title);
    $this->post($track, ['status' => 'interviewing', 'notes' => 'Call Thursday'])->assertRedirect($this->index);
    $this->assertDatabaseCount('job_applications', 2);
    $this->get($this->index)->assertSee($partner->title);
    $source->forceFill(['is_enabled' => false])->save();
    $this->get($this->index)->assertSee('Listing unavailable')->assertDontSee($partner->title);
    $this->post($track, $this->fields)->assertNotFound();
    $partner->delete();
    expect(JobApplication::where('notes', '!=', '')->whereNull('job_listing_id')->sole()->notes)->toBe('Call Thursday');
});

test('follow-ups run once at nine Eastern and only notify the candidate without exposing private text', function () {
    $item = ($this->add)();
    $this->artisan('notifications:remind')->assertSuccessful();
    expect($item->refresh()->reminded_at)->toBeNull();
    $this->travel(1)->hour();
    $this->artisan('notifications:remind --dry-run')->expectsOutputToContain('1 eligible')->assertSuccessful();
    $this->assertDatabaseCount('notifications', 0);
    $this->artisan('notifications:remind')->expectsOutputToContain('1 new')->assertSuccessful();
    $this->artisan('notifications:remind')->expectsOutputToContain('0 new')->assertSuccessful();
    $notice = $this->candidate->inbox()->sole();
    expect($notice->topic)->toBe('application_follow_up')->and($notice->mail_status)->toBe('pending');
    $this->post(route('notifications.open', $notice->id))->assertRedirect(route('candidate.applications.edit', ['id' => $item->id, 'date' => '2026-12-21']));
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->candidate, PortalNotice::class, function ($mail) {
        $html = (string) $mail->toMail($this->candidate)->render();
        expect($html)->toContain('Application follow-up', 'View details')->not->toContain($this->fields['notes'], $this->fields['label']);

        return true;
    });
    Notification::assertCount(1);
});

test('rescheduling, clearing, archiving or deleting suppresses a pending follow-up', function (string $action) {
    $item = ($this->add)();
    $this->travel(2)->hours();
    $this->artisan('notifications:remind')->assertSuccessful();
    $notice = $this->candidate->inbox()->sole();
    $edit = route('candidate.applications.edit', $item);
    if ($action === 'delete') {
        $this->delete($edit)->assertRedirect();
    } else {
        $this->patch($edit, ['status' => $action === 'archive' ? 'archived' : 'applied',
            'follow_up_on' => $action === 'reschedule' ? '2026-12-22' : null])->assertSessionHasNoErrors();
    }
    (new DeliverNotice($notice->id))->handle();
    Notification::assertNothingSent();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->post(route('notifications.open', $notice->id))->assertRedirect(route('notifications.index'));
    $this->travel(1)->day();
    $this->artisan('notifications:remind')->assertSuccessful();
    expect($this->candidate->inbox()->count())->toBe($action === 'reschedule' ? 2 : 1);
})->with(['reschedule', 'clear', 'archive', 'delete']);

test('follow-up delivery honors notification choices and rechecks account access', function () {
    $item = ($this->add)();
    $this->put(route('notifications.save'), ['channels' => ['application_follow_up' => ['inbox' => 1]]])->assertSessionHasNoErrors();
    $this->travel(2)->hours();
    $this->artisan('notifications:remind')->assertSuccessful();
    expect($this->candidate->inbox()->sole()->mail_status)->toBeNull();
    $this->patch(route('candidate.applications.update', $item), ['status' => 'applied', 'follow_up_on' => '2026-12-22']);
    $this->candidate->removeRole('candidate');
    $this->travel(1)->day();
    $this->artisan('notifications:remind')->expectsOutputToContain('0 new')->assertSuccessful();
    $this->assertDatabaseCount('notifications', 1);
});
