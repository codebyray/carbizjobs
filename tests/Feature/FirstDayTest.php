<?php

use App\Enums\LinkType;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\HireQuestion;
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
    $this->url = route('hires.first-day', $offer);
    $this->calendar = route('hires.calendar', $offer);
    $this->ask = route('hires.questions.store', $offer);
    $this->hire->forceFill(['stage' => 'ready', 'details' => [
        'start' => '2027-01-12', 'location' => 'North entrance, Denver', 'contact' => 'Private contact',
        'email' => 'work@example.com', 'phone' => null,
    ]])->save();
    $this->plan = [
        'action' => 'share', 'version' => 1, 'revision' => 0, 'arrival_time' => '08:00', 'end_time' => '17:00',
        'arrival' => 'Check in with the foreman', 'schedule' => 'Shop orientation', 'dress' => 'Blue polo',
        'bring' => 'Safety glasses', 'provided' => 'Shop tools',
    ];
    $this->ack = ['action' => 'acknowledge', 'version' => 1, 'revision' => 1];
    $this->actingAs($this->owner);
});

test('only the candidate can withdraw before starting and closure stops actions downloads and notices', function () {
    $url = route('hires.outcome', $this->hire);
    $withdraw = ['version' => 1, 'action' => 'withdraw'];
    $this->hire->offer->forceFill(['hiring_started_at' => now()->subDays(2)])->save();
    $this->patch($this->url, $this->plan)->assertSessionHasNoErrors();
    $plan = $this->candidate->notifications()->sole();
    $this->travelTo('2027-01-05 16:00 UTC');
    $this->artisan('hires:remind')->expectsOutput('2 new onboarding reminders.')->assertSuccessful();
    $reminder = $this->owner->notifications()->sole();
    $this->patch($url, $withdraw)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->patch($url, $withdraw)->assertNotFound();
    $this->actingAs($this->candidate)->patch($url, ['version' => 2] + $withdraw)->assertSessionHasErrors('outcome');
    $this->patch($url, $withdraw)->assertSessionHasNoErrors()->assertRedirect($this->workspace);
    $this->patch($url, $withdraw)->assertNotFound();
    $this->get($this->workspace)->assertSee('Onboarding is closed')->assertDontSee('Shop orientation')->assertDontSee('Private contact');
    $this->get($this->calendar)->assertNotFound();
    $this->post($this->ask, ['question' => 'Hello'])->assertNotFound();
    $this->patch($this->url, $this->ack)->assertNotFound();
    $this->get(route('offers.index'))->assertSee('Withdrew before starting');
    $this->get(route('offers.index', ['view' => 'hired']))->assertDontSee('Service advisor');
    $this->actingAs($this->owner)->get(route('hires.index', ['view' => 'withdrawn']))->assertSee('Casey Candidate');
    $this->get(route('hires.index', ['view' => 'ready']))->assertDontSee('Casey Candidate');
    $this->post(route('hires.tasks.store', $this->hire), [])->assertNotFound();
    $this->patch($this->workspace, ['action' => 'share', 'version' => 2])->assertNotFound();
    $this->patch($this->url, $this->plan)->assertNotFound();
    $withdrawal = $this->owner->notifications()->where('topic', 'job_offers')->sole();
    foreach ([$plan, $reminder, $withdrawal] as $notice) {
        (new DeliverNotice($notice->id))->handle();
    }
    expect($plan->refresh()->mail_status)->toBe('skipped')->and($reminder->refresh()->mail_status)->toBe('skipped')
        ->and($withdrawal->refresh()->mail_status)->toBe('sent')
        ->and($this->hire->refresh()->candidate_withdrew_at)->not->toBeNull()
        ->and($this->hire->offer->status)->toBe('accepted');
    $this->travelTo('2027-01-11 16:00 UTC');
    $this->artisan('hires:remind')->expectsOutput('0 new onboarding reminders.')->assertSuccessful();
    $report = $this->get(route('employer.analytics.recruiting'))->assertOk()->assertSee('Candidate withdrawals');
    expect($report->viewData('hiring'))->toMatchArray(['sent' => 1, 'accepted' => 1, 'starts' => 0, 'withdrawals' => 1,
        'offerWithdrawals' => 1, 'pendingStarts' => 0, 'averageStartDays' => null]);
});

