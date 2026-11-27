<?php

namespace App\Http\Controllers;

use App\Traits\ResponseAPI;
use Illuminate\Http\Request;
use Intervention\Image\ImageManagerStatic as Image;

class ImageController extends Controller
{
    use ResponseAPI;

    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|image|mimes:jpeg,png,jpg,gif,svg',
        ]);

        // Resize file using intervention/image
        $image = $request->file('file');
        $image_resize = Image::make($image->getRealPath());
        $image_resize->resize(512, null, function ($constraint) {
            $constraint->aspectRatio();
        });
        // generate random four digit number hash
        $number = random_int(1000, 9999);
        $extension = $image->getClientOriginalExtension();
        $new_name = date('Ymdhis') . '-' . $number . '.' . $extension;
        $image_path = 'photos/' . $new_name;
        $image_resize->save(storage_path('app/public/' . $image_path));

        // get image public path
        $image_url = asset('storage/' . $image_path);
        $response = [
            'image_path' =>  $image_path,
            'image_url' => $image_url,
        ];

        return $this->success('Image uploaded successfully', $response);
    }
}
