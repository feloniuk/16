<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAdminNoteRequest;
use App\Http\Requests\UpdateAdminNoteRequest;
use App\Models\AdminNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AdminNoteController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $isAdmin = $user->role === 'admin';
        $tab = $isAdmin && $request->query('tab') !== 'shared' ? 'mine' : 'shared';
        $search = trim((string) $request->query('search'));

        $notes = AdminNote::query()
            ->with('user')
            ->when($tab === 'mine', fn ($query) => $query->where('user_id', $user->id))
            ->when($tab === 'shared', fn ($query) => $query->where('visibility', AdminNote::VISIBILITY_SHARED))
            ->when($search !== '', fn ($query) => $query->where('body', 'like', "%{$search}%"))
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin-notes.index', compact('notes', 'tab', 'search', 'isAdmin'));
    }

    public function store(StoreAdminNoteRequest $request): RedirectResponse
    {
        $data = $request->validated();

        AdminNote::create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'visibility' => $data['visibility'],
            'source' => 'web',
        ]);

        return back()->with('success', 'Нотатку додано');
    }

    public function update(UpdateAdminNoteRequest $request, AdminNote $adminNote): RedirectResponse
    {
        Gate::authorize('update', $adminNote);

        $adminNote->update($request->validated());

        return back()->with('success', 'Нотатку оновлено');
    }

    public function destroy(AdminNote $adminNote): RedirectResponse
    {
        Gate::authorize('delete', $adminNote);

        $adminNote->delete();

        return back()->with('success', 'Нотатку видалено');
    }
}
