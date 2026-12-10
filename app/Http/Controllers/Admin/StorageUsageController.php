<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Storage used by uploaded photos, for the Super Admin dashboard.
 * Cached for 10 minutes; ?refresh=1 recalculates.
 */
class StorageUsageController extends Controller
{
    use ResponseAPI;

    public function index(Request $request)
    {
        abort_unless(auth()->user()->type === Role::TYPE_SUPER_ADMIN, 403);
        if ($request->boolean('refresh')) {
            Cache::forget('storage_usage_photos');
        }

        $usage = Cache::remember('storage_usage_photos', now()->addMinutes(10), function () {
            $dir = storage_path('app/public/photos');
            $count = 0;
            $bytes = 0;
            $largest = 0;
            if (is_dir($dir)) {
                foreach (new \FilesystemIterator($dir, \FilesystemIterator::SKIP_DOTS) as $file) {
                    if ($file->isFile()) {
                        $count++;
                        $size = $file->getSize();
                        $bytes += $size;
                        $largest = max($largest, $size);
                    }
                }
            }
            $diskFree = @disk_free_space(storage_path()) ?: null;
            $diskTotal = @disk_total_space(storage_path()) ?: null;

            return [
                'location' => $dir,
                'photo_count' => $count,
                'photo_bytes' => $bytes,
                'average_bytes' => $count ? (int) round($bytes / $count) : 0,
                'largest_bytes' => $largest,
                'disk_free_bytes' => $diskFree ? (int) $diskFree : null,
                'disk_total_bytes' => $diskTotal ? (int) $diskTotal : null,
                'calculated_at' => now()->toIso8601String(),
            ];
        });

        $limitMb = config('uploads.photo_limit_mb');
        $usage['limit_bytes'] = $limitMb ? $limitMb * 1048576 : null;
        $usage['image_max_px'] = (int) config('uploads.image_max_px', 1280);
        $usage['image_quality'] = (int) config('uploads.image_quality', 55);

        return $this->success(trans('messages.success'), ['storage' => $usage]);
    }
}
