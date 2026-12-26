<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ChatActivity;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use App\Models\Conversation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Auth\Access\AuthorizationException;

class User extends Authenticatable
{
    private ?array $managementPermissionCache = null;
    protected $appends = ['avatar_url'];

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path
            ? url(\Illuminate\Support\Facades\Storage::disk('public')->url($this->avatar_path))
            : null;
    }

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected static function booted(): void
    {
        static::deleting(function (self $user): void {
            if ($user->isProtectedSystemAccount()) {
                throw new AuthorizationException('Không thể xóa tài khoản hệ thống ID 1.');
            }
        });
    }

    public function activityNotifications(): MorphMany
    {
        return $this->notifications()->where('type', '!=', ChatActivity::class)
            ->where(fn ($query) => $query->whereNull('data->type')->orWhere('data->type', '!=', 'chat'));
    }

    public function unreadActivityNotifications(): MorphMany
    {
        return $this->activityNotifications()->whereNull('read_at');
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'avatar_path',
        'email_verified_at',
        'role',
        'is_deleted',
        'is_system_admin',
        'can_manage_campuses',
        'can_manage_locations',
        'can_manage_manager_accounts',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_deleted' => 'boolean',
            'is_system_admin' => 'boolean',
            'can_manage_campuses' => 'boolean',
            'can_manage_locations' => 'boolean',
            'can_manage_manager_accounts' => 'boolean',
        ];
    }

    public function reportedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'reporter_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'staff_categories', 'staff_id', 'category_id')->withTimestamps();
    }

    public function campuses(): BelongsToMany
    {
        return $this->belongsToMany(Campus::class)->withTimestamps();
    }

    public static function managersForCampus(?int $campusId): \Illuminate\Database\Eloquent\Builder
    {
        return static::query()->where('role', 'admin')->where('is_deleted', false)
            ->where(function ($query) use ($campusId) {
                $query->whereHas('campuses', fn ($campuses) => $campuses
                    ->where('campuses.is_active', true)->where('campuses.id', $campusId))
                    ->orWhereDoesntHave('campuses');
            });
    }

    public function accessibleCampusIds(): \Illuminate\Support\Collection
    {
        if ($this->role === 'admin' && $this->is_system_admin) {
            return Campus::where('is_active', true)->pluck('id');
        }
        return $this->campuses()->where('is_active', true)->pluck('campuses.id');
    }

    public function accessRoles(): BelongsToMany
    {
        return $this->belongsToMany(AccessRole::class, 'access_role_user');
    }

    public function isProtectedSystemAccount(): bool
    {
        return (int) $this->getKey() === 1;
    }

    public function canAccessPermission(string $slug): bool
    {
        if (! in_array($this->role, ['admin', 'staff'], true)) return false;
        if ($slug === 'access.manage' && ! $this->is_system_admin) return false;
        $slugs = $this->managementPermissionSlugs();
        if (in_array($slug, $slugs, true)) return true;
        if ($this->role !== 'admin') return false;
        $adminEquivalent = [
            'work.dashboard.view' => 'dashboard.view',
            'work.ticket.view' => 'ticket.view',
            'work.ticket.update' => 'ticket.assign',
            'work.schedule.view' => 'schedule.view',
        ];
        return isset($adminEquivalent[$slug]) && in_array($adminEquivalent[$slug], $slugs, true);
    }

    public function managementPermissionSlugs(): array
    {
        if ($this->managementPermissionCache !== null) return $this->managementPermissionCache;
        if (! in_array($this->role, ['admin', 'staff'], true)) return $this->managementPermissionCache = [];
        if ($this->is_system_admin) return $this->managementPermissionCache = AccessPermission::pluck('slug')->all();
        $slugs = $this->accessRoles()->where('audience', $this->role)->with('permissions:id,slug')->get()
            ->flatMap(fn ($role) => $role->permissions->pluck('slug'))->unique();
        foreach (['campus.' => 'can_manage_campuses', 'location.' => 'can_manage_locations', 'manager.' => 'can_manage_manager_accounts'] as $prefix => $flag) {
            if ($this->role === 'admin' && $this->getAttribute($flag)) $slugs = $slugs->merge(AccessPermission::where('slug', 'like', $prefix.'%')->where('slug', '!=', 'manager.delete')->pluck('slug'));
        }
        $implies = [
            'dashboard.view' => [],
            'ticket.view' => ['ticket.assign', 'ticket.close', 'ticket.reject', 'ticket.reopen'],
            'schedule.view' => ['schedule.cancel', 'ticket.assign'],
            'location.view' => ['location.add', 'location.edit', 'location.delete'],
            'campus.view' => ['campus.add', 'campus.edit', 'campus.status', 'campus.delete'],
            'team.view' => ['staff.add', 'staff.edit', 'staff.status', 'manager.edit', 'manager.status', 'manager.delete', 'access.assign', 'ticket.assign'],
            'user.view' => ['user.edit', 'user.status'],
            'category.view' => ['category.add', 'category.edit', 'category.delete', 'staff.add', 'staff.edit'],
        ];
        foreach ($implies as $view => $actions) {
            if ($slugs->intersect($actions)->isNotEmpty()) $slugs = $slugs->push($view);
        }
        return $this->managementPermissionCache = $slugs->reject(fn ($slug) => $slug === 'access.manage')->unique()->values()->all();
    }

    public function hasManagementPermission(string $permission): bool
    {
        return $this->role === 'admin' && ($this->is_system_admin || (bool) $this->getAttribute($permission));
    }

    public function canManageCampusMember(self $member): bool
    {
        if ($this->role === 'admin' && $this->is_system_admin) return true;
        $memberCampusIds = $member->campuses()->pluck('campuses.id')->map(fn ($id) => (int) $id);
        return $memberCampusIds->isNotEmpty() && $memberCampusIds->diff($this->accessibleCampusIds())->isEmpty();
    }

    public function canDeleteManager(self $member): bool
    {
        return $this->role === 'admin' && $member->role === 'admin'
            && ! $member->isProtectedSystemAccount() && ! $member->is($this)
            && $this->canAccessPermission('manager.delete') && $this->canManageCampusMember($member)
            && (! $member->is_system_admin || $this->is_system_admin);
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class)
            ->withPivot('last_read_at')
            ->withTimestamps();
    }
}
