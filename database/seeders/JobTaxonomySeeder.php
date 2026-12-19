<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class JobTaxonomySeeder extends Seeder
{
    private const DEPARTMENTS = [
        'Sales' => ['Vehicle Sales', 'Internet Sales', 'Sales Management'],
        'Service' => ['Service Advisor', 'Service Management', 'Warranty'],
        'Technicians' => ['Automotive Technician', 'Diesel Technician', 'Lube Technician', 'EV Technician'],
        'Parts' => ['Parts Counter', 'Parts Management', 'Parts Delivery'],
        'Finance & Insurance' => ['F&I Management', 'F&I Support'],
        'Management' => ['General Management', 'Fixed Operations', 'Regional Management'],
        'BDC & Customer Relations' => ['Business Development', 'Customer Relations'],
        'Accounting & Office' => ['Accounting', 'Title & Registration', 'Office Administration'],
        'Collision & Body Shop' => ['Body Repair', 'Paint', 'Estimating'],
        'Detail & Lot' => ['Detailing', 'Lot Operations'],
        'Marketing & Technology' => ['Marketing', 'IT & Systems'],
        'Wholesale & Inventory' => ['Vehicle Acquisition', 'Inventory Control'],
        'Fleet & Commercial' => ['Fleet Sales', 'Commercial Operations'],
        'Other Automotive' => ['Other Automotive'],
    ];

    private const TYPES = ['Full Time', 'Part Time', 'Contract', 'Temporary', 'Internship', 'Other'];

    public function run(): void
    {
        DB::transaction(function (): void {
            $sort = 0;
            foreach (self::DEPARTMENTS as $name => $categories) {
                $slug = Str::slug($name);
                $department = Department::updateOrCreate(['slug' => $slug], [
                    'name' => $name,
                    'sort_order' => ++$sort,
                ]);

                foreach ($categories as $index => $category) {
                    JobCategory::updateOrCreate(['slug' => Str::slug($category)], [
                        'department_id' => $department->id,
                        'name' => $category,
                        'sort_order' => $index + 1,
                    ]);
                }
            }

            foreach (self::TYPES as $index => $name) {
                EmploymentType::updateOrCreate(['slug' => Str::slug($name)], [
                    'name' => $name,
                    'sort_order' => $index + 1,
                ]);
            }
        });
    }
}
