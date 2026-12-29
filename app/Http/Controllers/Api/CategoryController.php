<?php

namespace App\Http\Controllers\Api;

use App\CatalogueDescriptions;
use App\Http\Controllers\Api\Concerns\ExportsData;
use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CategoryController extends Controller
{
    use ExportsData;

    public function export(Request $request): Response|StreamedResponse
    {
        $query = Category::query()->where('business_id', $request->user()->business_id);

        if ($request->filled('search')) {
            $query->where('name', 'like', '%'.$request->search.'%');
        }

        $categories = $query->withCount('products')->orderBy('name')->get();

        $export = [
            'title' => 'Categories',
            'sections' => [
                [
                    'heading' => 'Categories',
                    'columns' => ['Name', 'Slug', 'Description', 'Products', 'Status'],
                    'rows' => $categories->map(fn ($c) => [
                        $c->name,
                        $c->slug,
                        $c->description ?? '—',
                        (int) $c->products_count,
                        $c->trashed() ? 'Archived' : 'Active',
                    ])->all(),
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $query = Category::query()
                ->where('business_id', $request->user()->business_id);

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where('name', 'like', "%{$search}%");
            }

            if ($request->boolean('trashed')) {
                $query->onlyTrashed();
            }

            $categories = $query->withCount('products')
                ->orderBy('name')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Categories retrieved successfully.',
                'data' => $categories,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve categories.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'description' => 'nullable|string',
            ]);

            $validated['business_id'] = $request->user()->business_id;
            $validated['slug'] = Str::slug($validated['name']);

            // A category always carries a description, so the catalogue never
            // shows a blank cell.
            if (blank($validated['description'] ?? null)) {
                $validated['description'] = CatalogueDescriptions::forCategory($validated['name']);
            }

            $existing = Category::where('business_id', $validated['business_id'])
                ->where('slug', $validated['slug'])
                ->first();

            if ($existing) {
                $validated['slug'] = $validated['slug'].'-'.time();
            }

            $category = Category::create($validated);

            return response()->json([
                'success' => true,
                'message' => 'Category created successfully.',
                'data' => $category,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create category.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $category = Category::where('business_id', $request->user()->business_id)
                ->withCount('products')
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => 'Category retrieved successfully.',
                'data' => $category,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Category not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve category.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $category = Category::where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            $validated = $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'description' => 'nullable|string',
                'is_active' => 'sometimes|boolean',
            ]);

            if (isset($validated['name'])) {
                $slug = Str::slug($validated['name']);
                $existing = Category::where('business_id', $category->business_id)
                    ->where('slug', $slug)
                    ->where('id', '!=', $id)
                    ->first();

                $validated['slug'] = $existing ? $slug.'-'.time() : $slug;
            }

            // Clearing the description falls back to the catalogue wording
            // rather than leaving the row blank.
            if (array_key_exists('description', $validated) && blank($validated['description'])) {
                $validated['description'] = CatalogueDescriptions::forCategory(
                    $validated['name'] ?? $category->name
                );
            }

            $category->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Category updated successfully.',
                'data' => $category,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Category not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update category.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $category = Category::where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            if ($category->products()->count() > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete category. It has associated products.',
                ], 422);
            }

            $category->delete();

            return response()->json([
                'success' => true,
                'message' => 'Category deleted successfully.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Category not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete category.',
            ], 500);
        }
    }
}
