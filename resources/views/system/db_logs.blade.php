<x-app-layout title="Log Trigger Database (SQL Audit)">
    <div class="space-y-6">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white border border-slate-200/90 rounded-2xl p-6 shadow-xs">
            <div>
                <h1 class="text-xl font-black text-slate-900 tracking-tight">Database Trigger Audit Logs</h1>
                <p class="text-xs text-slate-500 mt-1">
                    Pencatatan otomatis di level database (<code>AFTER INSERT / UPDATE / DELETE</code> trigger) untuk tabel <code>tires</code>, <code>transactions</code>, <code>inbounds</code>, <code>users</code>, dan <code>settings</code>.
                </p>
            </div>

            <form method="GET" action="{{ route('system.db-logs') }}" class="flex flex-wrap items-center gap-2">
                <select name="table" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 text-xs">
                    <option value="">Semua Tabel</option>
                    @foreach($tables as $tbl)
                        <option value="{{ $tbl }}" {{ request('table') === $tbl ? 'selected' : '' }}>{{ $tbl }}</option>
                    @endforeach
                </select>

                <select name="event" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 text-xs">
                    <option value="">Semua Event</option>
                    @foreach(['INSERT', 'UPDATE', 'DELETE'] as $ev)
                        <option value="{{ $ev }}" {{ request('event') === $ev ? 'selected' : '' }}>{{ $ev }}</option>
                    @endforeach
                </select>

                <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl text-xs transition shadow-xs">
                    Filter
                </button>
            </form>
        </div>

        <div class="bg-white border border-slate-200/90 rounded-2xl overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50/90 border-b border-slate-200 text-[10px] uppercase font-bold text-slate-500 tracking-wider">
                        <tr>
                            <th class="py-3.5 px-5">Waktu</th>
                            <th class="py-3.5 px-5">Tabel & ID</th>
                            <th class="py-3.5 px-5">Event</th>
                            <th class="py-3.5 px-5">Data Lama (OLD)</th>
                            <th class="py-3.5 px-5">Data Baru (NEW)</th>
                            <th class="py-3.5 px-5">DB User</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700 align-top">
                        @forelse($logs as $log)
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="py-3.5 px-5 font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                    {{ $log->created_at?->format('d/m/Y H:i:s') ?? '-' }}
                                </td>
                                <td class="py-3.5 px-5 whitespace-nowrap">
                                    <span class="font-mono font-bold text-slate-900">{{ $log->table_name }}</span>
                                    <span class="text-[11px] text-slate-500 ml-1">#{{ $log->record_id }}</span>
                                </td>
                                <td class="py-3.5 px-5 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase font-mono border
                                        {{ $log->event_type === 'INSERT' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : '' }}
                                        {{ $log->event_type === 'UPDATE' ? 'bg-amber-50 text-amber-700 border-amber-200' : '' }}
                                        {{ $log->event_type === 'DELETE' ? 'bg-rose-50 text-rose-700 border-rose-200' : '' }}">
                                        {{ $log->event_type }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-5">
                                    @if($log->old_values)
                                        <pre class="text-[11px] font-mono bg-slate-50 border border-slate-200/80 rounded-lg p-2 max-w-xs overflow-x-auto text-slate-700">{{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-5">
                                    @if($log->new_values)
                                        <pre class="text-[11px] font-mono bg-slate-50 border border-slate-200/80 rounded-lg p-2 max-w-xs overflow-x-auto text-slate-700">{{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-5 font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                    {{ $log->db_user ?? '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-12 text-center text-slate-400 text-xs">
                                    Belum ada rekaman trigger database.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-200">
                {{ $logs->links() }}
            </div>
        </div>

    </div>
</x-app-layout>