test('start analytics use both confirmations and the job local acceptance date across report windows', function () {
    $offer = $this->hire->offer;
    $offer->forceFill(['resolved_at' => '2027-01-05 02:00:00', 'created_at' => '2027-01-03 12:00:00', 'hiring_started_at' => now()->subDays(3)])->save();
    $this->travelTo('2027-01-14 15:00 UTC');
    $report = route('employer.analytics.recruiting', ['listing' => $offer->job_listing_id]);
    $check = route('hires.check-in', $this->hire);
    $form = ['action' => 'confirm', 'version' => 1, 'revision' => 0];
    $this->patch($check, $form)->assertSessionHasNoErrors();
    expect($this->get($report)->assertOk()->viewData('hiring'))->toMatchArray(['offerStarts' => 0, 'pendingStarts' => 1, 'starts' => 0]);
    $this->actingAs($this->candidate)->patch(route('hires.outcome', $this->hire), ['action' => 'withdraw', 'version' => 1])->assertSessionHasErrors('outcome');
    $this->patch($check, $form)->assertSessionHasNoErrors();
    $this->get($report)->assertForbidden();
    $page = $this->actingAs($this->owner)->get($report)->assertOk()->assertSee('8 days')->assertSee('Offer to start')
        ->assertDontSee('Casey Candidate')->assertDontSee('Private contact');
    expect($page->viewData('hiring'))->toMatchArray(['sent' => 1, 'offerStarts' => 1, 'starts' => 1,
        'averageStartDays' => 8.0, 'measuredStarts' => 1, 'pendingStarts' => 0]);
    $week = $this->get($report.'&days=7')->assertOk()->assertSee('From offer to start');
    expect($week->viewData('hiring'))->toMatchArray(['sent' => 0, 'offerStarts' => 0, 'starts' => 1, 'averageStartDays' => 8.0]);
    $other = Employer::factory()->active()->for($this->owner)->create();
    expect($this->get(route('employer.analytics.recruiting', ['company' => $other]))->viewData('hiring'))->toMatchArray(['starts' => 0, 'sent' => 0]);
    $this->patch($check, ['action' => 'undo', 'revision' => 1] + $form)->assertSessionHasNoErrors();
    expect($this->get($report)->viewData('hiring'))->toMatchArray(['starts' => 0, 'offerStarts' => 0, 'averageStartDays' => null]);
});

test('optional follow-ups belong to each participant and only run after a confirmed start', function (int $day) {
    $url = route('hires.outcome', $this->hire);
    $form = ['version' => 1, 'day' => $day, 'action' => 'enable'];
    $response = ['action' => 'respond', 'response' => 'talk'] + $form;
    $this->travelTo('2027-01-12 18:00 UTC');
    $this->patch($url, $form)->assertSessionHasErrors('outcome');
    $this->hire->forceFill(['candidate_confirmed_at' => now(), 'employer_confirmed_at' => now()])->save();
    $this->patch($url, ['day' => 9] + $form)->assertSessionHasErrors('day');
    $this->patch($url, $response)->assertSessionHasErrors('outcome');
    $this->patch($url, $form)->assertRedirect($this->workspace.'#follow-ups');
    $this->get($this->workspace)->assertSee("Turn off reminder · Day $day");
    $this->actingAs($this->candidate)->get($this->workspace)->assertSee("Remind me · Day $day");
    $this->patch($url, $form)->assertSessionHasNoErrors();
    $this->patch($url, ['action' => 'disable'] + $form)->assertSessionHasNoErrors();
    $this->travelTo($this->hire->startDay()->addDays($day)->setTime(9, 0)->utc());
    $this->artisan('hires:remind')->expectsOutput('1 new onboarding reminders.')->assertSuccessful();
    $this->artisan('hires:remind')->expectsOutput('0 new onboarding reminders.')->assertSuccessful();
    $notice = $this->owner->notifications()->sole();
    expect($notice->data['message'])->toContain("$day-day follow-up")->and($this->candidate->notifications()->count())->toBe(0);
    $this->actingAs($this->owner)->patch($url, $response)->assertSessionHasNoErrors();
    $this->patch($url, $response)->assertSessionHasErrors('outcome');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $reply = $this->candidate->notifications()->sole();
    (new DeliverNotice($reply->id))->handle();
    expect($reply->refresh()->mail_status)->toBe('sent')->and(json_encode($reply->data))->not->toContain('talk', 'Casey Candidate')
        ->and(DB::table('new_hires')->value('follow_ups'))->not->toContain('talk');
    $this->actingAs($this->candidate)->get($this->workspace)->assertSee('Let’s talk')->assertSee('5 of 5 steps complete');
    $this->patch($url, ['response' => 'going_well'] + $response)->assertSessionHasNoErrors();
    expect($this->hire->refresh()->follow_ups['candidate'][$day]['response'])->toBe('going_well');
    $this->actingAs($this->owner)->patch($this->workspace, ['action' => 'share', 'version' => 1, 'start' => '2027-03-01'] + $this->hire->details)->assertSessionHasNoErrors();
    expect($this->hire->refresh()->follow_ups)->toBeNull()->and($this->hire->days_to_start)->toBeNull();
})->with([7, 30]);

