<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

Route::get('/messages', function (Request $request) {
    $type = $request->input('type', 'success');
    $status = $request->input('status', 'info');

    $view = 'messages.success';
    if ($type === 'error') {
        $view = 'messages.error';
    }

    $title = trans('messages.success');
    if ($type === 'error') {
        $title = trans('messages.error');
    }
    $messages = trans('messages.info');
    if ($status) {
        $messages = trans('messages.'.$status);
    }

    return view($view, ['type' => $type, 'title' => $title, 'message' => $messages ]);
})->name('messages');
