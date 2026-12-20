<?php

use App\Models\AdminAuditEvent;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\User;
use Database\Seeders\HelpCenterSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->topic = ['name' => 'Service jobs', 'description' => 'Find service roles', 'position' => 1, 'icon' => 'briefcase'];
    $this->guide = [
        'title' => 'Changing a radius', 'summary' => 'Narrow your job search.',
        'body' => "## Set your location\n\nChoose **25 miles** for your search.",
        'status' => 'draft', 'audience' => 'candidate', 'is_faq' => true,
    ];
});

test('public navigation, topics, FAQs, search and canonical article pages work without signing in', function () {
    $this->get(route('help.index'))->assertOk()->assertSee('preparing our first guides');
    $this->seed(HelpCenterSeeder::class);
    $guide = HelpArticle::whereSlug('apply-for-a-job')->firstOrFail();
    $this->get(route('employers'))->assertSee(route('help.index'));
    $this->get(route('help.index'))->assertOk()->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('How can we help?')->assertSee('Popular articles')->assertSee('Candidates')->assertSee('Employers')
        ->assertSee('How do I post a job for free?')->assertSee($guide->title)->assertSee($guide->category->publicUrl());
    $this->get($guide->category->publicUrl())->assertOk()->assertSee($guide->publicUrl())->assertDontSee('How do I post a job for free?');
    $this->get($guide->publicUrl())->assertOk()->assertSee('<link rel="canonical" href="'.$guide->publicUrl().'">', false)
        ->assertSee('track an application')->assertSee('Apply now')->assertSee('More help');
    $this->get(route('sitemap'))->assertSee($guide->publicUrl())->assertSee($guide->category->publicUrl())->assertSee(route('help.index'));
    $this->get(route('help.index', ['q' => 'ZIP radius']))->assertOk()->assertSee('automotive jobs near me')
        ->assertSee('noindex, follow')->assertHeader('X-Robots-Tag', 'noindex, follow');
    $this->get(route('help.index', ['audience' => 'candidate']))->assertSee($guide->title)->assertDontSee('How do I post a job for free?');
    $this->get(route('help.index', ['audience' => 'employer']))->assertSee('How do I post a job for free?')->assertDontSee($guide->title);
    $this->get(route('help.index', ['q' => '%_']))->assertSee('0 articles');
    $this->getJson(route('help.index', ['q' => ['x'], 'audience' => 'admin']))->assertJsonValidationErrors(['q', 'audience']);
});

test('only published guides appear in public lists, related articles, FAQs and sitemaps', function () {
    $category = HelpCategory::create($this->topic + ['slug' => 'service']);
    $hidden = HelpArticle::create($this->guide + ['slug' => 'hidden', 'help_category_id' => $category->id]);
    $this->get($category->publicUrl())->assertNotFound();
    $this->get($hidden->publicUrl())->assertNotFound();
    $this->get(route('sitemap'))->assertDontSee($category->publicUrl());
    $published = HelpArticle::create(['slug' => 'public', 'status' => 'published', 'title' => 'Public guide', 'help_category_id' => $category->id] + $this->guide);
    foreach (['draft', 'archived'] as $status) {
        $hidden->update(['status' => $status]);
        $this->get($hidden->publicUrl())->assertNotFound();
        foreach ([route('help.index'), route('help.index', ['q' => 'radius']), $category->publicUrl(), $published->publicUrl(), route('sitemap')] as $url) {
            $this->get($url)->assertOk()->assertDontSee($hidden->title)->assertDontSee($hidden->publicUrl());
        }
    }
});

