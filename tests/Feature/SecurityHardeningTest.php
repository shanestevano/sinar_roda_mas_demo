<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Setting;
use App\Models\Tire;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_login_is_blocked_in_production_environment(): void
    {
        User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $response = $this->get('/quick-login/admin');
            $response->assertStatus(404);
            $this->assertGuest();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        User::factory()->create([
            'email' => 'kasir@sinarrodamas.com',
            'role' => 'kasir',
            'is_active' => true,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'kasir@sinarrodamas.com',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $blockedResponse = $this->post('/login', [
            'email' => 'kasir@sinarrodamas.com',
            'password' => 'wrong-password',
        ]);

        $blockedResponse->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            'Terlalu banyak percobaan login',
            session('errors')->first('email')
        );
    }

    public function test_pos_checkout_enforces_server_price_and_rejects_excessive_discount(): void
    {
        $cashier = User::factory()->create(['role' => 'kasir', 'is_active' => true]);
        $tire = Tire::create([
            'sku' => 'TIR-SEC-01',
            'brand' => 'Michelin',
            'pattern' => 'Pilot Sport',
            'size_display' => '205/55 R16',
            'type' => 'Tubeless',
            'cost_price' => 900000,
            'selling_price' => 1200000,
            'stock' => 10,
            'min_stock' => 2,
            'is_active' => true,
        ]);

        // Attempt client-side unit_price tampering (sending 1 instead of 1200000)
        $response = $this->actingAs($cashier)->postJson('/pos/checkout', [
            'payment_method' => 'qris',
            'amount_paid' => 1200000,
            'discount_amount' => 0,
            'items' => [
                ['tire_id' => $tire->id, 'quantity' => 1, 'unit_price' => 1],
            ],
        ]);

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertDatabaseHas('transactions', [
            'subtotal' => 1200000,
            'grand_total' => 1200000,
        ]);

        // Attempt discount larger than subtotal
        $excessDiscount = $this->actingAs($cashier)->postJson('/pos/checkout', [
            'payment_method' => 'cash',
            'amount_paid' => 0,
            'discount_amount' => 5000000,
            'items' => [
                ['tire_id' => $tire->id, 'quantity' => 1, 'unit_price' => 1200000],
            ],
        ]);

        $excessDiscount->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_idor_protections_on_shift_close_and_receipt_access(): void
    {
        $kasirA = User::factory()->create(['role' => 'kasir', 'is_active' => true]);
        $kasirB = User::factory()->create(['role' => 'kasir', 'is_active' => true]);
        $gudang = User::factory()->create(['role' => 'gudang', 'is_active' => true]);

        $shiftA = CashierShift::create([
            'user_id' => $kasirA->id,
            'shift_date' => Carbon::today()->toDateString(),
            'opened_at' => Carbon::now(),
            'starting_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);

        $txA = Transaction::create([
            'invoice_number' => 'INV-SEC-0001',
            'user_id' => $kasirA->id,
            'shift_id' => $shiftA->id,
            'customer_name' => 'Pelanggan A',
            'subtotal' => 500000,
            'grand_total' => 500000,
            'amount_paid' => 500000,
            'status' => 'completed',
        ]);

        $this->actingAs($kasirB)
            ->post("/shifts/{$shiftA->id}/close", ['actual_cash' => 100000])
            ->assertStatus(403);

        $this->actingAs($kasirB)
            ->get("/pos/receipt/{$txA->id}")
            ->assertStatus(403);

        $this->actingAs($gudang)
            ->get("/pos/receipt/{$txA->id}")
            ->assertStatus(403);
    }

    public function test_void_pin_is_hashed_and_cashier_cannot_self_authorize_void(): void
    {
        $owner = User::factory()->create([
            'role' => 'owner',
            'is_active' => true,
            'void_pin' => '987654',
        ]);
        $kasir = User::factory()->create([
            'role' => 'kasir',
            'is_active' => true,
            'void_pin' => '111222',
        ]);

        $this->assertNotEquals('987654', $owner->getRawOriginal('void_pin'));
        $this->assertTrue(Hash::check('987654', $owner->void_pin));

        $tx = Transaction::create([
            'invoice_number' => 'INV-SEC-0002',
            'user_id' => $kasir->id,
            'customer_name' => 'Test Void',
            'subtotal' => 500000,
            'grand_total' => 500000,
            'amount_paid' => 500000,
            'status' => 'completed',
        ]);

        // Cashier cannot authorize void using their own PIN when no default PIN matches
        $this->actingAs($kasir)->postJson("/pos/void/{$tx->id}", [
            'pin' => '111222',
            'reason' => 'Coba self void',
        ])->assertStatus(403);

        // Hardcoded '123456' fallback must not work when Setting default_void_pin is absent
        $this->actingAs($kasir)->postJson("/pos/void/{$tx->id}", [
            'pin' => '123456',
            'reason' => 'Coba fallback PIN',
        ])->assertStatus(403);

        // Owner PIN succeeds
        $this->actingAs($kasir)->postJson("/pos/void/{$tx->id}", [
            'pin' => '987654',
            'reason' => 'Otorisasi Owner',
        ])->assertStatus(200)->assertJson(['success' => true]);
    }

    public function test_settings_update_rejects_arbitrary_keys_and_hashes_default_void_pin(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->post('/settings', [
            'store_name' => 'Sinar Roda Mas Verified',
            'default_void_pin' => '654321',
            'arbitrary_injected_key' => 'evil_payload',
        ])->assertRedirect(route('settings.index'));

        $this->assertDatabaseMissing('settings', ['key' => 'arbitrary_injected_key']);
        $storedPin = Setting::get('default_void_pin');
        $this->assertNotEquals('654321', $storedPin);
        $this->assertTrue(Hash::check('654321', $storedPin));
    }

    public function test_csv_export_neutralizes_formula_injection(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'is_active' => true]);

        Transaction::create([
            'invoice_number' => 'INV-CSV-0001',
            'user_id' => $owner->id,
            'customer_name' => '=CMD|calc',
            'subtotal' => 300000,
            'grand_total' => 300000,
            'amount_paid' => 300000,
            'status' => 'completed',
        ]);

        $response = $this->actingAs($owner)->get('/reports/sales?export=csv');
        $response->assertStatus(200);
        $content = $response->streamedContent();
        $this->assertStringContainsString("'=CMD|calc", $content);
    }

    public function test_search_resists_sql_injection_wildcards_and_responses_include_security_headers(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir', 'is_active' => true]);
        Tire::create([
            'sku' => 'TIR-SQLI-01',
            'brand' => 'Dunlop',
            'pattern' => 'Touring',
            'size_display' => '185/65 R15',
            'type' => 'Tubeless',
            'cost_price' => 500000,
            'selling_price' => 650000,
            'stock' => 5,
            'min_stock' => 1,
            'is_active' => true,
        ]);

        // SQLi string should safely return 0 matches, not leak or error
        $sqliRes = $this->actingAs($kasir)->getJson('/pos/search?q=' . urlencode("' OR '1'='1"));
        $sqliRes->assertStatus(200)->assertExactJson([]);

        // Literal '%' wildcard should be escaped and not match 'Dunlop'
        $wildcardRes = $this->actingAs($kasir)->getJson('/pos/search?q=%25');
        $wildcardRes->assertStatus(200)->assertExactJson([]);

        // Security headers must be present
        $sqliRes->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $sqliRes->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
