<?php

namespace App\Http\Controllers;

use App\Entities\Banner;
use App\Traits\ResponseAPI;

class BannerController extends Controller
{
    use ResponseAPI;

    /**
     * Active banners for the mobile app (any logged-in user), in display order.
     */
    public function active()
    {
        $banners = Banner::query()->activeOrdered()
            ->get(['id', 'title', 'image', 'link_url', 'sort_order']);

        return $this->success(trans('messages.success'), ['banners' => $banners]);
    }
}
