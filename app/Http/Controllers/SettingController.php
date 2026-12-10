<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(): View
    {
        $settings = Setting::all()->keyBy('key');

        return view('settings.index', compact('settings'));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:120'],
            'store_tagline' => ['nullable', 'string', 'max:150'],
            'store_address' => ['nullable', 'string', 'max:500'],
            'store_phone' => ['nullable', 'string', 'max:60'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'default_void_pin' => ['nullable', 'string', 'min:4', 'max:20'],
        ]);

        foreach ($validated as $key => $value) {
            if ($key === 'default_void_pin') {
                if (filled($value)) {
                    Setting::set($key, Hash::make((string) $value));
                }
                continue;
            }

            Setting::set($key, (string) ($value ?? ''));
        }

        ActivityLog::record('UPDATE_SETTINGS', 'Memperbarui konfigurasi informasi toko & struk kasir.');

        return redirect()->route('settings.index')->with('success', 'Pengaturan toko berhasil disimpan!');
    }
}
