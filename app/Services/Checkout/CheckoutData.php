<?php

namespace App\Services\Checkout;

/** What the customer typed in the checkout form (already validated). */
final readonly class CheckoutData
{
    public function __construct(
        public string $email,
        public string $name,
        public string $countryCode,
        public ?string $company = null,
        public ?string $vatNumber = null,
        public ?string $street = null,
        public ?string $postalCode = null,
        public ?string $city = null,
        public ?string $poNumber = null,
        public ?string $discountCode = null,
    ) {}

    /** The billing fields as Customer attributes. */
    public function billing(): array
    {
        return [
            'name' => $this->name,
            'company' => $this->company,
            'vat_number' => $this->vatNumber,
            'country_code' => $this->countryCode,
            'street' => $this->street,
            'postal_code' => $this->postalCode,
            'city' => $this->city,
            'po_number' => $this->poNumber,
        ];
    }
}