test('new hire reminders run in local business hours and combine assigned tasks with start notices once a day', function () {
    $this->hire->tasks()->forceCreate(['title' => 'Private tools', 'assignee' => 'candidate', 'day_offset' => -7]);
    $this->travelTo('2027-01-05 15:59 UTC');
    $this->artisan('hires:remind')->expectsOutput('0 new onboarding reminders.')->assertSuccessful();
    $this->travelTo('2027-01-05 16:00 UTC');
    $this->artisan('hires:remind --dry-run')->expectsOutput('2 eligible onboarding reminders.')->assertSuccessful();
    $this->assertDatabaseCount('notifications', 0);
    $this->artisan('hires:remind')->expectsOutput('2 new onboarding reminders.')->assertSuccessful();
    $this->travelTo('2027-01-05 21:00 UTC');
    $this->artisan('hires:remind')->expectsOutput('0 new onboarding reminders.')->assertSuccessful();
    $this->artisan('hires:remind --dry-run')->expectsOutput('0 eligible onboarding reminders.')->assertSuccessful();
    $notice = $this->candidate->notifications()->sole();
    expect($notice->data['message'])->toContain('in one week', 'incomplete tasks')
        ->and($notice->topic)->toBe('new_hire_reminders')
        ->and($notice->data['route'])->toBe('hires.show')
        ->and(json_encode($notice->data))->not->toContain('Private tools', 'North entrance', 'Private contact', 'Casey Candidate')
        ->and($this->owner->notifications()->sole()->data['message'])->not->toContain('incomplete tasks');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('sent');
    $this->travelTo('2027-01-11 16:00 UTC');
    $this->artisan('hires:remind')->expectsOutput('2 new onboarding reminders.')->assertSuccessful();
    expect($this->candidate->notifications()->orderByDesc('id')->first()->data['message'])->toContain('tomorrow');
});

test('only the assignee receives task deadline reminders and completed tasks cancel queued mail', function () {
    $task = $this->hire->tasks()->forceCreate(['title' => 'Shop kit', 'assignee' => 'employer', 'day_offset' => 4]);
    foreach ([15 => 1, 16 => 1, 17 => 0, 18 => 1, 19 => 0, 23 => 1, 24 => 0] as $day => $count) {
        $this->travelTo("2027-01-$day 17:00 UTC");
        $this->artisan('hires:remind')->expectsOutput("$count new onboarding reminders.")->assertSuccessful();
    }
    expect($this->owner->notifications()->count())->toBe(4)->and($this->candidate->notifications()->count())->toBe(0);
    $this->hire->tasks()->forceCreate(['title' => 'Work boots', 'assignee' => 'candidate', 'day_offset' => 12]);
    $this->artisan('hires:remind')->expectsOutput('1 new onboarding reminders.')->assertSuccessful();
    $notice = $this->candidate->notifications()->sole();
    $this->hire->tasks()->whereKeyNot($task->id)->update(['completed_at' => now()]);
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
});

test('reminder settings inherit offer preferences and allow independent channel choices', function () {
    $this->travelTo('2027-01-05 16:00 UTC');
    $mute = ['job_offers' => ['mail' => false, 'inbox' => false]];
    $this->owner->forceFill(['notification_preferences' => $mute])->save();
    $this->candidate->forceFill(['notification_preferences' => $mute + ['new_hire_reminders' => ['mail' => false, 'inbox' => true]]])->save();
    $this->get(route('notifications.preferences'))->assertOk()->assertSee('New hire start dates');
    $this->artisan('hires:remind')->expectsOutput('1 new onboarding reminders.')->assertSuccessful();
    expect($this->owner->notifications()->count())->toBe(0)->and($this->candidate->inbox()->sole()->mail_status)->toBeNull();
});

