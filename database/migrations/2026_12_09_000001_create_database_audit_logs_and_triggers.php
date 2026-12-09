<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audited tables and the non-sensitive columns captured by SQL triggers.
     *
     * @var array<string, list<string>>
     */
    private const AUDITED_TABLES = [
        'tires' => ['sku', 'brand', 'pattern', 'stock', 'cost_price', 'selling_price', 'rack_location_id', 'is_active'],
        'transactions' => ['invoice_number', 'user_id', 'customer_name', 'grand_total', 'payment_method', 'status', 'void_reason'],
        'inbounds' => ['reference_number', 'supplier_id', 'received_date', 'user_id', 'total_amount'],
        'users' => ['name', 'email', 'role', 'is_active'],
        'settings' => ['key', 'value', 'label'],
    ];

    public function up(): void
    {
        Schema::create('database_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('table_name', 64);
            $table->unsignedBigInteger('record_id');
            $table->string('event_type', 10); // INSERT, UPDATE, DELETE
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('db_user', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['table_name', 'record_id']);
            $table->index('event_type');
            $table->index('created_at');
        });

        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            return;
        }

        foreach (self::AUDITED_TABLES as $table => $columns) {
            foreach (['INSERT', 'UPDATE', 'DELETE'] as $event) {
                $this->createTrigger($driver, $table, $columns, $event);
            }
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            foreach (array_keys(self::AUDITED_TABLES) as $table) {
                foreach (['insert', 'update', 'delete'] as $event) {
                    DB::unprepared("DROP TRIGGER IF EXISTS trg_{$table}_after_{$event}");
                }
            }
        }

        Schema::dropIfExists('database_audit_logs');
    }

    /**
     * Build and register an AFTER INSERT/UPDATE/DELETE SQL trigger for a table.
     *
     * @param  list<string>  $columns
     */
    private function createTrigger(string $driver, string $table, array $columns, string $event): void
    {
        $triggerName = 'trg_' . $table . '_after_' . strtolower($event);
        DB::unprepared("DROP TRIGGER IF EXISTS {$triggerName}");

        $isSqlite = $driver === 'sqlite';
        $q = $isSqlite ? '"' : '`';
        $dbUserExpr = $isSqlite ? "'sqlite'" : 'CURRENT_USER()';
        $timestampExpr = $isSqlite ? "datetime('now')" : 'NOW()';

        $recordIdExpr = $event === 'DELETE' ? 'OLD.id' : 'NEW.id';
        $oldJsonExpr = $event === 'INSERT' ? 'NULL' : $this->buildJsonObjectExpr($columns, 'OLD', $q);
        $newJsonExpr = $event === 'DELETE' ? 'NULL' : $this->buildJsonObjectExpr($columns, 'NEW', $q);

        $sql = <<<SQL
CREATE TRIGGER {$triggerName}
AFTER {$event} ON {$q}{$table}{$q}
FOR EACH ROW
BEGIN
    INSERT INTO {$q}database_audit_logs{$q} ({$q}table_name{$q}, {$q}record_id{$q}, {$q}event_type{$q}, {$q}old_values{$q}, {$q}new_values{$q}, {$q}db_user{$q}, {$q}created_at{$q})
    VALUES ('{$table}', {$recordIdExpr}, '{$event}', {$oldJsonExpr}, {$newJsonExpr}, {$dbUserExpr}, {$timestampExpr});
END
SQL;

        DB::unprepared($sql);
    }

    /**
     * Build a JSON_OBJECT(...) SQL expression for either OLD or NEW row fields.
     *
     * @param  list<string>  $columns
     */
    private function buildJsonObjectExpr(array $columns, string $prefix, string $quote): string
    {
        $pairs = [];
        foreach ($columns as $col) {
            $pairs[] = "'{$col}', {$prefix}.{$quote}{$col}{$quote}";
        }

        return 'JSON_OBJECT(' . implode(', ', $pairs) . ')';
    }
};
