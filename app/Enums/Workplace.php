<?php

namespace App\Enums;

enum Workplace: string
{
    case Onsite = 'onsite';
    case Hybrid = 'hybrid';
    case Remote = 'remote';
}
