<?php

namespace App\Livewire;

use App\Enums\ProductType;
use App\Models\Course;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\AccountExists;
use App\Services\Checkout\CheckoutData;
use App\Services\Checkout\PlaceOrder;
use App\Services\Checkout\Pricing;
use App\Services\Payments\PaymentGateway;
use App\Services\Vat\VatCalculator;
use App\Services\Vat\VatCheckResult;
use App\Services\Vat\VatNumber;
use App\Services\Vat\VatNumberChecker;
use App\Support\Countries;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The order form that replaces the mailto button. Every field the old free-text mails forgot
 * (one order in three) is asked here, and the VAT is shown before paying.
 */
#[Layout('components.layouts.site')]
#[Title('Checkout')]
class Checkout extends Component
{
    public Product $product;

    public ?Course $course = null;

    public string $email = '';

    public string $name = '';

    public string $company = '';

    public string $vat_number = '';

    public string $country_code = 'BE';

    public string $street = '';

    public string $postal_code = '';

    public string $city = '';

    public string $po_number = '';

    public string $discount_code = '';

    public string $error = '';

    public bool $accountExists = false;

    public function mount(Product $product, Pricing $pricing): void
    {
        $this->product = $product;
        $courseSlug = request()->query('course');
        $this->course = is_string($courseSlug) ? Course::where('slug', $courseSlug)->first() : null;

        try {
            $pricing->assertBuyable($this->product, $this->course);
        } catch (DomainException $e) {
            abort(404, $e->getMessage());
        }

        $user = auth()->user();
        if ($user instanceof User) {
            $this->email = $user->email;
            $customer = $user->customer;
            $this->name = $customer->name ?? $user->name ?? '';
            if ($customer !== null) {
                $this->company = $customer->company ?? '';
                $this->vat_number = $customer->vat_number ?? '';
                $this->country_code = $customer->country_code ?? 'BE';
                $this->street = $customer->street ?? '';
                $this->postal_code = $customer->postal_code ?? '';
                $this->city = $customer->city ?? '';
                $this->po_number = $customer->po_number ?? '';
            }
        }
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255', 'required_with:vat_number'],
            'vat_number' => ['nullable', 'string', 'max:20'],
            'country_code' => ['required', 'string', 'size:2'],
            'street' => ['required', 'string', 'max:255'],
            'postal_code' => ['required', 'string', 'max:20'],
            'city' => ['required', 'string', 'max:255'],
            'po_number' => ['nullable', 'string', 'max:100'],
            'discount_code' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function submit(PlaceOrder $placeOrder, PaymentGateway $gateway): void
    {
        $this->email = mb_strtolower(trim($this->email));
        $this->validate();
        $this->error = '';
        $this->accountExists = false;

        // Ten orders per IP address per ten minutes: stops scripts that create fake orders,
        // or that test which e-mail addresses have an account.
        $key = 'checkout:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->error = 'Too many orders from your connection. Try again in '.ceil(RateLimiter::availableIn($key) / 60).' minutes.';

            return;
        }
        RateLimiter::hit($key, 600);

        $user = auth()->user();

        try {
            $order = $placeOrder->handle($this->product, $this->course, $this->data(), $user instanceof User ? $user : null);
        } catch (AccountExists $e) {
            $this->accountExists = true;
            $this->error = $e->getMessage();

            return;
        } catch (DomainException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->redirect($gateway->checkoutUrl($order));
    }

    public function render(Pricing $pricing, VatCalculator $vat): View
    {
        $price = $pricing->priceCents($this->product, $this->course);
        [$discount, $codeError] = $pricing->discount($this->discount_code, $this->product, today());
        $discountCents = $discount?->discountOn($price) ?? 0;

        $vatStatus = $this->vatStatus();
        $preview = new Customer([...$this->data()->billing(), 'vat_valid' => $vatStatus === VatCheckResult::Valid ? true : null]);
        $decision = $vat->decide($preview);
        $amount = $price - $discountCents;
        $vatCents = $decision->vatCents($amount);

        return view('livewire.checkout', [
            'price' => $price,
            'discount' => $discount,
            'discountCents' => $discountCents,
            'codeError' => $codeError,
            'decision' => $decision,
            'vatStatus' => $vatStatus,
            'amount' => $amount,
            'vatCents' => $vatCents,
            'total' => $amount + $vatCents,
            'countries' => self::countries(),
            'loggedIn' => auth()->check(),
            'isMonthly' => $this->product->type === ProductType::Monthly,
        ]);
    }

    /** VIES answer for the preview, cached 10 minutes so typing does not hammer the service. */
    private function vatStatus(): ?VatCheckResult
    {
        $number = VatNumber::normalise($this->vat_number);

        if ($number === null || ! Countries::isEu($this->country_code) || $this->country_code === 'BE') {
            return null;
        }

        if (! VatNumber::hasValidFormat($number)) {
            return VatCheckResult::Invalid;
        }

        $answer = Cache::get("vies:{$number}");
        if ($answer === null) {
            $result = app(VatNumberChecker::class)->check($number);
            if ($result !== VatCheckResult::Unavailable) {
                Cache::put("vies:{$number}", $result->value, now()->addMinutes(10));
            }

            return $result;
        }

        return VatCheckResult::from($answer);
    }

    private function data(): CheckoutData
    {
        $blank = fn (string $value): ?string => trim($value) === '' ? null : trim($value);

        return new CheckoutData(
            email: trim($this->email),
            name: trim($this->name),
            countryCode: strtoupper($this->country_code),
            company: $blank($this->company),
            vatNumber: VatNumber::normalise($this->vat_number),
            street: $blank($this->street),
            postalCode: $blank($this->postal_code),
            city: $blank($this->city),
            poNumber: $blank($this->po_number),
            discountCode: $blank($this->discount_code),
        );
    }

    /** @return array<string, string> EU first (VAT matters there), then the other countries customers came from */
    private static function countries(): array
    {
        $names = [
            'BE' => 'Belgium', 'NL' => 'Netherlands', 'FR' => 'France', 'DE' => 'Germany', 'LU' => 'Luxembourg',
            'AT' => 'Austria', 'BG' => 'Bulgaria', 'HR' => 'Croatia', 'CY' => 'Cyprus', 'CZ' => 'Czechia', 'DK' => 'Denmark',
            'EE' => 'Estonia', 'FI' => 'Finland', 'GR' => 'Greece', 'HU' => 'Hungary', 'IE' => 'Ireland', 'IT' => 'Italy',
            'LV' => 'Latvia', 'LT' => 'Lithuania', 'MT' => 'Malta', 'PL' => 'Poland', 'PT' => 'Portugal', 'RO' => 'Romania',
            'SK' => 'Slovakia', 'SI' => 'Slovenia', 'ES' => 'Spain', 'SE' => 'Sweden',
            'CH' => 'Switzerland', 'GB' => 'United Kingdom', 'US' => 'United States', 'CA' => 'Canada', 'NO' => 'Norway',
        ];

        return $names;
    }
}
