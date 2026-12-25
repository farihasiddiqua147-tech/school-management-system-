<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class School extends Model
{
    protected $fillable = ['name', 'slug', 'email', 'phone', 'country_code', 'currency', 'locale', 'timezone', 'logo_path', 'cover_path', 'grading_scheme', 'status'];

    protected function casts(): array
    {
        return ['grading_scheme' => 'array'];
    }

    public function users(): HasMany { return $this->hasMany(User::class); }
    public function subscription(): HasOne { return $this->hasOne(Subscription::class); }
    public function students(): HasMany { return $this->hasMany(Student::class); }
}
