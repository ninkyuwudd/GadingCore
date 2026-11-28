<?php

namespace App\Http\Controllers;

use App\Traits\ResponseAPI;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Intervention\Image\ImageManagerStatic as Image;
use RuntimeException;
use Throwable;

class ImageController extends Controller
{
    use ResponseAPI;

    public function upload(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|image|mimes:jpeg,png,gif,webp|max:10240',
        ]);
        if ($validator->fails()) {
            return $this->error('Foto tidak valid atau terlalu besar. Gunakan JPEG, PNG, GIF, atau WebP hingga 10 MB.', $validator->errors(), 422);
        }

        try {
            $image = $request->file('file');
            $extension = $image->guessExtension();
            $extension = $extension === 'jpeg' ? 'jpg' : $extension;
            $image_path = 'photos/' . Str::uuid() . '.' . $extension;
            $image_resize = Image::make($image->getRealPath());
            $image_resize->orientate();
            $image_resize->resize(1600, 1600, function ($constraint) {
                $constraint->aspectRatio();
                $constraint->upsize();
            });
            if (!Storage::disk('public')->put($image_path, (string) $image_resize->encode($extension, 85))) {
                throw new RuntimeException('Unable to save uploaded image.');
            }
        } catch (Throwable $e) {
            report($e);
            return $this->error('Foto gagal disimpan. Silakan coba lagi.', [], 500);
        }

        // get image public path
        $image_url = asset('storage/' . $image_path);
        $response = [
            'image_path' =>  $image_path,
            'image_url' => $image_url,
        ];

        return $this->success('Image uploaded successfully', $response);
    }
}
