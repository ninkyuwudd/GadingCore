<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Entities\Banner;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Banner management from the web. Images are uploaded first through
 * POST /v1/image/upload; the returned image_path is stored here.
 */
class BannerController extends Controller
{
    use ResponseAPI;

    private function authorizeManager(): void
    {
        abort_unless(in_array(auth()->user()->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN], true), 403);
    }

    private function rules(bool $creating): array
    {
        return [
            'title' => 'nullable|string|max:120',
            'image' => [$creating ? 'required' : 'sometimes', 'string', 'max:255', 'regex:/^photos\/[A-Za-z0-9\-]+\.(jpg|png|gif|webp)$/'],
            'link_url' => 'nullable|url|max:255',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'is_active' => 'nullable|boolean',
        ];
    }

    private function deleteImage(?string $path): void
    {
        if ($path && Str::startsWith($path, 'photos/')) {
            Storage::disk('public')->delete($path);
        }
    }

    public function index()
    {
        $this->authorizeManager();
        $banners = Banner::query()->orderBy('sort_order')->orderBy('created_at')->get();

        return $this->success(trans('messages.success'), ['banners' => $banners]);
    }

    public function create(Request $request)
    {
        $this->authorizeManager();
        $validator = Validator::make($request->all(), $this->rules(true));
        if ($validator->fails()) {
            return $this->error(trans('messages.validation_error'), $validator->errors(), 422);
        }
        $data = $validator->validated();

        $banner = Banner::create([
            'id' => (string) Str::uuid(),
            'title' => $data['title'] ?? null,
            'image' => $data['image'],
            'link_url' => $data['link_url'] ?? null,
            'sort_order' => $data['sort_order'] ?? ((int) Banner::max('sort_order') + 1),
            'is_active' => $data['is_active'] ?? true,
            'created_by' => auth()->id(),
        ]);

        return $this->success(trans('messages.data_created'), ['banner' => $banner]);
    }

    public function update(Request $request, string $id)
    {
        $this->authorizeManager();
        $banner = Banner::find($id);
        if (!$banner) {
            return $this->error(trans('messages.not_found'), [], 404);
        }
        $validator = Validator::make($request->all(), $this->rules(false));
        if ($validator->fails()) {
            return $this->error(trans('messages.validation_error'), $validator->errors(), 422);
        }
        $data = $validator->validated();

        $previousImage = $banner->image;
        $banner->fill($data)->save();
        if (isset($data['image']) && $data['image'] !== $previousImage) {
            $this->deleteImage($previousImage);
        }

        return $this->success(trans('messages.data_updated'), ['banner' => $banner->fresh()]);
    }

    public function delete(string $id)
    {
        $this->authorizeManager();
        $banner = Banner::find($id);
        if (!$banner) {
            return $this->error(trans('messages.not_found'), [], 404);
        }
        $image = $banner->image;
        $banner->delete();
        $this->deleteImage($image);

        return $this->success(trans('messages.success'), []);
    }
}
