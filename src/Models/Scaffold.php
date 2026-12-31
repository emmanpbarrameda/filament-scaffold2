<?php

namespace Emmanpbarrameda\FilamentScaffold2\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/******
 * ! src/Models/Scaffold.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold placeholder model (no table)
 * - Filament resources need a model; there is no table behind this one
 * - CreateScaffold returns `new Scaffold` and never saves it
 * ******/
class Scaffold extends Model
{
    use HasFactory;
}
