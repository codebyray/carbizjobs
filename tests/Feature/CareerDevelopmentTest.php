<?php

use App\Enums\NoticeTopic;
use App\Jobs\DeliverNotice;
use App\Models\CandidateCertification;
use App\Models\CareerGoal;
use App\Models\JobListing;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Notifications\PortalNotice;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->travelTo(CarbonImmutable::parse('2027-01-01 14:00 UTC'));
    $this->owner = User::factory()->create()->assignRole('candidate');
    $this->other = User::factory()->create()->assignRole('candidate');
    $this->url = route('candidate.development.index');
    $this->goals = route('candidate.development.goals.store');
    $this->training = route('candidate.development.training.store');
    $this->goal = ['title' => 'My private career goal', 'role' => 'automotive-technician',
        'milestones' => "Private workshop\nLearn diagnostics", 'target_on' => '2027-06-01'];
    $this->course = ['title' => 'Private orientation', 'provider' => 'Secret shop', 'hours' => '2.75', 'completed_on' => '2026-12-31'];
});

test('personal plans require verified candidate access and cannot be viewed or modified by other members', function () {
    $this->get($this->url)->assertRedirect();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->get($this->url)->assertRedirect();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->url)->assertForbidden();
    $this->post($this->goals, $this->goal)->assertForbidden();
    $this->actingAs($this->owner)->post($this->goals, $this->goal)->assertSessionHasNoErrors();
    $this->post($this->training, $this->course)->assertSessionHasNoErrors();
    $goal = CareerGoal::sole();
    $course = TrainingRecord::sole();
    expect($goal->getRawOriginal('title'))->not->toContain('My private')
        ->and($goal->getRawOriginal('milestones'))->not->toContain('Private workshop')
        ->and($course->getRawOriginal('provider'))->not->toContain('Secret shop');
    $this->get(route('dashboard'))->assertOk()->assertSee('My private career goal')->assertSee('View my plan');
    $this->get($this->url)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('Private workshop')->assertSee('Secret shop');
    $this->actingAs($this->other)->get($this->url)->assertOk()->assertDontSee('Private workshop')->assertDontSee('Secret shop');
    $this->put($this->goals.'/'.$goal->id, $this->goal + ['revision' => 1])->assertNotFound();
    $this->patch($this->goals.'/'.$goal->id.'/toggle/0', ['revision' => 1])->assertNotFound();
    $this->delete($this->goals.'/'.$goal->id, ['revision' => 1])->assertNotFound();
    $this->put($this->training.'/'.$course->id, $this->course + ['revision' => 1])->assertNotFound();
    $this->delete($this->training.'/'.$course->id, ['revision' => 1])->assertNotFound();
    $this->owner->delete();
    $this->assertDatabaseCount('career_goals', 0);
    $this->assertDatabaseCount('training_records', 0);
});

test('goals enforce distinct milestones, current revisions, explicit completion and reopening', function () {
    $this->actingAs($this->owner);
    $this->post($this->goals, ['milestones' => "Step 1\n step  1 "] + $this->goal)->assertSessionHasErrors('milestones.0');
    $this->post($this->goals, ['milestones' => implode("\n", range(1, 13))] + $this->goal)->assertSessionHasErrors('milestones');
    $this->post($this->goals, ['role' => 'invalid'] + $this->goal)->assertSessionHasErrors('role');
    $this->post($this->goals, $this->goal)->assertSessionHasNoErrors();
    $goal = CareerGoal::sole();
    $url = $this->goals.'/'.$goal->id;
    $this->patch($url.'/toggle', ['revision' => 1])->assertSessionHasErrors('goal');
    $this->patch($url.'/toggle/2', ['revision' => 1])->assertNotFound();
    $this->patch($url.'/toggle/0', ['revision' => 1])->assertSessionHasNoErrors();
    $this->put($url, $this->goal + ['revision' => 1])->assertSessionHasErrors('revision');
    $this->patch($url.'/toggle/0', ['revision' => 1])->assertSessionHasErrors('revision');
    $this->put($url, ['revision' => 2, 'milestones' => "Changed step\nPrivate workshop"] + $this->goal)->assertSessionHasNoErrors();
    expect($goal->refresh()->milestones[1]['completed_on'])->toBe('2027-01-01')->and($goal->done())->toBe(1);
    $this->patch($url.'/toggle/0', ['revision' => 3])->assertSessionHasNoErrors();
    $this->patch($url.'/toggle', ['revision' => 4])->assertSessionHasNoErrors();
    expect($goal->refresh()->completed_on->isToday())->toBeTrue();
    $this->put($url, $this->goal + ['revision' => 5])->assertSessionHasErrors('goal');
    $this->patch($url.'/toggle', ['revision' => 5])->assertSessionHasNoErrors();
    $this->patch($url.'/toggle/1', ['revision' => 6])->assertSessionHasNoErrors();
    expect($goal->refresh()->done())->toBe(1)->and($goal->completed_on)->toBeNull();
    $this->delete($url, ['revision' => 5])->assertSessionHasErrors('revision');
    $this->delete($url, ['revision' => 7])->assertSessionHasNoErrors();
    expect(CareerGoal::count())->toBe(0);
});

