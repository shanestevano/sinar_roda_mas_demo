<?php

namespace Database\Seeders;

use App\Models\ErrorLog;
use App\Models\User;
use Illuminate\Database\Seeder;

class ErrorLogSeeder extends Seeder
{
    public function run(): void
    {
        if (ErrorLog::count() > 0) {
            return;
        }

        $adminId = User::where('role', 'admin')->value('id');
        $kasirId = User::where('role', 'kasir')->value('id');
        $gudangId = User::where('role', 'gudang')->value('id');

        $samples = [
            [
                'level' => 'warning',
                'module' => 'SYSTEM',
                'exception_class' => 'EventReport',
                'message' => 'HTTP 403 Forbidden: Akses ditolak untuk peran (KASIR) pada menu /settings.',
                'url' => 'http://127.0.0.1:8000/settings',
                'method' => 'GET',
                'ip_address' => '127.0.0.1',
                'user_id' => $kasirId,
                'stack_trace' => null,
                'context' => ['required_roles' => ['admin']],
                'is_resolved' => false,
            ],
            [
                'level' => 'warning',
                'module' => 'REPORTS',
                'exception_class' => 'EventReport',
                'message' => 'HTTP 403 Forbidden: Akses ditolak untuk peran (GUDANG) pada laporan keuangan /reports/sales.',
                'url' => 'http://127.0.0.1:8000/reports/sales',
                'method' => 'GET',
                'ip_address' => '127.0.0.1',
                'user_id' => $gudangId,
                'stack_trace' => null,
                'context' => ['required_roles' => ['owner']],
                'is_resolved' => false,
            ],
            [
                'level' => 'warning',
                'module' => 'AUTH',
                'exception_class' => 'EventReport',
                'message' => 'Percobaan login gagal untuk kredensial: operator_test@sinarrodamas.com',
                'url' => 'http://127.0.0.1:8000/login',
                'method' => 'POST',
                'ip_address' => '127.0.0.1',
                'user_id' => null,
                'stack_trace' => null,
                'context' => ['email' => 'operator_test@sinarrodamas.com'],
                'is_resolved' => false,
            ],
            [
                'level' => 'error',
                'module' => 'POS',
                'exception_class' => 'Exception',
                'message' => 'Stok untuk Bridgestone Ecopia EP150 (185/65 R15) tidak mencukupi! Sisa: 2, Diminta: 5',
                'file' => base_path('app/Http/Controllers/PosController.php'),
                'line' => 156,
                'url' => 'http://127.0.0.1:8000/pos/checkout',
                'method' => 'POST',
                'ip_address' => '127.0.0.1',
                'user_id' => $kasirId,
                'stack_trace' => "#0 app/Http/Controllers/PosController.php(156): checkout()\n#1 vendor/laravel/framework/src/Illuminate/Routing/Controller.php(54)",
                'context' => ['payment_method' => 'cash', 'items_count' => 1],
                'is_resolved' => false,
            ],
            [
                'level' => 'critical',
                'module' => 'WAREHOUSE',
                'exception_class' => 'RuntimeException',
                'message' => 'Simulasi Critical Integrity Check: Verifikasi lock stok transaksi gudang saat concurrent update.',
                'file' => base_path('app/Http/Controllers/InboundController.php'),
                'line' => 112,
                'url' => 'http://127.0.0.1:8000/inbounds',
                'method' => 'POST',
                'ip_address' => '127.0.0.1',
                'user_id' => $gudangId,
                'stack_trace' => "#0 app/Http/Controllers/InboundController.php(112): store()\n#1 vendor/laravel/framework/src/Illuminate/Database/Concerns/ManagesTransactions.php(32)",
                'context' => ['check' => 'lockForUpdate'],
                'is_resolved' => true,
                'resolved_at' => now(),
            ],
            [
                'level' => 'info',
                'module' => 'SYSTEM',
                'exception_class' => 'EventReport',
                'message' => 'Inisialisasi Modul Error Reporting Service & Database Trigger Audit Log berhasil aktif.',
                'url' => 'http://127.0.0.1:8000/system/error-reports',
                'method' => 'GET',
                'ip_address' => '127.0.0.1',
                'user_id' => $adminId,
                'stack_trace' => null,
                'context' => ['status' => 'active'],
                'is_resolved' => true,
                'resolved_at' => now(),
            ],
        ];

        foreach ($samples as $sample) {
            ErrorLog::create($sample);
        }
    }
}
