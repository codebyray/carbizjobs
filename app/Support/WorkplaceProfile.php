<?php

namespace App\Support;

use App\Models\Employer;
use Illuminate\Validation\Rule;

final class WorkplaceProfile
{
    public const CLIMATES = [
        'both' => 'Heated and air-conditioned',
        'heated' => 'Heated only',
        'cooled' => 'Air-conditioned only',
        'neither' => 'No heating or air conditioning',
    ];

    public const FEATURES = [
        'Equipment and tools' => [
            'lifts' => 'Vehicle lifts',
            'alignment' => 'Alignment rack',
            'diagnostics' => 'Diagnostic scan tools',
            'oem_software' => 'OEM diagnostic software',
            'adas' => 'ADAS calibration equipment',
            'ev' => 'EV and hybrid service equipment',
            'specialty_tools' => 'Shop-provided specialty tools',
            'tool_storage' => 'Secure tool storage',
        ],
        'Training and certifications' => [
            'manufacturer_training' => 'Manufacturer training',
            'paid_training' => 'Paid training time',
            'ase_support' => 'ASE exam reimbursement',
            'certification_support' => 'Certification assistance',
            'mentoring' => 'Mentorship',
            'apprenticeship' => 'Apprenticeships',
        ],
        'Uniforms and amenities' => [
            'uniforms' => 'Uniforms provided',
            'laundry' => 'Uniform laundry service',
            'lockers' => 'Employee lockers',
            'break_room' => 'Break room',
            'showers' => 'Showers',
            'parking' => 'Employee parking',
        ],
    ];

    public const COUNTS = ['service_bays' => 'Service bays', 'technicians' => 'Technicians'];

    public const NOTES = ['equipment_notes' => 'Equipment details', 'training_notes' => 'Training details'];

    public static function rules(string $root): array
    {
        $features = array_keys(array_merge(...array_values(self::FEATURES)));

        return [
            $root => ['sometimes', 'array:service_bays,technicians,climate,features,equipment_notes,training_notes'],
            "$root.service_bays" => ['nullable', 'integer', 'between:0,9999'],
            "$root.technicians" => ['nullable', 'integer', 'between:0,9999'],
            "$root.climate" => ['nullable', 'string', Rule::in(array_keys(self::CLIMATES))],
            "$root.features" => ['sometimes', 'array', 'list', 'max:'.count($features)],
            "$root.features.*" => ['required', 'string', Rule::in($features)],
            "$root.equipment_notes" => ['nullable', 'string', 'max:300'],
            "$root.training_notes" => ['nullable', 'string', 'max:300'],
        ];
    }

    // Only affirmative selections are stored. An omitted count is distinct from zero.
    public static function normalize(array $input): ?array
    {
        $data = array_filter($input, filled(...));
        foreach (self::COUNTS as $key => $label) {
            if (isset($data[$key])) {
                $data[$key] = (int) $data[$key];
            }
        }
        if (isset($data['features'])) {
            $data['features'] = array_values(array_unique($data['features']));
        }

        return $data ?: null;
    }

    public static function facts(?array $profile, bool $includeEmpty = false): array
    {
        $facts = [];
        foreach (self::COUNTS as $key => $label) {
            $facts[$label] = isset($profile[$key]) ? number_format($profile[$key]) : null;
        }
        $facts['Shop climate'] = self::CLIMATES[$profile['climate'] ?? ''] ?? null;
        $selected = array_flip($profile['features'] ?? []);
        foreach (self::FEATURES as $label => $options) {
            $facts[$label] = implode(' · ', array_intersect_key($options, $selected));
        }
        foreach (self::NOTES as $key => $label) {
            $facts[$label] = $profile[$key] ?? null;
        }

        return $includeEmpty ? $facts : array_filter($facts, filled(...));
    }

    public static function photoLabel(Employer $company, array $photo): ?string
    {
        $tag = $photo['site'] ?? null;
        if ($tag === 'main') {
            return 'Main workplace';
        }

        return $tag ? collect($company->career_locations)->firstWhere('id', '===', $tag)['name'] ?? null : null;
    }

    // Only use photos passed through the career page media access check.
    public static function profiles(Employer $company, array $photos = []): array
    {
        $tagged = [];
        foreach ($photos as $index => $photo) {
            if (isset($photo['site'])) {
                $tagged[$photo['site']][$index] = $photo;
            }
        }
        $sites = self::sites($company, $tagged);
        $facts = self::facts($company->workplace_profile);
        if ($facts || isset($tagged['main'])) {
            array_unshift($sites, [
                'title' => 'Main workplace',
                'place' => implode(', ', array_filter([$company->city, $company->state_code])),
                'facts' => $facts, 'photos' => $tagged['main'] ?? [],
            ]);
        }

        return $sites;
    }

    // Never pass the location ZIP or the raw editor payload to a public comparison.
    public static function sites(Employer $company, ?array $tagged = null): array
    {
        $sites = [];
        foreach ($company->career_locations ?? [] as $position => $site) {
            $facts = self::facts($site['workplace'] ?? null);
            $photos = $tagged[$site['id'] ?? ''] ?? [];
            if ($facts || $photos) {
                $card = ['title' => $site['name'], 'place' => $site['city'].', '.$site['state'], 'facts' => $facts, 'photos' => $photos];
                if ($tagged !== null) {
                    $card['anchor'] = 'facilities-'.($position + 1);
                }
                $sites[] = $card;
            }
        }

        return $sites;
    }
}
