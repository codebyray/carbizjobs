<?php

namespace App\Enums;

enum PromotionType: string
{
    case Highlighted = 'highlighted';
    case Featured = 'featured';
    case Bump = 'bump';
}
