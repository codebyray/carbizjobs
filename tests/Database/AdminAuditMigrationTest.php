<?php

use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Models\ModerationReview;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\InMemoryTestCase;

uses(InMemoryTestCase::class);

test('the audit migration preserves past decision dates and keeps unresolved reports out of the timeline', function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $admin = User::factory()->create()->assignRole('admin');
    $migration = require database_path('migrations/2026_12_20_000017_centralize_admin_audit_log.php');
    $migration->down();
    $company = Employer::factory()->active()->create();
    $job = JobListing::factory()->published()->for($company)->create(['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null]);
    $date = now()->subDays(14);
    ModerationReview::forceCreate(['employer_id' => $company->id, 'job_listing_id' => $job->id,
        'reviewer_id' => $admin->id, 'previous_status' => 'pending', 'status' => 'published', 'created_at' => $date]);
    JobReport::forceCreate(['report_key' => str_repeat('a', 64), 'reason' => 'expired', 'resolution' => 'dismissed',
        'reviewed_at' => $date, 'reviewed_by' => null]);
    JobReport::forceCreate(['report_key' => str_repeat('b', 64), 'reason' => 'other']);
    $migration->up();
    $this->assertDatabaseCount('admin_audit_events', 2);
    $event = AdminAuditEvent::whereAction('job-publish')->sole();
    expect($event->created_at->equalTo($date))->toBeTrue()->and($event->actor_id)->toBe($admin->id)
        ->and($event->subject_id)->toBe($job->id);
    $this->actingAs($admin->fresh())->get(route('admin.audit.index'))->assertSee('Former administrator')->assertSee('Report dismissed')->assertSee('Job published');
    $this->get(route('admin.audit.show', $event))->assertSee(route('admin.listings.show', $job));
});
