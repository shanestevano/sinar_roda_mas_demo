<?php

namespace Tests\Feature;

use App\Models\DatabaseAuditLog;
use App\Models\Tire;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseTriggerLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_sql_triggers_log_insert_update_and_delete_on_tires(): void
    {
        $tire = Tire::create([
            'sku' => 'TRG-TEST-001',
            'brand' => 'Michelin',
            'pattern' => 'Primacy 4',
            'size_display' => '205/55 R16',
            'type' => 'Tubeless / Passenger',
            'cost_price' => 1200000,
            'selling_price' => 1500000,
            'stock' => 10,
            'min_stock' => 3,
            'is_active' => true,
        ]);

        $insertLog = DatabaseAuditLog::where('table_name', 'tires')
            ->where('record_id', $tire->id)
            ->where('event_type', 'INSERT')
            ->first();

        $this->assertNotNull($insertLog);
        $this->assertNull($insertLog->old_values);
        $this->assertSame('TRG-TEST-001', $insertLog->new_values['sku']);
        $this->assertEquals(10, $insertLog->new_values['stock']);

        $tire->update(['stock' => 7, 'selling_price' => 1550000]);

        $updateLog = DatabaseAuditLog::where('table_name', 'tires')
            ->where('record_id', $tire->id)
            ->where('event_type', 'UPDATE')
            ->first();

        $this->assertNotNull($updateLog);
        $this->assertEquals(10, $updateLog->old_values['stock']);
        $this->assertEquals(7, $updateLog->new_values['stock']);
        $this->assertEquals(1550000, $updateLog->new_values['selling_price']);

        $tireId = $tire->id;
        $tire->delete();

        $deleteLog = DatabaseAuditLog::where('table_name', 'tires')
            ->where('record_id', $tireId)
            ->where('event_type', 'DELETE')
            ->first();

        $this->assertNotNull($deleteLog);
        $this->assertEquals(7, $deleteLog->old_values['stock']);
        $this->assertNull($deleteLog->new_values);
    }

    public function test_user_trigger_excludes_sensitive_credentials_and_admin_can_view_db_logs(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $userLog = DatabaseAuditLog::where('table_name', 'users')
            ->where('record_id', $admin->id)
            ->where('event_type', 'INSERT')
            ->first();

        $this->assertNotNull($userLog);
        $this->assertArrayNotHasKey('password', $userLog->new_values);
        $this->assertArrayNotHasKey('void_pin', $userLog->new_values);

        $response = $this->actingAs($admin)->get(route('system.db-logs'));
        $response->assertStatus(200);
        $response->assertSee('Database Trigger Audit Logs');
        $response->assertSee($admin->email);
    }
}
