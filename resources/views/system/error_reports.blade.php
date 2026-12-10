<x-app-layout title="Error Reporting Service">
    <div class="space-y-6">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white border border-slate-200/90 rounded-2xl p-6 shadow-xs">
            <div>
                <h1 class="text-xl font-black text-slate-900 tracking-tight">Error Reporting Service</h1>
                <p class="text-xs text-slate-500 mt-1">
                    Pencatatan otomatis exception dan galat operasional aplikasi ke tabel <code>error_logs</code> melalui <code>ErrorReportingService</code>.
                </p>
            </div>

            <form method="POST" action="{{ route('system.error-reports.clear') }}" onsubmit="return confirm('Bersihkan seluruh riwayat error reporting?');">
                @csrf
                <button type="submit"
                        class="px-4 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-xs border border-rose-200 transition">
                    Bersihkan Riwayat Error
                </button>
            </form>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white border border-slate-200/90 rounded-2xl p-5 shadow-xs">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Laporan Error</div>
                <div class="text-2xl font-black text-slate-900 mt-1">{{ $totalCount }}</div>
            </div>
            <div class="bg-white border border-slate-200/90 rounded-2xl p-5 shadow-xs">
                <div class="text-[11px] font-bold uppercase tracking-wider text-rose-500">Belum Ditangani</div>
                <div class="text-2xl font-black text-rose-600 mt-1">{{ $unresolvedCount }}</div>
            </div>
            <div class="bg-white border border-slate-200/90 rounded-2xl p-5 shadow-xs">
                <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Sudah Selesai</div>
                <div class="text-2xl font-black text-emerald-600 mt-1">{{ $resolvedCount }}</div>
            </div>
        </div>

        <!-- Filters -->
        <form method="GET" action="{{ route('system.error-reports') }}" class="bg-white border border-slate-200/90 rounded-2xl p-4 shadow-xs flex flex-wrap items-center gap-3">
            <select name="level" class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-800">
                <option value="">Semua Level</option>
                @foreach(['error', 'warning', 'critical', 'info'] as $lvl)
                    <option value="{{ $lvl }}" {{ request('level') === $lvl ? 'selected' : '' }}>{{ strtoupper($lvl) }}</option>
                @endforeach
            </select>

            <select name="module" class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-800">
                <option value="">Semua Modul</option>
                @foreach(['AUTH', 'POS', 'WAREHOUSE', 'REPORTS', 'SYSTEM', 'GENERAL'] as $mod)
                    <option value="{{ $mod }}" {{ request('module') === $mod ? 'selected' : '' }}>{{ $mod }}</option>
                @endforeach
            </select>

            <select name="status" class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-800">
                <option value="">Semua Status</option>
                <option value="unresolved" {{ request('status') === 'unresolved' ? 'selected' : '' }}>Belum Ditangani</option>
                <option value="resolved" {{ request('status') === 'resolved' ? 'selected' : '' }}>Sudah Selesai</option>
            </select>

            <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition">
                Terapkan Filter
            </button>

            @if(request()->hasAny(['level', 'status']))
                <a href="{{ route('system.error-reports') }}" class="text-xs text-slate-500 hover:text-slate-800 font-semibold">
                    Reset
                </a>
            @endif
        </form>

        <!-- Error List -->
        <div class="bg-white border border-slate-200/90 rounded-2xl overflow-hidden shadow-xs divide-y divide-slate-100">
            @forelse($errorLogs as $err)
                <div class="p-5 space-y-2.5" x-data="{ showTrace: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase font-mono
                                {{ in_array($err->level, ['error', 'critical']) ? 'bg-rose-50 text-rose-700 border border-rose-200' : ($err->level === 'warning' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-blue-50 text-blue-700 border border-blue-200') }}">
                                {{ $err->level }}
                            </span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase font-mono bg-slate-100 text-slate-700 border border-slate-200">
                                {{ $err->module ?? 'GENERAL' }}
                            </span>
                            <span class="text-xs font-bold text-slate-900 font-mono">{{ $err->exception_class ?? 'Exception' }}</span>
                            @if($err->is_resolved)
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    Selesai
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                    Open
                                </span>
                            @endif
                        </div>
                        <span class="text-xs font-mono text-slate-500">{{ $err->created_at?->format('d M Y H:i:s') }}</span>
                    </div>

                    <p class="text-xs font-semibold text-slate-800">{{ $err->message }}</p>

                    <div class="text-[11px] text-slate-500 font-mono flex flex-wrap gap-x-4 gap-y-1">
                        @if($err->file)
                            <span>Lokasi: {{ $err->file }}:{{ $err->line }}</span>
                        @endif
                        @if($err->url)
                            <span>Endpoint: {{ $err->method }} {{ $err->url }}</span>
                        @endif
                        <span>User: {{ $err->user ? $err->user->name : 'Guest/System' }} ({{ $err->ip_address ?? '-' }})</span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        @if($err->stack_trace)
                            <button type="button" @click="showTrace = !showTrace"
                                    class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold transition">
                                <span x-text="showTrace ? 'Sembunyikan Stack Trace' : 'Lihat Stack Trace'"></span>
                            </button>
                        @endif

                        @if(! $err->is_resolved)
                            <form method="POST" action="{{ route('system.error-reports.resolve', $err->id) }}">
                                @csrf
                                <button type="submit"
                                        class="px-3 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[11px] font-bold transition">
                                    Tandai Selesai
                                </button>
                            </form>
                        @endif
                    </div>

                    @if($err->stack_trace)
                        <pre x-show="showTrace" x-cloak
                             class="text-[11px] text-slate-700 font-mono bg-slate-50 p-3 rounded-xl border border-slate-200 overflow-x-auto whitespace-pre-wrap">{{ $err->stack_trace }}</pre>
                    @endif
                </div>
            @empty
                <div class="py-16 text-center text-slate-500 text-xs">
                    Belum ada laporan error tersimpan di database.
                </div>
            @endforelse
        </div>

        <div>
            {{ $errorLogs->links() }}
        </div>

    </div>
</x-app-layout>
