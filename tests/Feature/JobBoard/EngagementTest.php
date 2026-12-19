<?php

use App\Enums\PromotionType;
use App\Enums\Workplace;
use App\Models\ExternalJob;
use App\Models\JobClick;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobPromotion;
use App\Models\SavedJob;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed(JobTaxonomySeeder::class);
    $this->remote = ['workplace' => Workplace::Remote, 'state_code' => null, 'zip_code' => null, 'city' => null];
});

test('a promotion requires a paid order, a live listing and an active time window', function () {
    $job = JobListing::factory()->published()->create($this->remote);
    $order = new JobOrder;
    $order->type = PromotionType::Featured;
    $order->amount_cents = 1900;
    $order->user()->associate($job->employer->user);
    $job->orders()->save($order);

    $promotion = new JobPromotion;
    $promotion->starts_at = now()->addDay();
    $promotion->ends_at = now()->addDays(8);
    $order->promotion()->save($promotion);

    expect($job->promotions()->sole()->is($promotion))->toBeTrue()
        ->and(JobPromotion::active()->exists())->toBeFalse();

    $this->travel(1)->day();
    expect(JobPromotion::active()->exists())->toBeFalse();

    $order->paid_at = now();
    $order->save();
    expect(JobListing::promoted(PromotionType::Featured)->sole()->is($job))->toBeTrue()
        ->and(JobListing::promoted(PromotionType::Highlighted)->exists())->toBeFalse();

    $job->delete();
    expect(JobPromotion::active()->exists())->toBeFalse();
    $job->restore();
    expect(JobPromotion::active()->exists())->toBeTrue();

    $order->refunded_at = now();
    $order->save();
    expect(JobPromotion::active()->exists())->toBeFalse();

    $order->refunded_at = null;
    $order->save();
    $this->travel(7)->days();
    expect(JobPromotion::active()->exists())->toBeFalse()
        ->and(JobListing::visible()->exists())->toBeTrue();

    $job->forceDelete();
    expect($order->fresh()->job_listing_id)->toBeNull()
        ->and($order->fresh()->amount_cents)->toBe(1900);
});

test('clicks, saves and alerts retain their relationships and deletion rules', function () {
    $user = User::factory()->create();
    $direct = JobListing::factory()->published()->create($this->remote);
    $external = ExternalJob::factory()->create($this->remote);

    foreach ([$direct, $external] as $job) {
        $click = new JobClick(['utm_campaign' => 'weekly']);
        $click->user()->associate($user);
        $job->clicks()->save($click);

        $saved = new SavedJob;
        $saved->user()->associate($user);
        $job->saves()->save($saved);
    }

    $alert = $user->jobAlerts()->create(['name' => 'Nearby jobs', 'filters' => ['zip' => '00501', 'miles' => 25]]);
    expect($user->jobClicks()->count())->toBe(2)
        ->and($user->savedJobs()->count())->toBe(2)
        ->and($alert->fresh()->filters['zip'])->toBe('00501')
        ->and($direct->clicks()->sole()->jobListing->is($direct))->toBeTrue()
        ->and($external->saves()->sole()->externalJob->is($external))->toBeTrue();

    $user->delete();
    expect(SavedJob::count())->toBe(0)
        ->and(JobClick::whereNull('user_id')->count())->toBe(2);
    $this->assertDatabaseCount('job_alerts', 0);
});

test('clicks and saves must reference exactly one listing', function () {
    $click = new JobClick;
    expect(fn () => $click->save())->toThrow(InvalidArgumentException::class);

    $saved = new SavedJob;
    $saved->job_listing_id = 1;
    $saved->external_job_id = 1;
    expect(fn () => $saved->save())->toThrow(InvalidArgumentException::class);
});

test('a listing can only be saved once per account', function () {
    $job = JobListing::factory()->create($this->remote);
    $saved = new SavedJob;
    $saved->user()->associate(User::factory()->create());
    $job->saves()->save($saved);

    expect(fn () => $saved->replicate()->save())->toThrow(QueryException::class);
});
