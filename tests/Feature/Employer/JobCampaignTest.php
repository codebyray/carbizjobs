<?php

use App\Enums\LinkType;
use App\Models\Employer;
use App\Models\JobCampaign;
use App\Models\JobListing;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Queue::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Evergreen Motors']);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create();
    $this->index = route('employer.campaigns.index');
    $this->actingAs($this->owner);
    $this->post($this->index, ['listing' => $this->job->id, 'name' => 'Internal hiring effort'])->assertSessionHasNoErrors();
    $this->campaign = JobCampaign::sole();
    $this->kit = route('employer.campaigns.show', $this->campaign);
});

test('the listing owner can generate named sharing materials only for their own live public jobs', function () {
    $this->get(route('employer.listings.show', $this->job))->assertOk()->assertSee('Share & promote job');
    $this->get($this->index)->assertOk()->assertSee('Internal hiring effort')->assertSee('Evergreen Motors');
    $this->get($this->kit)->assertOk()->assertSee('Download QR')->assertSee('Campaign results')
        ->assertViewHas('art', function ($art) {
            foreach (['qr', 'flyer', 'graphic'] as $channel) {
                $bytes = base64_decode(explode(',', $art['codes'][$channel])[1]);
                expect(getimagesizefromstring($bytes)[0])->toBe(800);
                expect($art['urls'][$channel])->toBe($this->campaign->url($channel));
            }

            return count(array_unique($art['codes'])) === 3;
        });
    $draft = JobListing::factory()->remote()->for($this->company)->create();
    $hidden = JobListing::factory()->published()->remote()->for($this->company)->create(['is_confidential' => true]);
    $this->get($hidden->publicUrl())->assertDontSee('data-share-job');
    foreach ([$draft, $hidden] as $other) {
        $this->post($this->index, ['listing' => $other->id, 'name' => 'No'])->assertNotFound();
    }
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->kit)->assertNotFound();
    $this->patch($this->kit, ['active' => 0])->assertNotFound();
    $this->post($this->index, ['listing' => $this->job->id, 'name' => 'No'])->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->kit)->assertForbidden();
    $this->assertDatabaseCount('job_campaigns', 1);
});

test('paused, hidden and republished jobs never send visitors to an outdated listing', function () {
    $link = $this->campaign->url('flyer');
    $this->get($link)->assertRedirectContains($this->job->publicUrl());
    $this->patch($this->kit, ['active' => 0])->assertRedirect($this->kit);
    $this->get($link)->assertRedirect(route('jobs.index'));
    $this->get($this->kit)->assertSee('Campaign paused')->assertDontSee('data-kit-data');
    $this->patch($this->kit, ['active' => 1])->assertRedirect($this->kit);
    $this->get($link)->assertRedirectContains($this->job->publicUrl());
    $this->job->forceFill(['is_confidential' => true])->save();
    $this->get($link)->assertRedirect(route('jobs.index'));
    $this->job->forceFill(['is_confidential' => false, 'published_at' => now()->subDay()])->save();
    $this->get($link)->assertRedirect(route('jobs.index'));
    $this->get($this->kit)->assertSee('Opening unavailable');
    $this->company->forceFill(['user_id' => User::factory()->create()->assignRole('employer')->id])->save();
    $this->get($this->kit)->assertNotFound();
});

test('campaign links keep private labels out of URLs and attribute real visits and outbound clicks', function () {
    auth()->logout();
    $target = $this->get($this->campaign->url('referral'))->assertRedirect()->headers->get('Location');
    expect($target)->toStartWith($this->job->publicUrl())->not->toContain('Internal');
    $out = route('jobs.out', ['direct', $this->job->id, 'via' => 'campaign']);
    $this->get($target)->assertOk()->assertSee($out)->assertDontSee('Internal hiring effort')->assertSee('data-share-job');
    $this->get($target)->assertOk();
    $this->get($out)->assertRedirect($this->job->apply_url);
    $this->assertDatabaseHas('marketing_visits', ['source' => 'job-referral', 'medium' => 'referral']);
    expect($this->campaign->metrics()['referral'])->toMatchArray(['view' => 1, 'click' => 1]);
    $this->assertDatabaseCount('referrals', 0);
    $this->actingAs($this->owner)->get(route('employer.analytics'))->assertSee('Recruitment campaigns');
});

test('owners, unfurls, forged tags and other jobs cannot inflate campaign metrics', function () {
    $target = $this->get($this->campaign->url('qr'))->headers->get('Location');
    $this->get($target)->assertOk();
    auth()->logout();
    $this->get($target, ['User-Agent' => 'ExampleBot'])->assertOk();
    $this->get($target, ['User-Agent' => 'facebookexternalhit/1.1'])->assertOk();
    $this->get($this->job->publicUrl('campaign').'&share[]=1&channel=qr')->assertOk();
    $other = JobListing::factory()->published()->remote()->for($this->company)->create();
    $this->get(str_replace($this->job->publicUrl(), $other->publicUrl(), $target))->assertOk();
    expect($this->campaign->metrics())->toBeEmpty();
    $this->get('/j/'.$this->campaign->code.'/unknown')->assertNotFound();
});

test('a campaign gets credit for saves but loses attribution after seven days', function () {
    $user = User::factory()->create()->assignRole('candidate');
    $landing = $this->actingAs($user)->get($this->campaign->url('email'))->assertRedirect()->headers->get('Location');
    $this->get($landing)->assertOk();
    $this->put(route('candidate.bookmark', ['direct', $this->job]), ['via' => 'campaign'])->assertSessionHasNoErrors();
    $this->travel(8)->days();
    $this->get(route('jobs.out', ['direct', $this->job->id, 'via' => 'campaign']))->assertRedirect($this->job->apply_url);
    $this->assertDatabaseHas('listing_events', ['event' => 'click', 'source' => 'direct', 'job_campaign_id' => null]);
    expect($this->campaign->metrics()['email'])->toMatchArray(['save' => 1, 'view' => 1])->not->toHaveKey('click');
});

test('quick apply credits the original campaign and channel across login', function () {
    $this->job->forceFill(['link_type' => LinkType::OnSite])->save();
    auth()->logout();
    $this->followingRedirects()->get($this->campaign->url('graphic'))->assertSee('Sign in to apply');
    $user = User::factory()->create()->assignRole('candidate');
    $apply = route('candidate.submissions.create', $this->job);
    $this->actingAs($user)->get($apply)->assertOk();
    $this->post($apply, ['version' => $this->job->applicationVersion($user), 'consent' => 1,
        'experience' => 'Automotive service.', 'published_at' => $this->job->published_at->timestamp])->assertSessionHasNoErrors();
    expect($this->campaign->metrics()['graphic'])->toMatchArray(['view' => 1, 'apply_start' => 1, 'apply_submit' => 1]);
});
