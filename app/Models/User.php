<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Same as the column default, so a just-created customer reads "memory on" too. */
    protected $attributes = ['fulla_memory' => true];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'fulla_memory',
        'name',
        'username',
        'email',
        'phone',
        'password',
        'image',
        'avatar_path',
        'role',
        'is_active',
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
    
    public function shops()
    {
        return $this->hasMany(Shop::class);
    }

    public function agentProfiles()
    {
        return $this->hasMany(Agent::class);
    }

    public function distributorProfiles()
    {
        return $this->hasMany(Distributor::class);
    }

    public function distributorMarketerProfiles()
    {
        return $this->hasMany(DistributorMarketer::class);
    }

    public function employeePermissions()
    {
        return $this->hasMany(EmployeePermission::class);
    }

    public function restaurantDriver()
    {
        return $this->hasOne(RestaurantDriver::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isShopOwner(): bool
    {
        return $this->role === 'shop_owner';
    }

    public function isAgent(): bool
    {
        return $this->role === 'agent';
    }

    public function isDistributor(): bool
    {
        return $this->role === 'distributor';
    }

    public function isMarketer(): bool
    {
        return $this->role === 'marketer';
    }

    public function isPromoter(): bool { return $this->role === 'promoter'; }

    public function isCustomer(): bool { return $this->role === 'customer'; }

    /** Community accounts that collect loyalty points: customers and promoters. */
    public function earnsPoints(): bool { return in_array($this->role, ['customer', 'promoter'], true); }

    public function loyaltyEntries() { return $this->hasMany(LoyaltyPointEntry::class); }

    protected static function booted(): void
    {
        // Every community account gets an @username; one is made from the email when none was chosen.
        static::creating(function (User $user) {
            if (! $user->username && $user->earnsPoints() && $user->email) {
                $user->username = \App\Services\CommunityUsername::generate($user->email, $user->name);
            }
        });
    }

    // Community avatar: uploaded photo, or the name's first letter on a color derived from the name.
    public function avatarUrl(): ?string
    {
        // Served through a route so photos work even where the public/storage link can't be created (shared hosting).
        return $this->avatar_path ? route('community.avatar.show', ['user' => $this->id, 'v' => substr(md5($this->avatar_path), 0, 8)]) : null;
    }

    public function avatarInitial(): string
    {
        return mb_strtoupper(mb_substr(trim((string) $this->name), 0, 1)) ?: '?';
    }

    public function avatarColor(): string
    {
        $palette = ['#7151a5', '#b5577b', '#3f7f8c', '#c0773a', '#5a7d3c', '#4f63a8', '#9a4f9e', '#a5544a'];

        return $palette[crc32(mb_strtolower(trim((string) $this->name))) % count($palette)];
    }
    public function promoterProfile() { return $this->hasOne(PromoterProfile::class); }

    public function isEmployee(): bool
    {
        return $this->role === 'employee';
    }

    public function isRestaurantDriver(): bool
    {
        return $this->role === 'restaurant_driver';
    }

    public function hasAssignedPermissions(): bool
    {
        // An empty distributor grant list means no access, not legacy defaults.
        if ($this->isEmployee() || $this->isDistributor()) {
            return true;
        }

        if (! ($this->isShopOwner() || $this->isAgent() || $this->isDistributor() || $this->isMarketer())) {
            return false;
        }

        if ($this->relationLoaded('employeePermissions')) {
            return $this->employeePermissions->isNotEmpty();
        }

        return $this->employeePermissions()->exists();
    }

    public function permissionKeys(): array
    {
        if (! ($this->isEmployee() || $this->isShopOwner() || $this->isAgent() || $this->isDistributor() || $this->isMarketer())) {
            return [];
        }

        return $this->employeePermissions()
            ->pluck('permission')
            ->all();
    }

    public function hasEmployeePermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->hasAssignedPermissions()) {
            return false;
        }

        $loadedPermissions = $this->relationLoaded('employeePermissions')
            ? $this->employeePermissions->pluck('permission')->all()
            : null;

        return $loadedPermissions
            ? in_array($permission, $loadedPermissions, true)
            : $this->employeePermissions()->where('permission', $permission)->exists();
    }

    public function canAccessRouteName(?string $routeName): bool
    {
        if ($this->isPromoter()) return in_array($routeName, ['dashboard', 'logout', 'lang.switch'], true) || str_starts_with($routeName ?? '', 'promoter.');
        if (! $routeName) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->hasAssignedPermissions()) {
            return true;
        }

        $alwaysAllowed = ['dashboard', 'logout', 'lang.switch', 'translations.suggest', 'admin.return-from-shop'];
        if (in_array($routeName, $alwaysAllowed, true)) {
            return true;
        }

        return $this->canAccessAnyRoute([$routeName]);
    }

    public function canAccessAnyRoute(array $routeNames): bool
    {
        if ($this->isPromoter()) return collect($routeNames)->contains(fn ($name) => $this->canAccessRouteName($name));
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->hasAssignedPermissions()) {
            return true;
        }

        $permissions = $this->relationLoaded('employeePermissions')
            ? $this->employeePermissions->pluck('permission')->all()
            : $this->permissionKeys();

        foreach (config('employee_permissions.groups', []) as $group) {
            foreach ($group['permissions'] ?? [] as $permission => $meta) {
                if (! in_array($permission, $permissions, true)) {
                    continue;
                }

                foreach ($meta['routes'] ?? [] as $allowedRoute) {
                    foreach ($routeNames as $routeName) {
                        if ($routeName === $allowedRoute) {
                            return true;
                        }

                        if (str_ends_with($allowedRoute, '*') && str_starts_with($routeName, rtrim($allowedRoute, '*'))) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    public function accessibleShopIds(): array
    {
        if ($this->isPromoter()) return [];
        if ($this->isSuperAdmin()) {
            return [];
        }

        $shopIds = $this->shops()->pluck('id');

        if ($this->isAgent()) {
            $agentShopIds = Agent::query()
                ->where(function ($query) {
                    $query->where('user_id', $this->id);

                    if ($this->email) {
                        $query->orWhere('email', $this->email);
                    }
                })
                ->pluck('shop_id');

            $shopIds = $shopIds->merge($agentShopIds);
        }

        if ($this->isDistributor()) {
            $distributorProfiles = Distributor::query()
                ->where(function ($query) {
                    $query->where('user_id', $this->id);

                    if ($this->email) {
                        $query->orWhere('email', $this->email);
                    }
                })
                ->get(['id', 'shop_id']);

            $shopIds = $shopIds
                ->merge($distributorProfiles->pluck('shop_id'))
                ->merge(
                    Shop::query()
                        ->whereIn('distributor_id', $distributorProfiles->pluck('id'))
                        ->pluck('id')
                );
        }

        if ($this->isMarketer()) {
            $marketerIds = DistributorMarketer::query()
                ->where(function ($query) {
                    $query->where('user_id', $this->id);

                    if ($this->email) {
                        $query->orWhere('email', $this->email);
                    }
                })
                ->pluck('id');

            $marketerShopIds = Shop::query()
                ->whereIn('distributor_marketer_id', $marketerIds)
                ->pluck('id');

            $shopIds = $shopIds->merge($marketerShopIds);
        }

        return $shopIds
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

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
            'is_active' => 'boolean',
            'fulla_memory' => 'boolean',
        ];
    }

    /** What Fulla remembers about this customer. */
    public function fullaMemories(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CustomerMemory::class);
    }
}
