<?php

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['name' => 'California', 'code' => 'CA']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Valley Motors', 'city' => 'Moreno Valley', 'state_code' => 'CA', 'zip_code' => '92555',
        'address' => '123 Private Street', 'phone' => '555-333-9999', 'website' => 'https://valleymotors.example.com',
        'description' => 'A family-run garage', 'culture' => 'Monthly <script>workshops</script>',
        'benefits' => "Tool allowance\r\nHealth insurance\nTool allowance",
    ]);
    $this->url = $this->company->publicUrl();
    $this->preview = route('employer.companies.preview', $this->company);
    $this->update = route('employer.companies.update', $this->company);
});

test('public profiles use unique stable addresses independent of internal identifiers', function () {
    expect($this->url)->toBe('https://carbizjobs.test/companies/valley-motors');
    $this->company->update(['name' => 'Valley Group']);
    expect($this->company->refresh()->publicUrl())->toBe($this->url);
    $this->company->delete();
    $duplicate = Employer::factory()->create(['name' => 'Valley Motors!']);
    expect($duplicate->profile_slug)->toBe('valley-motors-2')
        ->and(Employer::factory()->create(['name' => 'Create'])->profile_slug)->not->toBe('create')
        ->and(Employer::factory()->create(['name' => '!!!'])->profile_slug)->toBe('employer');
});

test('profiles link to named live openings and keep private data out of HTML and metadata', function () {
    $job = JobListing::factory()->published()->for($this->company)->create([
        'title' => 'Diagnostic lead', 'pay_min_cents' => 3200, 'pay_max_cents' => 4900, 'pay_basis' => 'hourly',
    ]);
    $private = JobListing::factory()->published()->for($this->company)->create(['title' => 'Private manager', 'is_confidential' => true]);
    JobListing::factory()->published()->for($this->company)->create(['title' => 'Old opening', 'published_at' => now()->subDays(35)]);
    JobListing::factory()->published()->for($this->company)->create(['title' => 'Future job', 'published_at' => now()->addDay()]);
    JobListing::factory()->for($this->company)->create(['title' => 'Unpublished role']);
    JobListing::factory()->published()->create(['title' => 'Unrelated opening']);

    $response = $this->get($this->url.'?ref=shared')->assertOk()->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('rel="canonical" href="'.$this->url.'"', false)->assertSee('data-copy-profile', false)
        ->assertSee('Moreno Valley, CA')->assertSee($this->company->website)->assertSee('A family-run garage')
        ->assertSee('Monthly <script>workshops</script>')->assertDontSee('<script>workshops</script>', false)
        ->assertSee('Health insurance')->assertSee('$32 – $49 / hr')->assertSee($job->publicUrl())
        ->assertDontSee('JobPosting')->assertDontSee($this->owner->email)->assertDontSee($this->company->address)
        ->assertDontSee($this->company->phone)->assertDontSee('92555')->assertDontSee($job->apply_url)
        ->assertDontSee($private->title)->assertDontSee('Old opening')->assertDontSee('Future job')
        ->assertDontSee('Unpublished role')->assertDontSee('Unrelated opening')->assertViewHas('jobs', fn ($jobs) => $jobs->total() === 1);
    expect(substr_count($response->getContent(), 'Tool allowance'))->toBe(1);
    $this->assertDatabaseCount('listing_views', 0);
    $this->assertDatabaseCount('job_clicks', 0);
    $this->get(route('home'))->assertOk()->assertSee($this->url);
    $this->get($job->publicUrl())->assertOk()->assertSee($this->url);
    $this->get($private->publicUrl())->assertOk()->assertDontSee($this->url)->assertDontSee($this->company->name);
    $this->get(route('sitemap'))->assertSee($this->url);
    $this->get('https://app.carbizjobs.test/companies/valley-motors')->assertNotFound();
});

test('only confidential jobs never reveal the employer through the board, sitemap or profile', function () {
    $job = JobListing::factory()->published()->for($this->company)->create(['is_confidential' => true]);
    $this->get($this->url)->assertNotFound();
    $this->get(route('home'))->assertOk()->assertDontSee($this->url)->assertDontSee($this->company->name);
    $this->get(route('sitemap'))->assertSee($job->publicUrl())->assertDontSee($this->url);
    $this->actingAs($this->owner)->get($this->preview)->assertOk()->assertDontSee($job->title);
});