test('views count once per session without changing editorial dates and the seeder preserves edits', function () {
    $this->seed(HelpCenterSeeder::class);
    $guide = HelpArticle::whereSlug('two-factor-authentication')->firstOrFail();
    $this->travel(1)->day();
    $this->get($guide->publicUrl())->assertOk();
    $this->get($guide->publicUrl())->assertOk();
    expect($guide->fresh()->views)->toBe(1)->and($guide->fresh()->updated_at->equalTo($guide->updated_at))->toBeTrue();
    $this->flushSession();
    $this->get($guide->publicUrl())->assertOk();
    expect($guide->fresh()->views)->toBe(2);
    $this->get(route('help.index'))->assertSeeInOrder(['Popular articles', $guide->title, 'Frequently asked questions']);
    $guide->update(['title' => 'Custom title', 'status' => 'archived']);
    $this->seed(HelpCenterSeeder::class);
    expect(HelpArticle::count())->toBe(14)->and(HelpCategory::count())->toBe(4)
        ->and($guide->fresh()->title)->toBe('Custom title')->and($guide->fresh()->status)->toBe('archived');
});

test('verified editors can create categories, preview safe drafts, publish, move and archive with audit history', function () {
    $this->actingAs($this->admin)->get(route('admin.help.index'))->assertOk()->assertSee('Create a category');
    $this->get(route('admin.help.categories.create'))->assertOk();
    $this->post(route('admin.help.categories.store'), $this->topic)->assertRedirect(route('admin.help.index'));
    $category = HelpCategory::sole();
    $this->get(route('admin.help.categories.edit', $category))->assertOk()->assertSee('Service jobs');
    $this->put(route('admin.help.categories.update', $category), ['revision' => 1, 'name' => 'Service advice'] + $this->topic)->assertSessionHas('notice');
    expect($category->fresh()->slug)->toBe('service-jobs');
    $this->get(route('admin.help.create'))->assertOk()->assertSee('Save article')->assertSee('data-confirm', false);
    $data = ['help_category_id' => $category->id] + $this->guide;
    $data['body'] .= "\n\n<script>alert(1)</script>\n\n[Bad](javascript:alert(1))";
    $this->post(route('admin.help.store'), $data)->assertSessionHas('notice');
    $article = HelpArticle::sole();
    $edit = route('admin.help.edit', $article);
    $this->get($edit)->assertOk()->assertSee('portal-toast')->assertSee('Preview saved version')
        ->assertSee('<strong>25 miles</strong>', false)->assertDontSee('<script>alert(1)', false);
    $this->get($article->publicUrl())->assertNotFound();
    $this->get(route('admin.help.index', ['status' => 'draft', 'q' => 'radius']))->assertOk()->assertSee($edit);
    $this->put($edit, ['revision' => 1, 'status' => 'published'] + $data)->assertRedirect($edit);
    $this->get($article->publicUrl())->assertOk()->assertDontSee('<script>alert(1)', false)->assertDontSee('javascript:', false);
    $this->put($edit, ['revision' => 1] + $data)->assertSessionHasErrors('revision');
    $other = HelpCategory::create(['slug' => 'other', 'name' => 'Other'] + $this->topic);
    $this->put($edit, ['revision' => 2, 'status' => 'published', 'help_category_id' => $other->id, 'title' => 'New title'] + $data)->assertSessionHas('notice');
    $this->get($article->publicUrl())->assertOk()->assertSee('New title')->assertSee($other->publicUrl());
    $this->put($edit, ['revision' => 3, 'status' => 'archived'] + $data)->assertSessionHas('notice');
    $this->get($article->publicUrl())->assertNotFound();
    $event = AdminAuditEvent::latest('id')->first();
    expect($event->action)->toBe('help-article-updated')->and($event->change_set['status'])->toBe(['published', 'archived']);
    $this->get(route('admin.audit.show', $event))->assertOk()->assertSee($edit)->assertDontSee('25 miles');
    $this->get(route('admin.audit.index', ['area' => 'Help Center', 'q' => 'Changing']))->assertOk()->assertSee('Changing a radius');
});

