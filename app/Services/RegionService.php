<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Adapter for the Emsifa Indonesia administrative regions API (MIT). */
class RegionService
{
    private const BASE_URL = 'https://www.emsifa.com/api-wilayah-indonesia/v2';
    private const LEVELS = [
        'province' => ['collection' => 'provinces', 'length' => 2],
        'regency' => ['collection' => 'regencies', 'length' => 4],
        'district' => ['collection' => 'districts', 'length' => 6],
        'village' => ['collection' => 'villages', 'length' => 10],
    ];

    public function listing(string $level, ?string $parent, string $search, int $page, int $limit): array
    {
        $spec = self::LEVELS[$level];
        $parentCode = null;
        if ($level !== 'province') {
            $parentLevel = ['regency' => 'province', 'district' => 'regency', 'village' => 'district'][$level];
            $parentCode = $this->formatCode($parent ?? '', self::LEVELS[$parentLevel]['length']);
        }
        $path = $spec['collection'] . ($parentCode ? '/' . $parentCode : '') . '.json';
        $items = $this->fetch($path);
        if (!is_array($items) || !array_is_list($items)) throw new RuntimeException('Invalid region list');
        $items = array_map(fn ($item) => $this->adapt($level, $item, $parentCode), $items);
        if ($search !== '') {
            $items = array_values(array_filter($items, fn ($item) => mb_stripos($item[$level], $search) !== false));
        }
        return ['data' => array_slice($items, ($page - 1) * $limit, $limit), 'meta' => [
            'limit' => $limit, 'page' => $page, 'total' => count($items),
        ]];
    }

    public function detail(string $level, string $code): array
    {
        $spec = self::LEVELS[$level];
        $dotted = $this->formatCode($code, $spec['length']);
        $data = $this->fetch($spec['collection'] . '/' . $dotted . '.json');
        if (!is_array($data) || array_is_list($data)) throw new RuntimeException('Invalid region detail');
        return $this->adapt($level, $data);
    }

    private function formatCode(string $code, int $length): string
    {
        if (!preg_match('/^[0-9.]+$/', $code)) throw new \InvalidArgumentException('Kode wilayah tidak valid.');
        $digits = str_replace('.', '', $code);
        if (strlen($digits) !== $length) throw new \InvalidArgumentException('Kode wilayah tidak valid.');
        return implode('.', array_filter([substr($digits, 0, 2), substr($digits, 2, 2), substr($digits, 4, 2), substr($digits, 6, 4)], fn ($part) => $part !== ''));
    }

    private function fetch(string $path): array
    {
        return Cache::remember('emsifa-region-v2:' . $path, now()->addDay(), function () use ($path) {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(12)->get(self::BASE_URL . '/' . $path)->throw();
            $data = $response->json('data');
            if (!is_array($data)) throw new RuntimeException('Invalid region response');
            return $data;
        });
    }

    private function adapt(string $level, array $item, ?string $parentCode = null): array
    {
        if (!isset($item['id'], $item['name']) || !is_string($item['id']) || !is_string($item['name'])) {
            throw new RuntimeException('Invalid region entry');
        }
        $code = str_replace('.', '', $item['id']);
        $name = $item['name'];
        if ($level === 'province') return ['code' => $code, 'province' => $name];
        if ($level === 'regency') {
            $type = preg_match('/^(Kota|Kabupaten)\s+/iu', $name, $matches) ? $matches[1] : 'Kabupaten';
            $name = preg_replace('/^(Kota|Kabupaten)\s+/iu', '', $name);
            return ['code' => $code, 'province' => $item['province']['name'] ?? str_replace('.', '', $parentCode ?? substr($code, 0, 2)), 'regency' => $name, 'type' => $type];
        }
        if ($level === 'district') return ['code' => $code, 'regency' => $item['regency']['name'] ?? str_replace('.', '', $parentCode ?? substr($code, 0, 4)), 'district' => $name];
        return ['code' => $code, 'district' => $item['district']['name'] ?? str_replace('.', '', $parentCode ?? substr($code, 0, 6)), 'village' => $name, 'postalCode' => (string) ($item['postal_code'] ?? '')];
    }
}
