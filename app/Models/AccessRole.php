<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AccessRole extends Model
{
    protected $fillable = ['name', 'description', 'audience'];
    protected function casts(): array { return ['is_protected' => 'boolean']; }
    public function permissions(): BelongsToMany { return $this->belongsToMany(AccessPermission::class, 'access_role_permission'); }
    public function users(): BelongsToMany { return $this->belongsToMany(User::class, 'access_role_user'); }
}
