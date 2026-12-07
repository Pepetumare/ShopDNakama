<?php

namespace App\Http\Controllers\Housekeeping;

use App\Http\Controllers\Controller;
use App\Http\Requests\Housekeeping\CategoryRequest;
use App\Models\Category;
use App\Support\CatalogMedia;
use App\Support\CategoryIconCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class CategoryController extends Controller
{
    public function index(): View
    {
        return view('housekeeping.categories.index', ['categories' => Category::withCount('products')->orderBy('sort_order')->orderBy('name')->paginate(15)]);
    }

    public function create(): View
    {
        return $this->form(new Category(['is_active' => true, 'sort_order' => 0, 'image_source' => 'none']));
    }

    public function store(CategoryRequest $request, CatalogMedia $media): RedirectResponse
    {
        return $this->save($request, new Category, $media);
    }

    public function edit(Category $category): View
    {
        return $this->form($category);
    }

    public function update(CategoryRequest $request, Category $category, CatalogMedia $media): RedirectResponse
    {
        return $this->save($request, $category, $media);
    }

    public function status(Request $request, Category $category): RedirectResponse
    {
        $category->update($request->validate(['is_active' => ['required', 'boolean']]));

        return back()->with('status', 'Estado de la categoría actualizado.');
    }

    private function save(CategoryRequest $request, Category $category, CatalogMedia $media): RedirectResponse
    {
        $data = $request->validated();
        $path = null;
        $oldPath = $category->image;
        try {
            if ($request->hasFile('image')) {
                $path = $media->store($request->file('image'), 'categories');
            }
            DB::transaction(function () use ($request, $category, $path, $data) {
                $category->fill(Arr::except($data, ['image', 'remove_image', 'image_source', 'icon_key']));
                $category->image_source = $data['image_source'];
                $category->icon_key = $data['image_source'] === 'icon' ? $data['icon_key'] : null;
                if ($path) {
                    $category->image = $path;
                } elseif ($request->boolean('remove_image')) {
                    $category->image = null;
                }
                $category->save();
            });
        } catch (Throwable $error) {
            $media->discard($path);
            throw $error;
        }
        if ($oldPath !== $category->image) {
            $media->discard($oldPath);
        }

        return to_route('housekeeping.categories.edit', $category)->with('status', 'Categoría guardada correctamente.');
    }

    private function form(Category $category): View
    {
        return view('housekeeping.categories.form', [
            'category' => $category,
            'icons' => CategoryIconCatalog::choices($category->icon_key),
        ]);
    }
}
