<?php

use App\Models\Currency;
use App\Models\Page;
use App\Models\Setting;
use App\Models\UserBusiness;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\Business;
use App\Helpers\UserBusinessWrapper;

// ---------------------- Image & Document Helpers ----------------------
if (!function_exists('imageRecover')) {
    function imageRecover($path)
    {
        if ($path == null || !\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            return asset('dist/img/default-150x150.png');
        }
        $storage_link = \Illuminate\Support\Facades\Storage::url($path);
        return asset($storage_link);
    }
}

if (!function_exists('imageRecoverNull')) {
    function imageRecoverNull($path)
    {
        if ($path == null || !\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            return 'data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=';
        }
        $storage_link = \Illuminate\Support\Facades\Storage::url($path);
        return asset($storage_link);
    }
}

if (!function_exists('docRecover')) {
    function docRecover($path)
    {
        if ($path == null || !\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            return null;
        }
        $storage_link = \Illuminate\Support\Facades\Storage::url($path);
        return asset($storage_link);
    }
}

// ---------------------- Page & Config Helpers ----------------------
if (!function_exists('terms')) {
    function terms()
    {
        return Page::where('status', 1)->where('title', 'like', '%term%')->first();
    }
}

if (!function_exists('writeConfig')) {
    function writeConfig($key, $value)
    {
        config(['system.' . $key => $value]);
        $fp = fopen(base_path() . '/config/system.php', 'w');
        fwrite($fp, '<?php return ' . var_export(config('system'), true) . ';');
        fclose($fp);
        return @$value;
    }
}

if (!function_exists('readConfig')) {
    function readConfig($key)
    {
        return @config('system.' . $key);
    }
}

// ---------------------- Asset Helpers ----------------------
if (!function_exists('assetImage')) {
    function assetImage($path)
    {
        if ($path == null || !file_exists(public_path($path))) {
            return asset('assets/images/nofav.png');
        }
        return asset($path);
    }
}

if (!function_exists('slugify')) {
    function slugify($text)
    {
        return Str::slug($text);
    }
}

if (!function_exists('snakeToTitle')) {
    function snakeToTitle($text)
    {
        return Str::title(Str::snake(Str::studly($text), ' '));
    }
}

if (!function_exists('nullImg')) {
    function nullImg()
    {
        return "data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=";
    }
}

if (!function_exists('currency')) {
    function currency()
    {
        return Cache::remember('default_currency', 60 * 24, function () {
            return Currency::where('active', true)->first();
        });
    }
}

// ---------------------- Business Helpers ----------------------
if (!function_exists('currentUserBusiness')) {
    function currentUserBusiness()
    {
        if (!Auth::check()) {
            return null;
        }

        $user = Auth::user();
        $businessId = session('business_id');

        if (!$businessId) {
            return null;
        }

        $business = Business::find($businessId); // ✅ Fixed

        // ✅ SUPER ADMIN
        if ($user->hasRole('super_admin')) {
            return new UserBusinessWrapper(null, $user, true, $business); // ✅ Fixed
        }

        // ✅ NORMAL USER
        $userBusiness = UserBusiness::with('roles.permissions')
            ->where('user_id', $user->id)
            ->where('business_id', $businessId)
            ->first();

        return new UserBusinessWrapper($userBusiness, $user);
    }
}

if (!function_exists('currentBusiness')) {
    function currentBusiness()
    {
        $businessId = session('business_id');
        if (!$businessId) {
            return null;
        }

        return Business::find($businessId);
    }
}

if (!function_exists('hasBusinessPermission')) {
    function hasBusinessPermission($permission)
    {
        $userBusiness = currentUserBusiness();
        return $userBusiness ? $userBusiness->hasPermissionTo($permission) : false;
    }
}

if (!function_exists('hasAnyBusinessPermission')) {
    function hasAnyBusinessPermission($permissions)
    {
        $userBusiness = currentUserBusiness();
        return $userBusiness ? $userBusiness->hasAnyPermission($permissions) : false;
    }
}

if (!function_exists('currentUserBusinessApi')) {
    function currentUserBusinessApi()
    {
        $user = auth()->user();
        if (!$user) {
            return null;
        }

        $businessId = request()->header('Business-Id');

        if (!$businessId || !is_numeric($businessId)) {
            return null;
        }

        return $user->businesses()->where('businesses.id', $businessId)->first();
    }
}

if (!function_exists('currentRegistrationStatus')) {
    function currentRegistrationStatus()
    {
        $status = request()->header('Registration-Status');

        if (!$status) {
            return 'unregistered'; // default
        }

        return strtolower($status) === 'registered' ? 'registered' : 'unregistered';
    }
}
if (!function_exists('getBusinessType')) {
    function getBusinessType()
    {
        $business_Id = session('business_id');
        $business = Business::find($business_Id);
        $businessType = $business->business_type;
        return $businessType ? $businessType : null;
    }
}

if (!function_exists('format_decimal')) {
    function format_decimal($value, int $maxDecimals = 4, bool $asFloat = false)
    {
        if ($value === null || $value === '') {
            return $asFloat ? 0.0 : '';
        }

        $rounded = round((float) $value, $maxDecimals);

        if ($asFloat) {
            return $rounded;
        }

        $formatted = number_format($rounded, $maxDecimals, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');

        return $formatted === '' || $formatted === '-' ? '0' : $formatted;
    }
}