test('help management requires permission, verified staff access and validates content, category and slug', function () {
    $this->seed(HelpCenterSeeder::class);
    $article = HelpArticle::first();
    $this->get(route('admin.help.index'))->assertRedirect(route('login'));
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'users.view']);
    $this->actingAs($staff)->get(route('admin.help.index'))->assertForbidden();
    $this->post(route('admin.help.categories.store'), $this->topic)->assertForbidden();
    $this->put(route('admin.help.update', $article), $this->guide)->assertForbidden();
    $staff->givePermissionTo('help.manage');
    $this->actingAs($staff->fresh())->get(route('admin.help.index'))->assertOk()->assertSee('New article');
    $this->post(route('admin.help.store'), ['slug' => '../bad', 'status' => 'bad', 'help_category_id' => 999] + $this->guide)
        ->assertSessionHasErrors(['status', 'help_category_id']);
    foreach (['../bad', $article->slug] as $slug) {
        $this->post(route('admin.help.store'), ['slug' => $slug, 'help_category_id' => $article->help_category_id] + $this->guide)->assertSessionHasErrors('slug');
    }
    $this->post(route('admin.help.categories.store'), ['icon' => 'invalid'] + $this->topic)->assertSessionHasErrors('icon');
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get(route('admin.help.index'))->assertRedirect(route('verification.notice'));
    $this->assertDatabaseCount('admin_audit_events', 0);
});

test('guests can answer once per article, change their vote and see their selection after reload', function () {
    $this->seed(HelpCenterSeeder::class);
    $article = HelpArticle::first();
    $url = route('help.feedback', $article->slug);
    $this->get($article->publicUrl())->assertOk()->assertSee('Was this article helpful?')->assertSee($url)->assertViewHas('vote', null);
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    $this->travel(1)->minute();
    $this->postJson($url, ['helpful' => '1'])->assertOk()->assertJson(['helpful' => true]);
    $this->postJson($url, ['helpful' => '1'])->assertOk();
    $this->get($article->publicUrl())->assertViewHas('vote', true)->assertSee('value="1" aria-pressed="true"', false);
    $this->post($url, ['helpful' => '0'])->assertRedirect($article->publicUrl().'#article-feedback')->assertSessionHas('notice');
    $this->get($article->publicUrl())->assertViewHas('vote', false)->assertSee('value="0" aria-pressed="true"', false);
    expect($article->votes()->sole()->helpful)->toBeFalse()
        ->and($article->fresh()->updated_at->equalTo($article->updated_at))->toBeTrue();
    $this->postJson(route('help.feedback', HelpArticle::skip(1)->first()->slug), ['helpful' => true])->assertOk();
    $this->assertDatabaseCount('help_article_votes', 2);
});

test('signed-in votes follow the account and editors see the combined totals', function () {
    $this->seed(HelpCenterSeeder::class);
    $article = HelpArticle::first();
    $url = route('help.feedback', $article->slug);
    $this->postJson($url, ['helpful' => '0'])->assertOk();
    $this->actingAs(User::factory()->create())->postJson($url, ['helpful' => true])->assertOk();
    session()->regenerate();
    $this->get($article->publicUrl())->assertViewHas('vote', true);
    $this->postJson($url, ['helpful' => false])->assertOk();
    $this->actingAs(User::factory()->create())->postJson($url, ['helpful' => true])->assertOk();
    $this->assertDatabaseCount('help_article_votes', 3);
    $this->actingAs($this->admin)->get(route('admin.help.index'))->assertOk()->assertSee('1 helpful')->assertSee('2 not helpful');
    $this->get($article->publicUrl())->assertDontSee('2 not helpful');
});

test('invalid votes and feedback for unpublished articles are rejected', function () {
    $this->seed(HelpCenterSeeder::class);
    $article = HelpArticle::first();
    $url = route('help.feedback', $article->slug);
    $this->postJson($url, [])->assertJsonValidationErrors('helpful');
    $this->postJson($url, ['helpful' => 'maybe'])->assertJsonValidationErrors('helpful');
    foreach (['draft', 'archived'] as $status) {
        $article->update(compact('status'));
        $this->postJson($url, ['helpful' => true])->assertNotFound();
    }
    $this->assertDatabaseCount('help_article_votes', 0);
});
