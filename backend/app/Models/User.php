<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\DeliveryFailReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'phone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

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
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'cod_unlocked_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Đơn COD khách đã "bom": giao tới mà từ chối / không liên lạc được, hàng phải về kho.
     *
     * @return HasMany<Order, $this>
     */
    public function failedCodOrders(): HasMany
    {
        return $this->orders()
            ->where('status', OrderStatus::Cancelled)
            ->where('payment_method', PaymentMethod::Cod)
            ->whereIn('delivery_fail_reason', DeliveryFailReason::customerFault());
    }

    /**
     * Bom đủ số lần (shop.cod_max_failed) thì chỉ được chuyển khoản. Admin mở lại → chỉ đếm các lần sau mốc đó.
     */
    public function isCodBlocked(): bool
    {
        return $this->failedCodOrders()
            ->when($this->cod_unlocked_at, fn (Builder $q, $since) => $q->where('delivery_failed_at', '>', $since))
            ->count() >= (int) config('shop.cod_max_failed');
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /**
     * Sản phẩm trong danh sách yêu thích.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function wishlist(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'wishlists')->withTimestamps();
    }
}
