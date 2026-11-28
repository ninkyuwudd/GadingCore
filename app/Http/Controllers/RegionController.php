<?php

namespace App\Http\Controllers;

use App\Services\RegionService;
use App\Traits\ResponseAPI;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class RegionController extends Controller
{
    use ResponseAPI;

    public function index(Request $request, string $level, RegionService $regions)
    {
        $names = ['province' => 'provinces', 'regency' => 'regencies', 'district' => 'districts', 'village' => 'villages'];
        abort_unless(isset($names[$level]), 404);
        $data = $request->validate([
            'provinceCode' => 'nullable|string|max:20', 'regencyCode' => 'nullable|string|max:20',
            'districtCode' => 'nullable|string|max:20', 'name' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1|max:100000', 'limit' => 'nullable|integer|min:1',
        ]);
        $parent = match ($level) {
            'regency' => $data['provinceCode'] ?? null,
            'district' => $data['regencyCode'] ?? null,
            'village' => $data['districtCode'] ?? null,
            default => null,
        };
        try {
            $list = $regions->listing($level, $parent, $data['name'] ?? '', (int) ($data['page'] ?? 1), min((int) ($data['limit'] ?? 10), 1000));
            return $this->success(trans('messages.success'), [$names[$level] . '_paginated' => $list]);
        } catch (InvalidArgumentException $e) {
            return $this->error('Kode wilayah tidak valid.', [], 422);
        } catch (Throwable $e) {
            Log::warning('Layanan data wilayah tidak tersedia.', ['exception' => get_class($e)]);
            return $this->error('Data wilayah sementara tidak tersedia.', [], 503);
        }
    }

    public function show(string $level, string $code, RegionService $regions)
    {
        abort_unless(in_array($level, ['province', 'regency', 'district', 'village'], true), 404);
        try {
            return $this->success(trans('messages.success'), [$level => $regions->detail($level, $code)]);
        } catch (InvalidArgumentException $e) {
            return $this->error('Kode wilayah tidak valid.', [], 422);
        } catch (Throwable $e) {
            Log::warning('Layanan data wilayah tidak tersedia.', ['exception' => get_class($e)]);
            return $this->error('Data wilayah sementara tidak tersedia.', [], 503);
        }
    }
}
