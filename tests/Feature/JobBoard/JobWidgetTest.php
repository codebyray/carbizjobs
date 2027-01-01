<?php

use App\Enums\LinkType;
use App\Models\Employer;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\User;
use App\Services\ListingEvents;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Summit Motors', 'job_widget_id' => (string) Str::uuid(),
    ]);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create();
    $this->edit = route('employer.companies.widget', $this->company);
    $this->preview = route('employer.companies.widget.preview', $this->company);
    $this->widget = route('jobs.widget', $this->company->job_widget_id);
});

test('only an approved owner can preview, enable and revoke the widget and previous codes stay revoked', function () {
    $this->get($this->edit)->assertRedirect();
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $this->get($this->edit)->assertForbidden();
    $this->get($this->preview)->assertForbidden();
    $this->put($this->edit, ['enabled' => 0])->assertForbidden();

    $this->actingAs($this->owner)->get(route('employer.companies.index'))->assertSee('Embed jobs');
    $this->get($this->edit)->assertOk()->assertSee('Copy embed code')->assertSee($this->widget);
    $this->get($this->preview)->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertSee($this->job->title)->assertDontSee('via=widget');
    $this->put($this->edit, ['enabled' => 'invalid'])->assertSessionHasErrors('enabled');
    $this->put($this->edit, ['enabled' => 1])->assertRedirect($this->edit);
    $this->get($this->widget)->assertSee('Summit Motors');
    $this->put($this->edit, ['enabled' => 0])->assertRedirect($this->edit);
    $this->get($this->edit)->assertSee('Enable embedding')->assertDontSee('Copy embed code');
    $this->put($this->edit, ['enabled' => 1])->assertSessionHasNoErrors();
    $this->get($this->widget)->assertDontSee('Summit Motors')->assertDontSee($this->job->title);
    $this->get(route('jobs.widget', $this->company->refresh()->job_widget_id))->assertSee($this->job->title);
    $this->company->forceFill(['status' => 'pending'])->save();
    $this->get($this->edit)->assertForbidden();
    $this->put($this->edit, ['enabled' => 1])->assertForbidden();
});

test('the public embed is a stateless, non-indexed document with no access to account data', function () {
    $this->actingAs($this->owner);
    $this->get($this->company->publicUrl())->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    $response = $this->get($this->widget.'?layout=cards&accent=dd33cc')->assertOk()
        ->assertHeaderMissing('X-Frame-Options')->assertHeaderMissing('Set-Cookie')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertSee('Summit Motors')->assertSee('Remote')->assertSee('Full Time')->assertSee('jobs cards')
        ->assertSee('#dd33cc')->assertSee($this->job->publicUrl('widget'))->assertDontSee($this->job->apply_url)
        ->assertDontSee($this->owner->email)->assertDontSee('csrf-token')->assertDontSee('<script', false);
    expect($response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'", 'frame-ancestors *');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $this->get($this->widget.'?accent=red%3Bbackground%3Aurl%28evil%29&layout[]=cards&size=900&page[]=2')
        ->assertOk()->assertDontSee('evil')->assertDontSee('jobs cards')->assertViewHas('jobs', fn ($jobs) => $jobs->perPage() === 6);
    $this->assertDatabaseCount('listing_events', 0);
    $this->assertDatabaseCount('marketing_visits', 0);
});

test('the embed follows live public inventory, visibility between openings and account moderation', function () {
    JobListing::factory()->remote()->published()->create(['title' => 'Another company']);
    JobListing::factory()->remote()->for($this->company)->create(['title' => 'Unpublished']);
    JobListing::factory()->remote()->published()->for($this->company)->create(['title' => 'Private role', 'is_confidential' => true]);
    $this->get($this->widget)->assertSee($this->job->title)->assertDontSee('Another company')->assertDontSee('Unpublished')->assertDontSee('Private role');
    $this->job->forceFill(['title' => 'Master Technician'])->save();
    $this->get($this->widget)->assertSee('Master Technician');
    $this->travelTo($this->job->expires_at->addMinute());
    $this->get($this->widget)->assertDontSee('Master Technician')->assertDontSee('Summit Motors')->assertSee('No positions available');
    $this->company->forceFill(['keep_careers_live' => true])->save();
    $this->get($this->widget)->assertSee('Summit Motors')->assertSee('No matching openings')->assertDontSee('Private role');
    $this->owner->forceFill(['status' => 'suspended'])->save();
    $this->get($this->widget)->assertDontSee('Summit Motors');
    $this->owner->forceFill(['status' => 'active'])->save();
    $this->company->forceFill(['status' => 'suspended'])->save();
    $this->get($this->widget)->assertDontSee('Summit Motors');
});

test('department and presentation choices persist through bounded pagination', function () {
    JobListing::factory()->remote()->published()->for($this->company)->count(3)->create();
    JobListing::factory()->remote()->published()->for($this->company)->create([
        'title' => 'Parts Counter', 'job_category_id' => JobCategory::whereSlug('parts-counter')->sole()->id,
    ]);
    $page = $this->get($this->widget.'?size=3&department=technicians&accent=123abc&layout=cards')
        ->assertSee('4 open positions')->assertDontSee('Parts Counter')->assertSee('Next')->viewData('jobs');
    $this->get($page->nextPageUrl())->assertSee('4 open positions')->assertSee('Previous')->assertSee('jobs cards')
        ->assertSee('#123abc')->assertDontSee('Parts Counter')->assertViewHas('jobs', fn ($jobs) => $jobs->count() === 1);
});

test('embedded referrals reach marketing and listing analytics after a job click', function () {
    $this->get($this->widget)->assertOk();
    $this->assertDatabaseCount('marketing_visits', 0);
    $out = route('jobs.out', ['direct', $this->job->id, 'via' => 'widget']);
    $this->get($this->job->publicUrl('widget'))->assertOk()->assertSee($out);
    $this->get($out)->assertRedirect($this->job->apply_url);
    $this->assertDatabaseHas('marketing_visits', ['source' => 'widget', 'medium' => 'referral']);
    foreach (['view', 'click'] as $event) {
        $this->assertDatabaseHas('listing_events', ['source' => 'widget', 'event' => $event, 'job_listing_id' => $this->job->id]);
    }
    $this->actingAs($this->owner)->get(route('employer.analytics'))->assertSee('Embedded job listings');
});

test('widget attribution follows a guest through Quick Apply and expires after seven days', function () {
    $this->job->forceFill(['link_type' => LinkType::OnSite])->save();
    $user = User::factory()->create()->assignRole('candidate');
    $this->get($this->job->publicUrl('widget'))->assertOk();
    $apply = route('candidate.submissions.create', $this->job);
    $this->actingAs($user)->get($apply)->assertOk();
    $this->post($apply, ['version' => $this->job->applicationVersion($user), 'consent' => 1,
        'experience' => 'Trained in electric vehicle repair.', 'published_at' => $this->job->published_at->timestamp])->assertSessionHasNoErrors();
    foreach (['apply_view', 'apply_start', 'apply_submit'] as $event) {
        $this->assertDatabaseHas('listing_events', ['source' => 'widget', 'event' => $event, 'job_listing_id' => $this->job->id]);
    }
    $this->travel(8)->days();
    expect(ListingEvents::applicationSource(request(), $this->job))->toBe('direct');
});
