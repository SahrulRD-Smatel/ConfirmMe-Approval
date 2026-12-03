<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class SystemFeatureController extends Controller
{
    public function index()
    {
        $features = DB::table('system_features')->orderBy('id')->get();
        return view('admin.features.index', compact('features'));
    }

    public function toggle(Request $request, $key)
    {
        $feature = DB::table('system_features')->where('key', $key)->first();

        if (!$feature) {
            return back()->with('error', 'Fitur tidak ditemukan.');
        }

        $newState = !$feature->is_active;

        DB::table('system_features')->where('key', $key)->update([
            'is_active' => $newState,
            'updated_at' => now(),
        ]);

        // Clear cache
        Cache::forget("system_feature_{$key}");

        AuditLog::log(
            $newState ? 'activated' : 'deactivated',
            null,
            [
                'feature_key' => $feature->key,
                'name' => $feature->name,
                'is_active' => (bool) $feature->is_active,
            ],
            [
                '_target' => "{$feature->name} ({$feature->key})",
                'feature_key' => $feature->key,
                'name' => $feature->name,
                'is_active' => $newState,
            ]
        );

        $statusName = $newState ? 'diaktifkan' : 'dinonaktifkan';
        $message = "Fitur {$feature->name} berhasil {$statusName}.";

        return redirect()->to(route('admin.features.index') . '#feature-' . $key)->with('success', $message);
    }
}
