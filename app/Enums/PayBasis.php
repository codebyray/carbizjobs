<?php

namespace App\Enums;

enum PayBasis: string
{
    case Hourly = 'hourly';
    case Annual = 'annual';
    case FlatRate = 'flat_rate';
    case Commission = 'commission';
    case BasePlusCommission = 'base_plus_commission';
}
