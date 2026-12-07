<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\User;
use App\Services\Vat\VatNumber;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Billing details the customer keeps up to date themselves (VAT and PO number on the
 * invoice were 15% of support mail). Changes apply to the next invoice; issued invoices
 * keep their snapshot. The e-mail address is the login and is changed through support.
 */
class AccountProfile extends Component
{
    public string $name = '';

    public string $company = '';

    public string $vat_number = '';

    public string $country_code = '';

    public string $street = '';

    public string $postal_code = '';

    public string $city = '';

    public string $po_number = '';

    public bool $saved = false;

    public function mount(): void
    {
        $customer = $this->customer();
        foreach (['name', 'company', 'vat_number', 'country_code', 'street', 'postal_code', 'city', 'po_number'] as $field) {
            $this->{$field} = $customer === null ? '' : (string) ($customer->{$field} ?? '');
        }
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255', 'required_with:vat_number'],
            'vat_number' => ['nullable', 'string', 'max:20'],
            'country_code' => ['required', 'string', 'size:2'],
            'street' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:255'],
            'po_number' => ['nullable', 'string', 'max:100'],
        ]);

        $data = array_map(fn ($value) => is_string($value) && trim($value) === '' ? null : $value, $data);
        $data['vat_number'] = VatNumber::normalise($data['vat_number']);
        $data['country_code'] = strtoupper((string) $data['country_code']);

        /** @var User $user */
        $user = auth()->user();
        $customer = $this->customer() ?? new Customer(['user_id' => $user->id, 'email' => $user->email]);
        $customer->fill($data)->save();   // a changed VAT number is checked with VIES again at the next invoice

        $this->saved = true;
    }

    public function render(): View
    {
        return view('livewire.account-profile');
    }

    private function customer(): ?Customer
    {
        $user = auth()->user();

        return $user instanceof User ? $user->customer : null;
    }
}