test('a correction pauses candidate reminders and superseded offers cannot generate or deliver notices', function () {
    $this->travelTo('2027-01-05 16:00 UTC');
    $this->actingAs($this->candidate)->patch($this->workspace, ['action' => 'correct', 'correction' => 'start', 'version' => 1])->assertSessionHasNoErrors();
    $this->artisan('hires:remind')->expectsOutput('1 new onboarding reminders.')->assertSuccessful();
    $notice = $this->owner->notifications()->where('topic', 'new_hire_reminders')->sole();
    expect($notice->data['message'])->toContain('correction');
    $this->hire->offer->forceFill(['superseded_at' => now()])->save();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->travelTo('2027-01-11 17:00 UTC');
    $this->artisan('hires:remind')->expectsOutput('0 new onboarding reminders.')->assertSuccessful();
});

test('both people confirm separately from the local start day and can only undo their own confirmation', function () {
    $this->travelTo('2027-01-12 06:59 UTC');
    $url = route('hires.check-in', $this->hire);
    $form = ['action' => 'confirm', 'version' => 1, 'revision' => 0];
    $this->patch($url, $form)->assertSessionHasErrors('check_in');
    $this->get($this->workspace)->assertDontSee('Confirm new hire started');
    $this->travelTo('2027-01-12 07:00 UTC');
    $this->get(route('hires.index', ['view' => 'action']))->assertSee('Confirm the new hire started');
    $this->get($this->workspace)->assertSee('Confirm new hire started')->assertSee('3 of 5 steps complete');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->patch($url, $form)->assertNotFound();
    $this->actingAs($this->candidate)->patch($url, $form + ['employer_confirmed_at' => now()])->assertRedirect($this->workspace.'#check-in');
    expect($this->hire->refresh()->candidate_confirmed_at)->not->toBeNull()->and($this->hire->employer_confirmed_at)->toBeNull();
    $this->get(route('hires.index', ['view' => 'waiting']))->assertSee('Waiting for employer check-in');
    $this->actingAs($this->owner)->patch($url, ['action' => 'undo', 'revision' => 0] + $form)->assertSessionHasErrors('check_in');
    // Both people can submit from the same screen version.
    $this->patch($url, $form)->assertSessionHasNoErrors();
    $this->get(route('hires.index', ['view' => 'ready']))->assertSee('Start confirmed by both');
    $this->get($this->workspace)->assertSee('5 of 5 steps complete')->assertSee('Both confirmed');
    $this->patch($url, ['action' => 'undo', 'revision' => 1] + $form)->assertSessionHasNoErrors();
    expect($this->hire->refresh()->candidate_confirmed_at)->not->toBeNull()->and($this->hire->employer_confirmed_at)->toBeNull();
    $this->patch($url, $form)->assertSessionHasErrors('check_in');
    $this->patch($this->workspace, ['version' => 1, 'action' => 'share', 'start' => '2027-01-20'] + $this->hire->details)->assertSessionHasNoErrors();
    expect($this->hire->refresh()->candidate_confirmed_at)->toBeNull()->and($this->hire->checkInOpen())->toBeFalse()
        ->and($this->hire->check_in_opens_at->toDateTimeString())->toBe('2027-01-20 07:00:00');
});

test('first-day prompts stop for each person after check-in and never assume attendance', function () {
    $this->travelTo('2027-01-12 16:00 UTC');
    $this->artisan('hires:remind')->expectsOutput('2 new onboarding reminders.')->assertSuccessful();
    $notice = $this->candidate->notifications()->sole();
    expect($notice->data['message'])->toContain('confirm your first day')
        ->and($this->hire->refresh()->candidate_confirmed_at)->toBeNull()->and($this->hire->employer_confirmed_at)->toBeNull();
    $this->actingAs($this->candidate)->patch(route('hires.check-in', $this->hire), ['action' => 'confirm', 'version' => 1, 'revision' => 0])->assertSessionHasNoErrors();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->travelTo('2027-01-14 16:00 UTC');
    $this->artisan('hires:remind')->expectsOutput('1 new onboarding reminders.')->assertSuccessful();
    expect($this->owner->notifications()->where('topic', 'new_hire_reminders')->count())->toBe(2);
    $this->travelTo('2027-01-15 16:00 UTC');
    $this->artisan('hires:remind')->expectsOutput('0 new onboarding reminders.')->assertSuccessful();
});

