<?php

use App\Models\Employer;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\State;
use App\Models\ZipCode;

test('mobile visitors can drill down from the location directory to a local department and listing', function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]', 'latitude' => 33.91, 'longitude' => -117.18]);
    JobListing::factory()->published()->create();

    visit('/jobs/locations')->on()->mobile()
        ->click('a[href$="/jobs/in/california"]')
        ->assertSee('Automotive jobs in California')
        ->click('aside a[href$="/jobs/in/california/moreno-valley"]')
        ->click('aside a[href$="/jobs/department/technicians/in/california/moreno-valley"]')
        ->assertPathIs('/jobs/department/technicians/in/california/moreno-valley')
        ->assertSee('Get job alerts')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.regional-card h2 a[href*="/jobs/"]')
        ->assertSee('Job overview')
        ->assertNoJavaScriptErrors();
});

test('mobile visitors can narrow a category by city and take those filters to the full board', function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]', 'latitude' => 33.91, 'longitude' => -117.18]);
    JobListing::factory()->published()->create(['title' => 'Local shop technician']);
    JobListing::factory()->published()->create(['title' => 'Other sales opening', 'job_category_id' => JobCategory::whereSlug('vehicle-sales')->sole()->id]);

    visit('/jobs/in/california')->on()->mobile()
        ->click('aside a[href$="/jobs/category/automotive-technician/in/california"]')
        ->assertSee('Automotive Technician jobs in California')
        ->click('aside a[href$="/jobs/category/automotive-technician/in/california/moreno-valley"]')
        ->assertSee('Automotive Technician jobs in Moreno Valley, CA')
        ->assertSee('Local shop technician')->assertDontSee('Other sales opening')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Search all sources')
        ->assertPathIs('/jobs/category/automotive-technician')
        ->assertQueryStringHas('location', 'Moreno Valley, CA')
        ->assertQueryStringHas('radius', '0')
        ->assertSee('Local shop technician')->assertDontSee('Other sales opening')
        ->assertNoJavaScriptErrors();
});

test('visitors can broaden a city search without losing the department or location', function () {
    State::insert(['code' => 'CO', 'name' => 'Colorado']);
    ZipCode::insert(['code' => '80202', 'state_code' => 'CO', 'city' => 'Denver', 'aliases' => '[]', 'latitude' => 39.75, 'longitude' => -104.99]);
    foreach ([
        ['Service Advisor', 'service-advisor', 'Front Range Auto', 25, 34],
        ['Parts Counter Specialist', 'parts-counter', 'Northline Motors', 24, 32],
        ['Diesel Technician', 'diesel-technician', 'Rocky Mountain Fleet', 35, 48],
        ['Automotive Technician', 'automotive-technician', 'Summit Motor Group', 32, 48],
    ] as [$title, $category, $company, $min, $max]) {
        JobListing::factory()->published()->for(Employer::factory()->active()->state(['name' => $company]), 'employer')->create([
            'city' => 'Denver', 'state_code' => 'CO', 'zip_code' => '80202', 'title' => $title,
            'job_category_id' => JobCategory::whereSlug($category)->sole()->id,
            'pay_basis' => 'hourly', 'pay_min_cents' => $min * 100, 'pay_max_cents' => $max * 100,
        ]);
    }

    visit('/jobs/in/colorado/denver')
        ->assertSee('4 openings')
        ->click('aside a[href$="/jobs/department/technicians/in/colorado/denver"]')
        ->assertSee('2 openings')
        ->click('Search all sources')
        ->assertPathIs('/jobs/department/technicians')
        ->assertQueryStringHas('location', 'Denver, CO')
        ->assertSee('Diesel Technician')
        ->assertDontSee('Front Range Auto')
        ->assertNoJavaScriptErrors();
});
