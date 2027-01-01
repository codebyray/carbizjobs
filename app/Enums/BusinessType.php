<?php

namespace App\Enums;

enum BusinessType: string
{
    case Dealership = 'dealership';
    case Repair = 'repair';
    case Collision = 'collision';
    case Parts = 'parts';
    case Tires = 'tires';
    case Detailing = 'detailing';
    case Fleet = 'fleet';
    case Manufacturing = 'manufacturing';
    case School = 'school';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Dealership => 'Dealership',
            self::Repair => 'Auto repair & service',
            self::Collision => 'Collision & body shop',
            self::Parts => 'Parts & accessories',
            self::Tires => 'Tires & wheels',
            self::Detailing => 'Detailing & car wash',
            self::Fleet => 'Fleet & transportation',
            self::Manufacturing => 'Manufacturing',
            self::School => 'Trade school',
            self::Other => 'Other automotive',
        };
    }
}
