<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The billing party: a person or a company. Its owner logs in as a User.
 *
 * @property int $id
 * @property ?int $user_id
 * @property string $email
 * @property ?string $name
 * @property ?string $company
 * @property ?string $vat_number
 * @property ?bool $vat_valid
 * @property ?Carbon $vat_checked_at
 * @property ?string $country_code
 * @property ?string $street
 * @property ?string $postal_code
 * @property ?string $city
 * @property ?string $po_number
 * @property ?Carbon $retention_warned_at
 * @property-read ?User $user
 */
#[Fillable(['user_id', 'email', 'name', 'company', 'vat_number', 'vat_valid', 'vat_checked_at', 'country_code', 'street', 'postal_code', 'city', 'po_number'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use Audited, HasFactory;

    /** A changed VAT number has not been checked yet: forget the old VIES answer (so 21% applies until it is). */
    protected static function booted(): void
    {
        static::saving(function (Customer $customer) {
            if ($customer->exists && $customer->isDirty('vat_number') && ! $customer->isDirty('vat_valid')) {
                $customer->vat_valid = null;
                $customer->vat_checked_at = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'vat_valid' => 'boolean',
            'vat_checked_at' => 'datetime',
            'retention_warned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** @return HasMany<CoursePurchase, $this> */
    public function coursePurchases(): HasMany
    {
        return $this->hasMany(CoursePurchase::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** E-mail is the identity: always trimmed and lower-case (the sheets had "Name@X.com "). */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }

    /** VAT numbers without spaces or dots, upper-case: "be 0712.345.678" -> "BE0712345678". */
    protected function vatNumber(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => blank($value) ? null : strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value)));
    }

    protected function countryCode(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => blank($value) ? null : strtoupper(trim($value)));
    }
}
