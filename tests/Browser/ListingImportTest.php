<?php

use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Route;

test('an employer can upload a mixed CSV and confirm only ready drafts on a phone', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Summit Motors']);
    $this->actingAs($owner);
    $path = sys_get_temp_dir().'/jobs-'.Str::uuid().'.csv';
    file_put_contents($path, "title,category,employment_type,workplace,link_type,apply_url\n"
        ."Parts Specialist,Parts Counter,Full Time,remote,apply,https://example.com/jobs/parts\n"
        ."Sales Advisor,Vehicle Sales,Full Time,remote,quick_apply,\n"
        ."Sales Advisor,Vehicle Sales,Full Time,remote,quick_apply,\n"
        ."Office Clerk,unknown,Full Time,remote,apply,\n");
    // Pest's LaravelHttpServer leaves multipart fields and files empty. Check the real
    // browser payload before populating those two fields from this test fixture.
    Route::matched(function (RouteMatched $event) use ($company, $path) {
        if (! $event->route->named('employer.imports.preview') || $event->request->files->has('csv')) {
            return;
        }

        $body = $event->request->getContent();
        expect($body)->toContain("name=\"employer_id\"\r\n\r\n".$company->id."\r\n")
            ->toContain('name="csv"; filename="'.basename($path).'"')
            ->toContain(file_get_contents($path));
        $event->request->merge(['employer_id' => $company->id]);
        $event->request->files->set('csv', new UploadedFile($path, basename($path), 'text/csv', test: true));
    });

    try {
        $page = visit('/jobs/import')->on()->mobile()
            ->assertSee('Download sample CSV')
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
            ->attach('csv', $path)
            ->press('Preview jobs')
            ->assertSee('Matches row 3')
            ->assertSee('Choose a current job category')
            ->assertSee('Download error report')
            ->check('Show skipped rows only')
            ->assertDontSee('Parts Specialist')
            ->assertSee('Office Clerk')
            ->uncheck('Show skipped rows only')
            ->assertSee('Parts Specialist')
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
            ->press('Import 2 drafts')
            ->assertSeeIn('dialog[open]', 'Summit Motors')
            ->press('Cancel');

        expect($company->jobListings()->count())->toBe(0);
        $page->press('Import 2 drafts')
            ->click('dialog[open] footer .primary')
            ->assertSeeIn('.portal-toast', '2 drafts created')
            ->assertSee('Imported jobs')
            ->assertDontSee('Office Clerk')
            ->click('Parts Specialist')
            ->assertSee('Listing preview')
            ->assertNoJavaScriptErrors();

        expect($company->jobListings()->where('status', ListingStatus::Draft)->count())->toBe(2);
    } finally {
        unlink($path);
    }
});
