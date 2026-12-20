<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Entities\NoteSuggestion;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Quick suggestions for the note written when a booking is accepted.
 *
 *   GET    /api/v1/admin/note-suggestion           every staff member (app + web)
 *   POST   /api/v1/admin/note-suggestion           admin: add
 *   PUT    /api/v1/admin/note-suggestion/reorder   admin: {ids: [...]} in the new order
 *   PUT    /api/v1/admin/note-suggestion/{id}      admin: rename
 *   DELETE /api/v1/admin/note-suggestion/{id}      admin: remove
 */
class NoteSuggestionController extends Controller
{
    use ResponseAPI;

    private function list()
    {
        return NoteSuggestion::orderBy('sort_order')->orderBy('id')->get(['id', 'label', 'sort_order']);
    }

    private function ensureAdmin(): void
    {
        abort_unless(in_array(auth()->user()->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN], true), 403);
    }

    public function index()
    {
        abort_if(auth()->user()->type === Role::TYPE_CUSTOMER, 403);
        return $this->success(trans('messages.success'), ['suggestions' => $this->list()]);
    }

    public function store(Request $request)
    {
        $this->ensureAdmin();
        $data = $request->validate(['label' => 'required|string|max:100']);
        NoteSuggestion::create([
            'label' => trim($data['label']),
            'sort_order' => (int) NoteSuggestion::max('sort_order') + 1,
        ]);
        return $this->success(trans('messages.success'), ['suggestions' => $this->list()]);
    }

    public function update(Request $request, $id)
    {
        $this->ensureAdmin();
        $data = $request->validate(['label' => 'required|string|max:100']);
        NoteSuggestion::findOrFail($id)->update(['label' => trim($data['label'])]);
        return $this->success(trans('messages.success'), ['suggestions' => $this->list()]);
    }

    public function reorder(Request $request)
    {
        $this->ensureAdmin();
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer']);
        DB::transaction(function () use ($data) {
            foreach (array_values($data['ids']) as $i => $id) {
                NoteSuggestion::whereKey($id)->update(['sort_order' => $i]);
            }
        });
        return $this->success(trans('messages.success'), ['suggestions' => $this->list()]);
    }

    public function destroy($id)
    {
        $this->ensureAdmin();
        NoteSuggestion::findOrFail($id)->delete();
        return $this->success(trans('messages.success'), ['suggestions' => $this->list()]);
    }
}