test('training history validates dates and hours and never creates qualifications', function () {
    $this->actingAs($this->owner);
    $this->post($this->training, ['hours' => -1, 'completed_on' => '2027-01-02'] + $this->course)->assertSessionHasErrors(['hours', 'completed_on']);
    $this->post($this->training, $this->course)->assertSessionHasNoErrors();
    $record = TrainingRecord::sole();
    $url = $this->training.'/'.$record->id;
    $this->put($url, ['title' => 'ASE A5', 'hours' => 1.25, 'revision' => 1] + $this->course)->assertSessionHasNoErrors();
    $this->delete($url, ['revision' => 1])->assertSessionHasErrors('revision');
    $this->get($this->url)->assertSee('1.25 hours')->assertSee('ASE A5');
    expect($this->owner->certifications()->count())->toBe(0)->and($this->owner->fresh()->recommendation_preferences)->toBeNull();
    $this->delete($url, ['revision' => 2])->assertSessionHasNoErrors();
    expect(TrainingRecord::count())->toBe(0);
});

test('skill recommendations prefer the earliest active goal and dated certificates form a private timeline', function () {
    $this->owner->forceFill(['recommendation_preferences' => ['categories' => ['diesel-technician']]])->save();
    $this->actingAs($this->owner)->get($this->url)->assertSee('skills-gap?role=diesel-technician');
    $this->post($this->goals, $this->goal);
    JobListing::factory()->published()->remote()->create(['ase_certifications' => ['A6']]);
    foreach (['A1' => -1, 'A2' => 0, 'A3' => 30, 'A4' => 31] as $name => $days) {
        CandidateCertification::forceCreate(['user_id' => $this->owner->id, 'kind' => 'ase', 'name' => $name, 'expires_on' => today()->addDays($days)]);
    }
    $this->get($this->url)->assertSee('skills-gap?role=automotive-technician')->assertSee('Required in 1 job')
        ->assertSee('training?specialty=automotive-technician')->assertSeeInOrder(['ASE A2', 'Due today', 'ASE A3', 'Due soon', 'ASE A4', 'Current', 'ASE A1', 'Expired']);
    $this->get($this->url.'?role=ev-technician')->assertSee('skills-gap?role=ev-technician');
    $this->get($this->url.'?role[]=bogus')->assertNotFound();
    $this->actingAs($this->other)->get($this->url)->assertDontSee('ASE A2');
});

test('the opt-in digest counts the previous UTC month once and keeps private names out of mail and the inbox', function () {
    Notification::fake();
    $this->actingAs($this->owner)->post($this->training, $this->course);
    $this->post($this->training, ['hours' => 30, 'completed_on' => '2027-01-01'] + $this->course);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 00:00 UTC'));
    $this->post($this->goals, ['milestones' => 'Private workshop'] + $this->goal);
    $goal = CareerGoal::sole();
    $this->patch($this->goals.'/'.$goal->id.'/toggle/0', ['revision' => 1]);
    $this->patch($this->goals.'/'.$goal->id.'/toggle', ['revision' => 2]);
    $this->travelTo(CarbonImmutable::parse('2027-01-01 14:00 UTC'));
    CandidateCertification::forceCreate(['user_id' => $this->owner->id, 'kind' => 'manufacturer', 'name' => 'Private badge', 'expires_on' => today()->addDays(30)]);
    $command = 'candidates:monthly-digest';
    $this->artisan($command)->expectsOutputToContain('0 new digests')->assertSuccessful();
    $this->get(route('notifications.preferences'))->assertSee(NoticeTopic::CareerDigest->label());
    $this->put(route('notifications.save'), ['channels' => ['career_digest' => ['mail' => 1, 'inbox' => 1]]])->assertSessionHasNoErrors();
    $this->other->forceFill(['notification_preferences' => ['career_digest' => ['inbox' => true]]])->save();
    $this->artisan($command.' --dry-run')->expectsOutputToContain('1 eligible digests')->assertSuccessful();
    expect($this->owner->notifications()->count())->toBe(0);
    $this->artisan($command)->expectsOutputToContain('1 new digests')->assertSuccessful();
    $this->artisan($command)->expectsOutputToContain('0 new digests')->assertSuccessful();
    $notice = $this->owner->notifications()->sole();
    expect($notice->data['message'])->toContain('1 milestone', '1 goal', '1 course', '2.75 training hours', '1 certification')
        ->and($notice->data['title'])->toContain('December 2026')
        ->and(json_encode($notice->data))->not->toContain('Private', 'Secret')
        ->and($notice->inbox)->toBeTruthy();
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->owner, PortalNotice::class, function ($message) {
        $html = (string) $message->toMail($this->owner)->render();
        expect($html)->toContain('2.75 training hours', $this->url)->not->toContain('Private', 'Secret');

        return true;
    });
});

test('delivery skips deleted activity, changed preferences and superseded months', function (string $change) {
    Notification::fake();
    $this->owner->forceFill(['notification_preferences' => ['career_digest' => ['mail' => true]]])->save();
    $this->actingAs($this->owner)->post($this->training, $this->course);
    $this->artisan('candidates:monthly-digest')->assertSuccessful();
    $notice = $this->owner->notifications()->sole();
    expect($notice->inbox)->toBeFalsy();
    match ($change) {
        'deleted' => $this->owner->trainingRecords()->delete(),
        'disabled' => $this->owner->forceFill(['notification_preferences' => []])->save(),
        'late' => $this->travel(1)->month(),
    };
    (new DeliverNotice($notice->id))->handle();
    Notification::assertNothingSent();
    expect($notice->fresh()->mail_status)->toBe('skipped');
})->with(['deleted', 'disabled', 'late']);
