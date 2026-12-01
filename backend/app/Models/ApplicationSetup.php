<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApplicationSetup extends Model
{
    protected $table = 'application_setup';

    protected $fillable = ['setup_completed_at'];

    protected function casts(): array
    {
        return ['setup_completed_at' => 'datetime'];
    }
}
