<?php

namespace App\Http\Controllers\Api;

use App\CatalogueDescriptions;
use App\Http\Controllers\Api\Concerns\ExportsData;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BrandController extends Controller
{
    use ExportsData;

    public function export(Request $request): Response|StreamedResponse
    {
        $query = Brand::query()->where('business_id', $request->user()->business_id);

        if ($request->filled('search')) {
            $query->where('name', 'like', '%'.$request->search.'%');
        }

        $brands = $query->withCount('products')->orderBy('name')->get();

        $export = [
            'title' => 'Brands',
            'sections' => [
                [
                    'heading' => 'Brands',
                    'columns' => ['Name', 'Slug', 'Description', 'Products', 'Status'],
                    'rows' => $brands->map(fn ($b) => [
                        $b->name,
                        $b->slug,
                        $b->description ?? '—',
                        (int) $b->products_count,
                        $b->trashed() ? 'Archived' : 'Active',
                    ])->all(),
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $query = Brand::query()
                ->where('business_id', $request->user()->business_id);

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where('name', 'like', "%{$search}%");
            }

            if ($request->boolean('trashed')) {
                $query->onlyTrashed();
            }

            $brands = $query->withCount('products')
                ->orderBy('name')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Brands retrieved successfully.',
                'data' => $brands,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve brands.',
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

            // A brand always carries a description, so the catalogue never
            // shows a blank cell.
            if (blank($validated['description'] ?? null)) {
                $validated['description'] = CatalogueDescriptions::forBrand($validated['name']);
            }

            $existing = Brand::where('business_id', $validated['business_id'])
                ->where('slug', $validated['slug'])
                ->first();

            if ($existing) {
                $validated['slug'] = $validated['slug'].'-'.time();
            }

            $brand = Brand::create($validated);

            return response()->json([
                'success' => true,
                'message' => 'Brand created successfully.',
                'data' => $brand,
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
                'message' => 'Failed to create brand.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $brand = Brand::where('business_id', $request->user()->business_id)
                ->withCount('products')
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => 'Brand retrieved successfully.',
                'data' => $brand,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Brand not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve brand.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $brand = Brand::where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            $validated = $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'description' => 'nullable|string',
                'is_active' => 'sometimes|boolean',
            ]);

            if (isset($validated['name'])) {
                $slug = Str::slug($validated['name']);
                $existing = Brand::where('business_id', $brand->business_id)
                    ->where('slug', $slug)
                    ->where('id', '!=', $id)
                    ->first();

                $validated['slug'] = $existing ? $slug.'-'.time() : $slug;
            }

            // Clearing the description falls back to the catalogue wording
            // rather than leaving the row blank.
            if (array_key_exists('description', $validated) && blank($validated['description'])) {
                $validated['description'] = CatalogueDescriptions::forBrand(
                    $validated['name'] ?? $brand->name
                );
            }

            $brand->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Brand updated successfully.',
                'data' => $brand,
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
                'message' => 'Brand not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update brand.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $brand = Brand::where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            if ($brand->products()->count() > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete brand. It has associated products.',
                ], 422);
            }

            $brand->delete();

            return response()->json([
                'success' => true,
                'message' => 'Brand deleted successfully.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Brand not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete brand.',
            ], 500);
        }
    }
}
