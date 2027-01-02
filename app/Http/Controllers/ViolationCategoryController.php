<?php

namespace App\Http\Controllers;

use App\Models\ViolationCategory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ViolationCategoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('violation-categories', [
            'categories' => ViolationCategory::where('archived', false)->withExists('violationRecords')->orderBy('code')->get(),
        ]);
    }

    public function save(Request $request, ?int $category = null): RedirectResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:30',
            'name' => 'required|string|max:120',
            'category_group' => 'required|in:uniform,discipline,other',
            'severity_level' => 'required|in:minor,moderate,major',
            'default_sanction' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
            'notify_parent' => 'required|boolean',
            'revision' => 'required|integer|min:1',
        ]);
        $revision = (int) $data['revision'];
        unset($data['revision']);
        $data['code'] = mb_strtoupper($data['code']);
        try {
            DB::transaction(function () use ($category, $data, $revision) {
                $current = $category ? ViolationCategory::lockForUpdate()->findOrFail($category) : null;
                if ($current && ($current->archived || $current->revision != $revision)) {
                    throw ValidationException::withMessages(['code' => 'Versi telah berubah. Muat ulang daftar kategori.']);
                }
                $nextRevision = $current ? $current->revision + 1 : 1;
                if ($current && $current->violationRecords()->exists()) {
                    $current->archived = true;
                    $current->is_active = false;
                    $current->save();
                    $current = null;
                }
                $model = $current ?? new ViolationCategory;
                $model->revision = $nextRevision;
                $model->fill($data)->save();
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Kode kategori sudah digunakan.']);
        }

        return back();
    }
}
