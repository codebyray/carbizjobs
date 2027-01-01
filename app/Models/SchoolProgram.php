<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'credential', 'months', 'format', 'description', 'url'])]
final class SchoolProgram extends Model {}
