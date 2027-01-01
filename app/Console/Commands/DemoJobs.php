<?php

namespace App\Console\Commands;

use App\Enums\BusinessType;
use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\PromotionType;
use App\Models\Employer;
use App\Models\EmploymentType;
use App\Models\ExternalJob;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobSource;
use App\Models\User;
use App\Models\ZipCode;
use App\Support\AutomotiveDetails;
use App\Support\DemoEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoJobs extends Command
{
    protected $signature = 'jobs:demo {--remove : Remove only the sample job data} {--details-only : Add automotive details to blank demo jobs without refreshing them} {--profiles-only : Fill missing example company details without refreshing jobs}';

    protected $description = 'Load or remove the sample job board listings';

    public const OWNER = 'preview@carbizjobs.invalid';

    public const SOURCE = 'cbj-local-preview';

    private const JOBS = [
        // Title, employer, ZIP, category, pay range in dollars, placement, optional work setting and job type.
        ['Automotive Technician', 'Summit Motor Group', '80202', 'automotive-technician', 32, 48, 'featured'],
        ['Service Advisor', 'Pacific Coast Auto', '92101', 'service-advisor', 65000, 95000, 'featured'],
        ['Automotive Sales Consultant', 'Apex Automotive', '78701', 'vehicle-sales', 75000, 125000, 'featured'],
        ['Parts Manager', 'Northline Motors', '98101', 'parts-management', 82000, 98000, 'featured'],
        ['Finance Manager', 'Canyon Auto Group', '85004', 'fi-management', 100000, 145000, 'featured'],
        ['Service Manager', 'Blue Ridge Motors', '28202', 'service-management', 90000, 135000, 'standard'],
        ['F&I Manager', 'Canyon Auto Group', '85004', 'fi-management', 110000, 170000, 'highlighted'],
        ['Parts Counter Specialist', 'Northline Motors', '98101', 'parts-counter', 24, 32, 'standard'],
        ['Collision Repair Technician', 'Lakefront Automotive', '60601', 'body-repair', 35, 50, 'standard'],
        ['Internet Sales Manager', 'Silverline Auto', '90001', 'internet-sales', 90000, 120000, 'standard', 'hybrid'],
        ['Automotive Detailer', 'Apex Automotive', '78701', 'detailing', 18, 24, 'standard', 'onsite', 'part-time'],
        ['Customer Relations Specialist', 'Summit Motor Group', null, 'customer-relations', 21, 28, 'standard', 'remote'],
        ['Warranty Administrator', 'Pacific Coast Auto', '92101', 'warranty', 22, 29, 'standard', 'hybrid', 'contract'],
        ['Diesel Technician', 'Lone Star Fleet', '75201', 'diesel-technician', 36, 49, 'external'],
        ['Service Advisor', 'Coastline Motors', '33130', 'service-advisor', 60000, 88000, 'external'],
        ['Sales Manager', 'Evergreen Auto Group', '97201', 'sales-management', 98000, 145000, 'external'],
        ['Title Clerk', 'Southbank Motors', '37201', 'title-registration', 20, 27, 'external'],
    ];

    private const DETAILS = [
        'automotive-technician' => [
            'ase_certifications' => ['A5', 'A6'], 'experience_years' => 2, 'guaranteed_hours' => 35,
            'vehicle_brands' => ['Ford', 'Lincoln'], 'specialties' => ['Brakes', 'Electrical diagnostics'],
            'work_schedule' => 'day', 'weekends' => 'rotating', 'tool_allowance' => 600,
            'paid_training' => true, 'certification_reimbursement' => true, 'sign_on_bonus' => 2000,
        ],
        'service-advisor' => [
            'experience_years' => 1, 'work_schedule' => 'day', 'weekends' => 'saturday',
            'manufacturer_certifications' => ['Toyota Certified Service Advisor'], 'vehicle_brands' => ['Toyota'],
            'relocation_assistance' => true, 'paid_training' => true,
        ],
        'body-repair' => [
            'experience_years' => 3, 'guaranteed_hours' => 40, 'work_schedule' => 'four_tens',
            'weekends' => 'none', 'specialties' => ['Collision repair', 'Refinishing'],
            'tool_allowance' => 800, 'sign_on_bonus' => 3000, 'relocation_assistance' => true,
        ],
        'detailing' => [
            'experience_years' => 0, 'guaranteed_hours' => 20, 'work_schedule' => 'evening',
            'program_type' => 'trainee', 'program_months' => 3, 'mentorship' => true,
            'advancement_path' => 'Train alongside a senior detailer, then take on your own vehicles.',
            'weekends' => 'occasional', 'uniform_allowance' => 150, 'paid_training' => true,
        ],
        'customer-relations' => [
            'experience_years' => 0, 'work_schedule' => 'flexible', 'weekends' => 'none', 'paid_training' => true,
        ],
    ];

    public function handle(): int
    {
        if (! DemoEnvironment::enabled() && ! app()->environment('testing')) {
            $this->error('Demo jobs are only available in local, dev, staging and tests.');

            return self::FAILURE;
        }

        if ($this->option('details-only')) {
            $count = DB::transaction(fn () => $this->fillDetails());
            $this->info("Added automotive details to $count sample listings.");

            return self::SUCCESS;
        }

        DB::transaction(function (): void {
            if ($this->option('remove')) {
                $this->removeSamples();
            } else {
                if (! $this->option('profiles-only')) {
                    $this->seedSamples();
                }
                $this->seedProfile();
            }
        });

        $this->info($this->option('remove') ? 'Removed sample listings.' : 'Loaded sample listings.');

        return self::SUCCESS;
    }

    private function fillDetails(): int
    {
        $count = 0;
        foreach (self::JOBS as [$title, $company, , $category, , , $placement]) {
            if ($placement === 'external' || ! isset(self::DETAILS[$category])) {
                continue;
            }
            $key = 'cbj-example-'.Str::slug($company.' '.$title);
            $job = JobListing::whereSlug($key)->where('apply_url', 'https://carbizjobs.invalid/'.$key)
                ->where('title', $title)->whereHas('employer.user', fn ($user) => $user->whereEmail(self::OWNER))
                ->whereNull(AutomotiveDetails::FIELDS)->lockForUpdate()->first();
            if ($job) {
                $job->timestamps = false;
                $job->fill(self::DETAILS[$category])->saveQuietly();
                $count++;
            }
        }

        return $count;
    }

    private function seedSamples(): void
    {
        $owner = User::firstOrCreate(['email' => self::OWNER], ['name' => 'Local preview', 'password' => Str::random(64)]);
        $source = JobSource::whereSlug(self::SOURCE)->first() ?? (new JobSource)->forceFill(['slug' => self::SOURCE]);
        $source->forceFill(['name' => 'Auto Careers Network', 'is_enabled' => true])->save();

        foreach (self::JOBS as $i => $row) {
            [$title, $company, $zip, $category, $min, $max, $placement] = $row;
            $place = $zip ? ZipCode::findOrFail($zip) : null;
            $posted = now()->subHours([1, 3, 5, 25, 44, 2, 4, 9, 18, 26, 33, 49, 70, 6, 15, 30, 47][$i]);
            $key = 'cbj-example-'.Str::slug($company.' '.$title);
            $attributes = [
                'title' => $title,
                'summary' => match ($category) {
                    'automotive-technician', 'diesel-technician' => 'Diagnose vehicle issues, complete repairs and road-test vehicles before returning them to customers.',
                    'service-advisor' => 'Welcome customers, explain repair estimates and coordinate appointments with the service team.',
                    'vehicle-sales', 'internet-sales', 'sales-management' => 'Help customers compare vehicles, arrange test drives and follow up on new inquiries.',
                    'parts-management', 'parts-counter' => 'Source the right parts for each repair and keep the service department stocked.',
                    'fi-management' => 'Walk buyers through financing options and prepare accurate purchase paperwork.',
                    'customer-relations' => 'Respond to customer inquiries, schedule appointments and follow up after service visits.',
                    'body-repair' => 'Assess collision damage and restore body panels to manufacturer specifications.',
                    'detailing' => 'Prepare vehicles for delivery with interior cleaning and exterior detailing.',
                    'warranty' => 'Review repair orders and submit warranty claims to manufacturers.',
                    'title-registration' => 'Prepare title transfers and track registrations for newly purchased vehicles.',
                    default => 'Lead the service team, plan daily shop capacity and support technicians on complex repairs.',
                },
                'job_category_id' => JobCategory::whereSlug($category)->sole()->id,
                'employment_type_id' => EmploymentType::whereSlug($row[8] ?? 'full-time')->sole()->id,
                'city' => $place?->city, 'state_code' => $place?->state_code, 'zip_code' => $zip,
                'workplace' => $row[7] ?? 'onsite',
                'apply_url' => 'https://carbizjobs.invalid/'.$key,
                'pay_min_cents' => $min * 100, 'pay_max_cents' => $max * 100,
                'pay_basis' => $min < 100 ? 'hourly' : 'annual',
                'published_at' => $posted, 'expires_at' => $posted->addDays(30),
            ];

            if ($placement === 'external') {
                $job = $source->externalJobs()->where('external_id', $key)->first() ?? new ExternalJob;
                $source->externalJobs()->save($job->forceFill($attributes + [
                    'company_name' => $company, 'external_id' => $key, 'source_url' => $attributes['apply_url'], 'last_seen_at' => now(),
                ]));

                continue;
            }

            $slug = 'cbj-example-'.Str::slug($company);
            $employer = $owner->employers()->whereSlug($slug)->first() ?? new Employer;
            $owner->employers()->save($employer->forceFill([
                'name' => $company, 'slug' => $slug, 'status' => EmployerStatus::Active,
                'logo_path' => is_file(public_path('images/demo/'.$slug.'.svg')) ? 'demo/'.$slug.'.svg' : null,
            ]));
            $job = $employer->jobListings()->whereSlug($key)->first() ?? new JobListing;
            if (! $job->exists) {
                $job->fill(self::DETAILS[$category] ?? []);
            }
            $employer->jobListings()->save($job->forceFill($attributes + ['slug' => $key, 'status' => ListingStatus::Published]));

            if ($placement !== 'standard') {
                $order = $job->orders()->where('checkout_id', $key)->first() ?? new JobOrder;
                $job->orders()->save($order->forceFill([
                    'type' => PromotionType::from($placement), 'amount_cents' => 0,
                    'user_id' => $owner->id, 'checkout_id' => $key, 'paid_at' => $posted,
                ]));
                $promotion = $order->promotion()->firstOrNew([]);
                $order->promotion()->save($promotion->forceFill(['starts_at' => $posted, 'ends_at' => $job->expires_at]));
            }
        }
    }

    private function seedProfile(): void
    {
        $types = [
            'summit-motor-group' => BusinessType::Dealership,
            'pacific-coast-auto' => BusinessType::Repair,
            'apex-automotive' => BusinessType::Dealership,
            'northline-motors' => BusinessType::Parts,
            'canyon-auto-group' => BusinessType::Dealership,
            'blue-ridge-motors' => BusinessType::Repair,
            'lakefront-automotive' => BusinessType::Collision,
            'silverline-auto' => BusinessType::Dealership,
        ];
        $companies = Employer::whereHas('user', fn ($query) => $query->whereEmail(self::OWNER))
            ->where('slug', 'like', 'cbj-example-%')->get()->keyBy('slug');
        foreach ($types as $slug => $type) {
            $example = $companies->get('cbj-example-'.$slug);
            if ($example && ! $example->business_type) {
                $example->update(['business_type' => $type]);
            }
        }

        $company = $companies->get('cbj-example-summit-motor-group');
        if (! $company) {
            return;
        }

        $company->description ??= 'Summit Motor Group is a Denver dealership with a full-service repair shop. Our service advisors, technicians and customer care team help drivers across the Front Range.';
        $company->culture ??= 'New technicians work alongside a senior tech on diagnostic jobs. We set aside time each week for hands-on training in the shop.';
        $company->benefits ??= "Paid ASE certification training\nAnnual tool allowance\nMedical and dental coverage\nPaid time off";
        if (! $company->zip_code && ! $company->city && ! $company->state_code && ($zip = ZipCode::find('80202'))) {
            $company->fill(['zip_code' => $zip->code, 'city' => $zip->city, 'state_code' => $zip->state_code]);
        }
        if ($company->isDirty()) {
            $company->save();
        }
    }

    private function removeSamples(): void
    {
        $owner = User::whereEmail(self::OWNER)->first();
        if ($owner) {
            $owner->jobOrders()->where('checkout_id', 'like', 'cbj-example-%')->delete();
            foreach ($owner->employers()->withTrashed()->where('slug', 'like', 'cbj-example-%')->get() as $employer) {
                $employer->jobListings()->withTrashed()->where('slug', 'like', 'cbj-example-%')
                    ->where('apply_url', 'like', 'https://carbizjobs.invalid/%')->forceDelete();
                if (! $employer->jobListings()->withTrashed()->exists()) {
                    $employer->forceDelete();
                }
            }
            if (! $owner->employers()->withTrashed()->exists() && ! $owner->jobOrders()->exists() && ! $owner->hasVerifiedEmail()) {
                $owner->delete();
            }
        }

        $source = JobSource::whereSlug(self::SOURCE)->first();
        if ($source) {
            $source->externalJobs()->where('external_id', 'like', 'cbj-example-%')->delete();
            if (! $source->externalJobs()->exists()) {
                $source->delete();
            }
        }
    }
}
