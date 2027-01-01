<details class="min-w-0 text-sm wrap-anywhere">
    <summary class="em-link cursor-pointer">Optional automotive fields</summary>
    <div class="mt-2 grid gap-2">
        <p>Use | between entries in ase_certifications, manufacturer_certifications, vehicle_brands and specialties. Put optional credentials in preferred_ase_certifications or preferred_manufacturer_certifications. Each field accepts up to 20 entries of 80 characters each.</p>
        <p>For job qualifications use required_skills, preferred_skills, required_specialties, preferred_specialties, required_equipment and preferred_equipment. Separate entries with | and choose one priority per item. The specialties field describes the shop.</p>
        <p>Set experience_years to 0–60 and guaranteed_hours to 1–168 per week. Use flat_rate for pay_basis if applicable.</p>
        <p>For work_schedule use {{ implode(', ', array_keys(\App\Support\AutomotiveDetails::SCHEDULES)) }}.</p>
        <p>For weekends use {{ implode(', ', array_keys(\App\Support\AutomotiveDetails::WEEKENDS)) }}.</p>
        <p>Enter annual tool_allowance and uniform_allowance plus any one-time sign_on_bonus in whole dollars.</p>
        <p>Use yes or no for paid_training, certification_reimbursement and relocation_assistance. Leave unknown values blank.</p>
    </div>
</details>
