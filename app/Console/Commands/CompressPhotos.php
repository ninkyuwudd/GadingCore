<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManagerStatic as Image;

/**
 * Shrinks photos that were stored before upload compression existed.
 * Files keep their name and path; a file is only replaced when the new
 * version is smaller.
 *
 *   php artisan photos:compress --dry-run   (only report)
 *   php artisan photos:compress
 */
class CompressPhotos extends Command
{
    protected $signature = 'photos:compress
        {--dry-run : Only report what would change}
        {--min-kb=150 : Skip files smaller than this size (KB) that are already within the max pixel size}';

    protected $description = 'Resize and re-compress stored photos (storage/app/public/photos) to save server space';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $maxPx = max(320, (int) config('uploads.image_max_px', 1280));
        $quality = min(100, max(10, (int) config('uploads.image_quality', 55)));
        $minBytes = max(0, (int) $this->option('min-kb')) * 1024;
        $dryRun = (bool) $this->option('dry-run');

        $files = array_values(array_filter($disk->files('photos'), function ($path) {
            return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
        }));
        $this->info(count($files) . " foto ditemukan. Batas {$maxPx}px, kualitas {$quality}%" . ($dryRun ? ' (dry run)' : ''));

        $before = 0;
        $after = 0;
        $changed = 0;
        $failed = 0;
        $bar = $this->output->createProgressBar(count($files));

        foreach ($files as $path) {
            $bar->advance();
            $full = $disk->path($path);
            $size = filesize($full) ?: 0;
            $before += $size;
            try {
                $image = Image::make($full);
                $tooBig = $image->width() > $maxPx || $image->height() > $maxPx;
                if (!$tooBig && $size < $minBytes) {
                    $after += $size;
                    $image->destroy();
                    continue;
                }
                $image->orientate();
                $image->resize($maxPx, $maxPx, function ($constraint) {
                    $constraint->aspectRatio();
                    $constraint->upsize();
                });
                $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $encoded = (string) $image->encode($extension === 'jpeg' ? 'jpg' : $extension, $quality);
                $image->destroy();

                if (strlen($encoded) < $size) {
                    if (!$dryRun) {
                        file_put_contents($full, $encoded);
                    }
                    $after += strlen($encoded);
                    $changed++;
                } else {
                    $after += $size;
                }
            } catch (\Throwable $e) {
                $after += $size;
                $failed++;
            }
        }
        $bar->finish();
        $this->newLine(2);

        Cache::forget('storage_usage_photos');
        $this->table(['Foto diperkecil', 'Gagal dibaca', 'Sebelum', 'Sesudah', 'Hemat'], [[
            $changed,
            $failed,
            $this->mb($before),
            $this->mb($after),
            $this->mb(max(0, $before - $after)),
        ]]);
        if ($dryRun) {
            $this->warn('Dry run: belum ada file yang diubah. Jalankan tanpa --dry-run untuk menerapkan.');
        }

        return self::SUCCESS;
    }

    private function mb(int $bytes): string
    {
        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }
}
