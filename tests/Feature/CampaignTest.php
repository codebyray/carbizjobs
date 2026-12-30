<?php

use App\Models\AdminAuditEvent;
use App\Models\ApplicationSubmission;
use App\Models\EarlyAccessInvitation;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\MarketingCampaign;
use App\Models\PlatformSetting;
use App\Models\Referral;
use App\Models\ReferralLink;
use App\Models\User;
use App\Services\MarketingAttribution;
use App\Support\AuditLog;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;

beforeEach(function () {
    $this->travelTo('2027-02-14 12:00:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->index = route('admin.analytics.campaigns');
    $this->campaign = MarketingCampaign::create(['name' => 'Auto hiring', 'slug' => 'auto-hiring'])->refresh();
    $this->tags = ['source' => 'linkedin', 'medium' => 'social', 'destination' => 'employers', 'content' => 'banner'];
    $this->link = $this->campaign->links()->create($this->tags)->refresh();
    $this->url = $this->link->url();
    $this->signup = [
        'name' => 'New Account', 'email' => 'real@example.org', 'role' => 'employer',
        'password' => 'password', 'password_confirmation' => 'password',
    ];
});

test('report access and settings permission are checked separately', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->index)->assertForbidden();
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo('settings.manage');
    $this->actingAs($this->admin->fresh())->get($this->index)->assertOk()->assertSee('Auto hiring')->assertDontSee('Create campaign');
    $this->post($this->index)->assertForbidden();
    $this->patch(route('admin.analytics.campaigns.update', $this->campaign), ['active' => 0])->assertForbidden();
    $this->post(route('admin.analytics.campaigns.link', $this->campaign), $this->tags)->assertForbidden();
    $role->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->index)->assertForbidden();
});

test('admins generate stable approved links, rename, pause and resume with a restricted audit trail', function () {
    $this->actingAs($this->admin)->post($this->index, ['name' => 'Spring', 'slug' => 'spring_27'])->assertSessionHasNoErrors();
    $campaign = MarketingCampaign::whereSlug('spring_27')->sole();
    $links = route('admin.analytics.campaigns.link', $campaign);
    $update = route('admin.analytics.campaigns.update', $campaign);
    $data = $this->tags + ['term' => 'auto-biz'];
    $this->post($links, $data)->assertSessionHasNoErrors()->assertSessionHas('notice');
    $url = $campaign->links()->sole()->url();
    expect($url)->toBe(route('employers').'?utm_campaign=spring_27&utm_source=linkedin&utm_medium=social&utm_content=banner&utm_term=auto-biz');
    $this->post($links, $data)->assertSessionHasErrors('source');
    $this->post($links, ['source' => 'personal@example.org', 'destination' => 'https://example.org'] + $data)
        ->assertSessionHasErrors(['source', 'destination']);
    $this->post($this->index, ['name' => 'Duplicate', 'slug' => 'spring_27'])->assertSessionHasErrors('slug');
    $this->patch($update, ['name' => 'Summer', 'slug' => 'changed'])->assertSessionHasNoErrors();
    $this->patch($update, ['active' => 0])->assertSessionHasNoErrors();
    $this->post($links, ['source' => 'google'] + $data)->assertSessionHasErrors('campaign');
    $this->patch($update, ['active' => 1])->assertSessionHasNoErrors();
    $detail = $this->index.'?campaign='.$campaign->id;
    $this->get($detail)->assertOk()->assertSee('Summer')->assertSee($url)->assertSee('Generate a UTM link');
    $this->getJson($detail.'&days=8')->assertJsonValidationErrors('days');
    $event = AdminAuditEvent::where('action', 'campaign-link')->sole();
    expect(AuditLog::link($event))->toBe($detail)
        ->and($event->outcome)->toBe('completed')
        ->and($event->change_set['source'])->toBe([null, 'linkedin'])
        ->and($campaign->links()->count())->toBe(1)
        ->and($campaign->refresh()->active)->toBeTrue();
});

test('the generator respects the directory switch and keeps historical links readable', function () {
    $this->campaign->links()->create(['destination' => 'candidates.index'] + $this->tags);
    $settings = PlatformSetting::findOrFail(1);
    $settings->options = ['candidate_directory' => false] + $settings->options;
    $settings->save();
    $this->actingAs($this->admin)->get($this->index.'?campaign='.$this->campaign->id)
        ->assertOk()->assertSee('Page disabled')->assertDontSee('value="candidates.index"', false);
    $this->post(route('admin.analytics.campaigns.link', $this->campaign), [
        'destination' => 'candidates.index', 'term' => 'other',
    ] + $this->tags)->assertSessionHasErrors('destination');
});

test('only matched active destinations and successful guest page loads count', function () {
    $this->head($this->url);
    $this->get($this->url, ['Purpose' => 'prefetch']);
    $this->get($this->url, ['User-Agent' => 'Googlebot']);
    $this->get($this->url, ['User-Agent' => 'facebookexternalhit/1.1']);
    $this->getJson($this->url);
    $this->get(str_replace('/employers', '/jobs', $this->url))->assertOk();
    $this->get($this->url.'&utm_source[]=invalid')->assertOk();
    $this->get($this->url.'&utm_content=different')->assertOk();
    $this->campaign->forceFill(['active' => false])->save();
    $this->get($this->url)->assertOk();
    $this->campaign->forceFill(['active' => true])->save();
    $this->actingAs($this->admin)->get($this->url)->assertOk();
    $this->assertDatabaseCount('marketing_visits', 0);
});

