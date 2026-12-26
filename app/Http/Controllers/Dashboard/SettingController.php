<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DummyDataService;
use App\Services\SystemResetService;
use App\Support\Appearance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

class SettingController extends Controller
{
    protected SystemResetService $systemResetService;

    protected DummyDataService $dummyDataService;

    public function __construct(SystemResetService $systemResetService, DummyDataService $dummyDataService)
    {
        $this->systemResetService = $systemResetService;
        $this->dummyDataService = $dummyDataService;

        $this->middleware('permissionMiddleware:read-settings')->only(['edit']);
        $this->middleware('permissionMiddleware:update-settings')
            ->only(['update', 'resetSystem', 'generateDummyData']);
    }

    public function edit(){
        $setting = Setting::first();
        $appearance = Appearance::settings();
        $user = auth('user')->user();

        return view('Dashboard.settings.edit', [
            'data' => $setting,
            'appearance' => $appearance,
            'appearanceConfig' => config('appearance'),
            'systemResetGroups' => $this->systemResetService->groups(),
            'systemResetStats' => $this->systemResetService->stats($user ? (int) $user->id : null),
            'canManageSystem' => $user ? $user->has_permission('update-settings') : false,
            'dummyDataCounts' => $this->dummyDataService->counts(),
        ]);
    }

    public function update(Request $request){
        $request->validate([
            'site_name'           => 'nullable|string|max:255',
            'date_format'         => 'nullable|string|max:50',
            'time_zone'           => 'nullable|string|max:100',
            'low_stock_threshold' => 'nullable|integer|min:0|max:1000000',
            'logo'                => 'nullable|image|max:2048',
            'appearance_preset'   => 'nullable|string|max:40',
            'appearance_primary'  => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'appearance_sidebar'  => 'nullable|string|in:dark,light,brand',
            'appearance_style'    => 'nullable|string|in:modern,soft,flat,compact',
            'appearance_font_en'  => 'nullable|string|in:inter,plus-jakarta,poppins,dm-sans',
            'appearance_font_ar'  => 'nullable|string|in:cairo,tajawal,almarai,ibm-plex-sans-arabic',
        ]);

        $setting = Setting::first() ?: new Setting();

        $setting->site_name = $request->site_name;
        $setting->date_format = $request->date_format;
        $setting->time_zone = $request->time_zone;

        if ($request->has('low_stock_threshold')) {
            $setting->low_stock_threshold = $request->filled('low_stock_threshold')
                ? (int) $request->low_stock_threshold
                : 5;
        } elseif ($setting->low_stock_threshold === null) {
            $setting->low_stock_threshold = 5;
        }

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $directory = public_path('uploads/settings');
            if (! File::isDirectory($directory)) {
                File::makeDirectory($directory, 0755, true);
            }
            $filename = 'logo-' . time() . '.' . strtolower($file->getClientOriginalExtension() ?: 'png');
            $file->move($directory, $filename);
            $setting->logo = $filename;
        }

        if ($request->filled('appearance_sidebar')) {
            $setting->appearance_sidebar = Appearance::normalizeSidebar($request->appearance_sidebar);
        }
        if ($request->filled('appearance_style')) {
            $setting->appearance_style = Appearance::normalizeStyle($request->appearance_style);
        }
        if ($request->filled('appearance_font_en')) {
            $setting->appearance_font_en = $request->appearance_font_en;
        }
        if ($request->filled('appearance_font_ar')) {
            $setting->appearance_font_ar = $request->appearance_font_ar;
        }

        if ($request->filled('appearance_preset') || $request->filled('appearance_primary')) {
            $presets = config('appearance.presets', []);
            $preset = $request->input('appearance_preset', 'custom');
            if ($preset !== 'custom' && isset($presets[$preset])) {
                $setting->appearance_preset = $preset;
                $setting->appearance_primary = $presets[$preset]['primary'];
            } else {
                $primary = $request->input('appearance_primary');
                if (Appearance::isHex($primary)) {
                    $setting->appearance_preset = 'custom';
                    $setting->appearance_primary = strtolower($primary);
                } else {
                    $setting->appearance_preset = $setting->appearance_preset ?: config('appearance.defaults.preset');
                    $setting->appearance_primary = $setting->appearance_primary ?: config('appearance.defaults.primary');
                }
            }
        }

        $setting->save();

        //update sessions
        session(['site_name'    => $setting->site_name]);
        session(['date_format'  => $setting->date_format]);
        session(['time_zone'    => $setting->time_zone]);

        Appearance::flush();

        return redirect(route('dashboard.settings.edit'))->with('success', 'success');
    }

    /**
     * Selectively wipe system data groups from the settings page.
     */
    public function resetSystem(Request $request)
    {
        $validated = $request->validate([
            'groups'        => ['required', 'array', 'min:1'],
            'groups.*'      => ['string', Rule::in($this->systemResetService->groupKeys())],
            'confirm_reset' => ['required', 'string', Rule::in(['RESET'])],
        ], [
            'groups.required'         => trans('admin.system_tools.groups_required'),
            'groups.min'              => trans('admin.system_tools.groups_required'),
            'confirm_reset.required'  => trans('admin.system_tools.confirm_required'),
            'confirm_reset.in'        => trans('admin.system_tools.confirm_invalid'),
        ]);

        $user = auth('user')->user();

        $result = $this->systemResetService->reset(
            $validated['groups'],
            $user ? (int) $user->id : null
        );

        if (empty($result['success'])) {
            return redirect(route('dashboard.settings.edit'))
                ->withInput()
                ->with('error', (string) $result['message']);
        }

        return redirect(route('dashboard.settings.edit'))
            ->with('success', trans('admin.system_tools.reset_done'))
            ->with('system_tool_report', [
                'type'   => 'reset',
                'tables' => $result['report']['tables'] ?? [],
                'files'  => $result['report']['files'] ?? [],
            ]);
    }

    /**
     * Generate the built-in demo dataset, optionally wiping data first.
     */
    public function generateDummyData(Request $request)
    {
        $request->validate([
            'replace_existing' => ['nullable', 'boolean'],
        ]);

        $user = auth('user')->user();

        $result = $this->dummyDataService->generate(
            $request->boolean('replace_existing'),
            $user ? (int) $user->id : null
        );

        if (empty($result['success'])) {
            return redirect(route('dashboard.settings.edit'))
                ->withInput()
                ->with('error', (string) $result['message']);
        }

        return redirect(route('dashboard.settings.edit'))
            ->with('success', trans('admin.system_tools.dummy.done'))
            ->with('system_tool_report', [
                'type'    => 'dummy',
                'created' => $result['created'] ?? [],
                'reset'   => $result['reset_report'] ?? null,
            ]);
    }
}
