<?php

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMatchStatus;
use App\Enums\Role;
use App\Filament\Pages\AssistantToken;
use App\Http\Middleware\StaffAssistantGuard;
use App\Mcp\Servers\StaffAssistant;
use App\Mcp\Tools\CustomerOverview;
use App\Mcp\Tools\FindCustomer;
use App\Mcp\Tools\OpenInvoices;
use App\Mcp\Tools\RevenueOverview;
use App\Mcp\Tools\SearchCourses;
use App\Mcp\Tools\TicketSummary;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Automation\AutomationTokens;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
});

function assistantUser(Role $role): User
{
    return User::factory()->withTwoFactor()->create()->assignRole($role->value);
}

/** @param array<string, mixed> $params */
function mcpCall(string $method, array $params = []): array
{
    return ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params];
}

it('lists only the tools that fit the role', function () {
    StaffAssistant::actingAs(assistantUser(Role::Admin))->tools()
        ->assertRegistered([FindCustomer::class, CustomerOverview::class, OpenInvoices::class, RevenueOverview::class, TicketSummary::class, SearchCourses::class]);

    StaffAssistant::actingAs(assistantUser(Role::Support))->tools()
        ->assertRegistered([FindCustomer::class, CustomerOverview::class, TicketSummary::class])
        ->assertNotRegistered([RevenueOverview::class]);

    StaffAssistant::actingAs(assistantUser(Role::Content))->tools()
        ->assertRegistered([SearchCourses::class])
        ->assertNotRegistered([FindCustomer::class, CustomerOverview::class, OpenInvoices::class, RevenueOverview::class, TicketSummary::class]);
});

it('answers "did Jos pay?" with masked e-mail addresses', function () {
    $jos = Customer::factory()->create(['name' => 'Jos Peeters', 'email' => 'jos.peeters@example.org']);
    $invoice = Invoice::factory()->for($jos)->create([
        'number' => '2026-0412', 'status' => InvoiceStatus::Paid, 'paid_at' => now(),
    ]);
    Payment::factory()->create(['invoice_id' => $invoice->id, 'match_status' => PaymentMatchStatus::Matched]);
    $finance = assistantUser(Role::Finance);

    StaffAssistant::actingAs($finance)->tool(FindCustomer::class, ['query' => 'jos'])
        ->assertOk()
        ->assertSee(['Jos Peeters', 'j***@example.org', (string) $jos->id])
        ->assertDontSee('jos.peeters@example.org');

    StaffAssistant::actingAs($finance)->tool(CustomerOverview::class, ['customer_id' => $jos->id])
        ->assertOk()
        ->assertSee(['2026-0412', 'Paid', now()->toDateString()])
        ->assertDontSee('jos.peeters@example.org');
});

it('gives open invoice totals in euros', function () {
    Invoice::factory()->create(['due_on' => now()->subDays(10), 'total_cents' => 18029]);

    StaffAssistant::actingAs(assistantUser(Role::Finance))->tool(OpenInvoices::class)
        ->assertOk()
        ->assertSee(['"open_eur":180.29', '"overdue_invoices":1', '"days_overdue":10']);
});

it('refuses a tool the role may not use, even when called directly', function () {
    StaffAssistant::actingAs(assistantUser(Role::Support))->tool(RevenueOverview::class)->assertNotRegistered();
    StaffAssistant::actingAs(assistantUser(Role::Content))->tool(CustomerOverview::class, ['customer_id' => 1])->assertNotRegistered();
});

it('lets in only a staff member with an assistant token, and logs each tool call', function () {
    $staff = assistantUser(Role::Finance);
    $customer = Customer::factory()->create();
    $token = $staff->createToken(AssistantToken::TOKEN_NAME, [StaffAssistantGuard::ABILITY])->plainTextToken;

    $this->withToken($token)->postJson('/mcp/staff', mcpCall('tools/call', [
        'name' => 'customer_overview', 'arguments' => ['customer_id' => $customer->id],
    ]))->assertOk()->assertJsonPath('result.isError', false);

    $log = Activity::where('log_name', 'assistant')->sole();
    expect($log->causer_id)->toBe($staff->id)
        ->and($log->properties->all())->toBe(['tool' => 'customer_overview', 'customer_id' => $customer->id]);
});

it('refuses n8n tokens, customer tokens, other abilities, disabled staff and browser sessions', function () {
    $call = mcpCall('tools/list');

    $this->postJson('/mcp/staff', $call)->assertUnauthorized();

    $n8n = app(AutomationTokens::class)->issue('monitoring')->plainTextToken;
    $this->withToken($n8n)->postJson('/mcp/staff', $call)->assertForbidden();
    $this->app['auth']->forgetGuards();

    $customer = User::factory()->create()->assignRole(Role::Customer->value);
    $this->withToken($customer->createToken('assistant', [StaffAssistantGuard::ABILITY])->plainTextToken)
        ->postJson('/mcp/staff', $call)->assertForbidden();
    $this->app['auth']->forgetGuards();

    $other = assistantUser(Role::Admin);
    $this->withToken($other->createToken('other', ['health:read'])->plainTextToken)
        ->postJson('/mcp/staff', $call)->assertForbidden();
    $this->app['auth']->forgetGuards();

    $disabled = assistantUser(Role::Admin);
    $disabled->forceFill(['disabled_at' => now()])->save();
    $this->withToken($disabled->createToken('assistant', [StaffAssistantGuard::ABILITY])->plainTextToken)
        ->postJson('/mcp/staff', $call)->assertForbidden();
    $this->app['auth']->forgetGuards();

    $this->flushHeaders();
    $this->actingAs(assistantUser(Role::Admin))->postJson('/mcp/staff', $call)->assertForbidden();
});

it('lets a staff member make and revoke their own token', function () {
    $staff = assistantUser(Role::Support);

    Livewire::actingAs($staff)->test(AssistantToken::class)
        ->callAction('create')
        ->assertSet('newToken', fn (?string $token) => $token !== null && str_contains($token, '|'))
        ->assertSee('claude mcp add');

    $token = $staff->tokens()->sole();
    expect($token->can(StaffAssistantGuard::ABILITY))->toBeTrue()
        ->and($token->can('*'))->toBeFalse()
        ->and($token->expires_at?->isFuture())->toBeTrue();

    $someoneElse = assistantUser(Role::Admin)->createToken(AssistantToken::TOKEN_NAME, [StaffAssistantGuard::ABILITY])->accessToken;

    Livewire::actingAs($staff)->test(AssistantToken::class)
        ->call('revoke', $someoneElse->id)
        ->call('revoke', $token->id);

    expect($staff->tokens()->count())->toBe(0)
        ->and(PersonalAccessToken::find($someoneElse->id))->not->toBeNull();
});

it('keeps the token page from customers', function () {
    $customer = User::factory()->create()->assignRole(Role::Customer->value);

    $this->actingAs($customer)->get(AssistantToken::getUrl())->assertForbidden();
    $this->actingAs(assistantUser(Role::Content))->get(AssistantToken::getUrl())->assertOk();
});