test('last tagged visit survives navigation, excludes duplicate reloads and cannot be selected by signup input', function () {
    $second = $this->campaign->links()->create(['source' => 'instagram'] + $this->tags)->refresh();
    $this->get($this->url)->assertOk();
    $this->get($second->url())->assertOk();
    $this->get($this->url);
    $this->get($this->url);
    $this->get(route('register'))->assertOk();
    $this->assertDatabaseCount('marketing_visits', 2);
    $this->post(route('register.store'), $this->signup + ['marketing_visit_id' => 999])->assertSessionHasNoErrors()->assertSessionMissing(MarketingAttribution::SESSION);
    $user = User::whereEmail($this->signup['email'])->sole();
    expect(DB::table('marketing_visits')->where('user_id', $user->id)->sole()->campaign_link_id)->toBe($this->link->id);
    $this->assertDatabaseCount('referrals', 0);
});

test('member credit and campaign reporting remain independent on an email waitlist across sessions', function () {
    $settings = PlatformSetting::findOrFail(1);
    $settings->options = ['employer_invite_only' => true] + $settings->options;
    $settings->save();
    $owner = User::factory()->create()->assignRole('employer');
    $referral = ReferralLink::issue($owner, Employer::factory()->active()->for($owner)->create());
    $this->get(route('referrals.open', $referral->code))->assertRedirect();
    $this->get($this->url);
    $this->post(route('early-access.store'), $this->signup)->assertSessionHas('notice');
    $invite = EarlyAccessInvitation::sole();
    $this->flushSession();
    $this->get(route('invitations.open', $invite->issue(7)));
    $this->get(route('register', ['invited' => 1]))->assertOk();
    $this->post(route('register.store'), $this->signup + ['invitation' => $invite->id])->assertSessionHasNoErrors();
    expect(Referral::sole()->referral_link_id)->toBe($referral->id)
        ->and(DB::table('marketing_visits')->whereNotNull('registered_at')->sole()->campaign_link_id)->toBe($this->link->id);
    $this->assertDatabaseHas('marketing_visits', ['source' => 'member', 'medium' => 'referral', 'user_id' => null]);
});

test('unconfigured referrers are grouped without retaining their host or query', function () {
    $page = route('employers');
    $this->get($page);
    $this->get($page, ['Referer' => 'https://www.google.com/search?q=private']);
    $this->get($page, ['Referer' => 'https://m.facebook.com/post']);
    $this->get($page, ['Referer' => 'https://notfacebook.com/private?email=private']);
    $this->assertDatabaseCount('marketing_visits', 4);
    $this->actingAs($this->admin)->get($this->index)->assertOk()
        ->assertSee('direct / none')->assertSee('facebook / social')->assertSee('google / organic')
        ->assertSee('other / referral')->assertDontSee('notfacebook');
});

test('visit cohorts count first real publications and submissions once, with a separate previous period', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    foreach ([[$candidate, 'candidate'], [$owner, 'employer'], [null, null]] as [$user, $role]) {
        DB::table('marketing_visits')->insert([
            'source' => 'linkedin', 'medium' => 'social', 'campaign_link_id' => $this->link->id,
            'created_at' => now()->subDays($user ? 1 : 7), 'visit_key' => hash('sha256', (string) $role),
            'registered_at' => $user?->created_at, 'role' => $role, 'user_id' => $user?->id,
        ]);
    }
    $url = $this->index.'?days=7&campaign='.$this->campaign->id;
    JobListing::factory()->remote()->for($company)->create(['apply_url' => 'https://carbizjobs.invalid/sample', 'first_published_at' => now()]);
    $this->actingAs($this->admin)->get($url)->assertOk()->assertViewHas('totals', fn ($t) => $t['posts'] === 0);
    foreach ([1, 2] as $i) {
        $listing = JobListing::factory()->remote()->for($company)->create(['first_published_at' => now()]);
        ApplicationSubmission::forceCreate([
            'job_listing_id' => $listing->id, 'user_id' => $candidate->id, 'owner_id' => $owner->id,
            'job_title' => 'Private role', 'company_name' => 'Private business', 'applicant' => ['name' => 'Private applicant'],
        ]);
    }
    $report = $this->get($url)->assertOk()->assertDontSee($owner->email)->assertDontSee('Private applicant');
    expect($report->viewData('totals'))->toMatchArray([
        'visits' => 2, 'signups' => 2, 'employers' => 1, 'candidates' => 1, 'posts' => 1, 'applications' => 1, 'rate' => 100.0,
    ])->and($report->viewData('previous')['visits'])->toBe(1)
        ->and($report->viewData('comparisons')->sole()['posts'])->toBe(1);
});

test('expired entries are not claimed and scheduled cleanup drops old visits', function () {
    $this->get($this->url);
    $this->travel(30)->days();
    $this->post(route('register.store'), $this->signup)->assertSessionHasNoErrors();
    expect(DB::table('marketing_visits')->sole()->user_id)->toBeNull();
    $this->travel(150)->days();
    collect(Schedule::events())->firstWhere('description', 'listing-events:prune')->run(app());
    $this->assertDatabaseCount('marketing_visits', 0);
});