test('the hire sees and acknowledges only the latest private first-day plan', function () {
    $this->get($this->calendar)->assertNotFound();
    $this->patch($this->url, $this->plan)->assertSessionHasNoErrors()->assertRedirect($this->workspace.'#first-day');
    $notice = $this->candidate->notifications()->sole();
    expect($this->hire->refresh()->first_day_revision)->toBe(1)
        ->and($this->hire->getRawOriginal('first_day'))->not->toContain('Shop orientation')
        ->and(json_encode($notice->data))->not->toContain('Blue polo', 'Shop orientation', 'work@example.com');
    $this->patch($this->url, $this->ack)->assertForbidden();
    $this->get(route('hires.index', ['view' => 'waiting']))->assertSee('Waiting for acknowledgment');
    $this->actingAs($this->candidate)->get($this->workspace)->assertOk()
        ->assertSee('8:00 AM MST')->assertSee('Shop orientation')->assertSee('Blue polo')->assertSee('Safety glasses')
        ->assertSee('Shop tools')->assertSee('3 of 4 steps complete')->assertDontSee('Edit first-day plan');
    $this->get(route('hires.index', ['view' => 'action']))->assertSee('Acknowledge first-day plan');
    $this->patch($this->url, $this->plan)->assertForbidden();
    $this->patch($this->url, $this->ack)->assertSessionHasNoErrors();
    $this->patch($this->url, $this->ack)->assertSessionHasErrors('plan');
    $this->get(route('hires.index', ['view' => 'ready']))->assertSee('Service advisor');
    $this->get($this->workspace)->assertSee('4 of 4 steps complete')->assertDontSee('Acknowledge first-day plan');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $ack = $this->owner->notifications()->sole();
    $this->actingAs($this->owner)->patch($this->url, ['revision' => 1] + $this->plan)->assertSessionHasErrors('plan');
    $this->patch($this->url, ['revision' => 1, 'arrival' => 'Meet by bay 4'] + $this->plan)->assertSessionHasNoErrors();
    expect($this->hire->refresh()->first_day_revision)->toBe(2)->and($this->hire->first_day_acknowledged_at)->toBeNull();
    (new DeliverNotice($ack->id))->handle();
    expect($ack->refresh()->mail_status)->toBe('skipped');
    $this->actingAs($this->candidate)->patch($this->url, $this->ack)->assertSessionHasErrors('plan');
    $this->patch($this->url, ['revision' => 2] + $this->ack)->assertSessionHasNoErrors();
});

test('a start detail correction pauses instructions and calendar until reviewed and shared again', function () {
    $this->patch($this->url, $this->plan)->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->patch($this->url, $this->ack)->assertSessionHasNoErrors();
    $this->patch($this->workspace, ['version' => 1, 'action' => 'correct', 'correction' => 'start'])->assertSessionHasNoErrors();
    $this->get($this->calendar)->assertNotFound();
    $this->get($this->workspace)->assertDontSee('Shop orientation')->assertDontSee('Add to calendar');
    $this->actingAs($this->owner)->patch($this->url, ['version' => 2, 'revision' => 1] + $this->plan)->assertSessionHasErrors('plan');
    $this->patch($this->workspace, ['version' => 2, 'action' => 'share', 'start' => '2027-01-15'] + $this->hire->details)->assertSessionHasNoErrors();
    $this->get($this->workspace)->assertSee('Review updated plan')->assertSee('Shop orientation');
    $this->patch($this->url, ['version' => 3, 'revision' => 1] + $this->plan)->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->get($this->calendar)->assertSee('DTSTART:20270115T150000Z')->assertSee('SEQUENCE:2');
    $this->patch($this->url, ['version' => 3, 'revision' => 2] + $this->ack)->assertSessionHasErrors('plan');
    $this->patch($this->workspace, ['version' => 3, 'action' => 'confirm'])->assertSessionHasNoErrors();
    $this->patch($this->url, ['version' => 4, 'revision' => 2] + $this->ack)->assertSessionHasNoErrors();
});