test('a live profile disappears on suspension, removal or expiration', function () {
    $job = JobListing::factory()->published()->for($this->company)->create();
    $this->get($this->url)->assertOk();
    foreach ([EmployerStatus::Pending, EmployerStatus::Rejected, EmployerStatus::Suspended] as $status) {
        $this->company->forceFill(['status' => $status])->save();
        $this->get($this->url)->assertNotFound();
        $this->get(route('sitemap'))->assertDontSee($this->url);
    }
    $this->company->forceFill(['status' => EmployerStatus::Active])->save();
    $this->get($this->url)->assertOk();
    $this->travel(31)->days();
    $this->get($this->url)->assertNotFound();
    $this->travelBack();
    $job->delete();
    $this->get($this->url)->assertNotFound();
    $this->company->delete();
    $this->get($this->url)->assertNotFound();
});

test('only the verified owner can preview unpublished profiles and preview pages cannot be indexed', function () {
    $this->get($this->url)->assertNotFound();
    $this->get($this->preview)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->preview)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->preview)->assertForbidden();
    $this->actingAs($this->owner)->get(route('employer.companies.index'))->assertOk()->assertSee($this->preview);
    $this->get($this->preview)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Private preview')->assertDontSee('data-copy-profile', false);
    $this->get($this->url)->assertNotFound();
});

test('website changes return the company to review and unsafe addresses cannot be published', function () {
    JobListing::factory()->published()->for($this->company)->create();
    $this->actingAs($this->owner);
    $this->put($this->update, ['name' => $this->company->name, 'website' => 'javascript:alert(1)'])
        ->assertSessionHasErrors('website');
    $this->get($this->url)->assertOk()->assertSee($this->company->website);
    $this->put($this->update, ['name' => $this->company->name, 'website' => 'https://new.example.com'])
        ->assertSessionHasNoErrors();
    expect($this->company->refresh()->status)->toBe(EmployerStatus::Pending);
    $this->get($this->url)->assertNotFound();
    $this->get($this->preview)->assertOk()->assertSee('https://new.example.com');
});

test('profile pagination uses distinct canonical pages and rejects empty pages', function () {
    JobListing::factory()->published()->for($this->company)->count(13)->create();
    $this->get($this->url)->assertOk()->assertSee('?page=2#openings', false);
    $this->get($this->url.'?page=2')->assertOk()->assertSee('rel="canonical" href="'.$this->url.'?page=2"', false)
        ->assertViewHas('jobs', fn ($jobs) => $jobs->count() === 1);
    $this->get($this->url.'?page=3')->assertNotFound();
    $this->get($this->url.'?page=0')->assertNotFound();
});

test('employer uploads are validated and replacing or removing covers triggers review and cleans up files', function () {
    Storage::fake('public');
    JobListing::factory()->published()->for($this->company)->create();
    $this->actingAs($this->owner)->get(route('employer.companies.index'))->assertOk()->assertSee($this->url);
    $fields = ['name' => 'Valley Motors', 'website' => $this->company->website, 'zip_code' => '92555', 'benefits' => 'Dental', 'culture' => 'Mentoring'];
    $this->put($this->update, $fields + ['cover' => UploadedFile::fake()->image('tiny.jpg', 200, 150)])
        ->assertSessionHasErrors('cover');
    $this->put($this->update, $fields + ['cover' => UploadedFile::fake()->create('cover.svg', 10, 'image/svg+xml')])
        ->assertSessionHasErrors('cover');
    $this->put($this->update, $fields + ['profile_slug' => 'redirect', 'cover_path' => 'wrong.jpg'])->assertSessionHasNoErrors();
    $this->get($this->url)->assertOk()->assertSee('Dental')->assertSee('Mentoring')->assertDontSee('wrong.jpg');
    $this->put($this->update, $fields + ['cover' => UploadedFile::fake()->image('shop.jpg', 1200, 360)])->assertSessionHasNoErrors();
    $old = $this->company->refresh()->cover_path;
    Storage::disk('public')->assertExists($old);
    expect($this->company->status)->toBe(EmployerStatus::Pending);
    $this->get($this->url)->assertNotFound();
    $this->get($this->preview)->assertSee($this->company->coverUrl());
    $this->put($this->update, $fields + ['cover' => UploadedFile::fake()->image('new.jpg', 1200, 360)])->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing($old);
    $current = $this->company->refresh()->cover_path;
    $this->company->forceFill(['status' => EmployerStatus::Active])->save();
    $this->get($this->url)->assertOk()->assertSee($this->company->coverUrl());
    $this->put($this->update, $fields + ['remove_cover' => 1])->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing($current);
    expect($this->company->refresh()->cover_path)->toBeNull()->and($this->company->status)->toBe(EmployerStatus::Pending);
});