test('calendar handles overnight shifts and excludes instructions and contact details', function () {
    $this->patch($this->url, ['end_time' => '06:00'] + $this->plan)->assertSessionHasErrors('end_time');
    $this->patch($this->url, ['overnight' => 1] + $this->plan)->assertSessionHasErrors('end_time');
    $this->patch($this->url, ['arrival_time' => '21:00', 'end_time' => '06:00', 'overnight' => 1] + $this->plan)->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->get($this->workspace)->assertSee('(next day)');
    $calendar = $this->get($this->calendar)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
    expect($calendar->headers->get('Cache-Control'))->toContain('no-store', 'private')
        ->and(str_replace("\r\n ", '', $calendar->getContent()))->toContain('UID:first-day-'.$this->hire->getKey().'@', 'DTSTART:20270113T040000Z',
            'DTEND:20270113T130000Z', 'LOCATION:North entrance\, Denver', 'CLASS:PRIVATE', $this->workspace.'#first-day')
        ->not->toContain('Private contact', 'work@example.com', 'Shop orientation', 'Casey Candidate');
});

test('the plan rejects ambiguous or missing local times', function (string $day, string $time) {
    $this->hire->forceFill(['details' => ['start' => $day] + $this->hire->details])->save();
    $this->patch($this->url, ['arrival_time' => $time] + $this->plan)->assertSessionHasErrors('arrival_time');
    expect($this->hire->refresh()->first_day)->toBeNull();
})->with([['2027-03-14', '02:30'], ['2027-11-07', '01:30']]);

test('questions can precede start details and only the owner may reply once', function () {
    $this->hire->forceFill(['stage' => 'setup', 'details' => null])->save();
    $this->patch($this->url, $this->plan)->assertSessionHasErrors('plan');
    $ask = ['question' => 'Where is <staff> parking?'];
    $reply = ['answer' => 'Use lot B'];
    $this->post($this->ask, $ask)->assertForbidden();
    $this->actingAs($this->candidate)->post($this->ask, $ask)->assertRedirect($this->workspace.'#questions');
    $this->post($this->ask, $ask)->assertSessionHasErrors('question');
    $item = HireQuestion::sole();
    $notice = $this->owner->notifications()->sole();
    $answer = route('hires.questions.answer', [$this->hire, $item]);
    $this->post($answer, $reply)->assertForbidden();
    $this->actingAs($this->owner)->get(route('hires.index', ['view' => 'action']))->assertSee('Answer first-day questions');
    $this->get($this->workspace)->assertSee($ask['question'])->assertDontSee('<staff>', false)->assertSee('Send answer');
    $this->post($answer, $reply)->assertSessionHasNoErrors();
    $this->post($answer, ['answer' => 'Overwrite'])->assertSessionHasErrors('answer');
    (new DeliverNotice($notice->id))->handle();
    $response = $this->candidate->notifications()->sole();
    (new DeliverNotice($response->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped')
        ->and($response->refresh()->mail_status)->toBe('sent')
        ->and(json_encode([$notice->data, $response->data]))->not->toContain('parking', 'Use lot B')
        ->and(DB::table('hire_questions')->value('question'))->not->toContain('parking')
        ->and(DB::table('hire_questions')->value('answer'))->not->toContain('Use lot B');
    $this->actingAs($this->candidate)->get($this->workspace)->assertSee('Use lot B')->assertSee('1 of 1 answered')->assertDontSee('Overwrite');
});

test('other users and superseded hires cannot access plans questions or downloads', function () {
    $this->patch($this->url, $this->plan)->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->post($this->ask, ['question' => 'Where is the shop?']);
    $answer = route('hires.questions.answer', [$this->hire, HireQuestion::sole()]);
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->calendar)->assertNotFound();
    $this->post($answer, ['answer' => 'Here'])->assertNotFound();
    $this->patch($this->url, $this->plan)->assertNotFound();
    $this->hire->offer->forceFill(['superseded_at' => now()])->save();
    $this->actingAs($this->candidate)->get($this->calendar)->assertNotFound();
    $this->post($this->ask, ['question' => 'Test'])->assertNotFound();
    $this->patch($this->url, $this->ack)->assertNotFound();
});
