# Audit & Implementation Plan

## 1. Root-Cause Map Grouping
The runtime failures stem from three core architectural disconnects:
- **Disconnect A (Preparation Drift)**: Controllers independently assemble queries instead of delegating to a centralized model scope or service. (Causes Bug 2, Bug 5, Bug 12).
- **Disconnect B (Serialization Drift)**: Relying on `->response()->getData(true)` which behaves differently based on whether a paginator or a plain Eloquent Collection is passed. (Causes Bug 9).
- **Disconnect C (Missing Context in Relationships)**: When models are loaded as relationships (`load()`, `includes[]`), the current context (e.g. Public vs Admin vs Trashed) and required metadata (e.g., dynamic `withCount`) are not injected into the eager load. (Causes Bug 3, Bug 4, Bug 13).

---

## Exact Causes of Specific Bugs

### 2. Exact cause of missing first-page `featured_reference_time` (Bug 1)
- `Product::scopeApplyIndexFilters()` generates `now()->timestamp` if `featured_reference_time` is absent.
- `Product::scopeApplyIndexSort()` does the exact same thing independently and merges it into `$request`. 
- However, if the `featured` filter wasn't explicitly applied, the sort scope assigns it, but by then it's too late for the global `$request` context (used by `ProductResource`) or the filter scope (if they evaluated at different seconds). The timestamp is not uniformly generated and injected at the start of the request lifecycle, meaning `request()->has('featured_reference_time')` fails during collection formatting on Page 1.

### 3. Exact cause of `new=0` (Bug 7)
- In `Product::scopeApplyIndexFilters`, the logic is `if ($request->has('new') && filter_var($request->new, FILTER_VALIDATE_BOOLEAN))`.
- When `new=0` is passed, `filter_var` returns `false`, causing the `if` statement to skip completely. The query remains unfiltered, returning *all* products instead of evaluating `new=0` to "not new".

### 4. Exact cause of Public Product Show 500 (Bug 8)
- `Public/ProductController.php` mistakenly imports `use App\Http\Requests\ProductGetRequest;` (which does not exist) instead of `use App\Http\Requests\Product\ProductGetRequest;`. This triggers a fatal `TypeError` during Route Model Binding.

### 5. Exact cause of Supplier Show `includes[]=categories` 500 (Bug 4)
- In `Admin/SupplierController@show`, the controller attempts to map `categories` to a non-existent Eloquent relationship `$supplier->load('productsCategories')`. 
- Supplier categories are *derived* programmatically via `SupplierService::loadDerivedCategories()`, not an Eloquent relation. Calling `load()` triggers a "Call to undefined relationship" Exception.

### 6. Exact cause of `paginate=0` turning `data` into an object (Bug 9)
- For `paginate=0`, `$query->paginateOrLimit()` returns a plain `Eloquent\Collection`.
- `CategoryResource::collection(...)->response()->getData(true)` on a plain collection returns a flat numerical array `[ ['id'=>1], ['id'=>2] ]`.
- Controllers manually append `$data['meta']['total_count'] = ...` to this array.
- Mixing numeric indexes (`0`, `1`) with a string index (`"meta"`) forces `json_encode` to serialize the array as a JSON Object `{"0": {}, "1": {}, "meta": {}}` instead of a List. `ApiResponseTrait` then misses the `data` key and wraps the entire object in another `data` envelope.

### 7. Exact cause of Category Index vs Show vs relationship count drift (Bug 2 & 12)
- `CategoryController@index` uses `scopeApplyIndexFilters()` which injects `withCount(['products'])` into the `children` relationship dynamically.
- `CategoryController@show` uses `$category->load(['children'])` without injecting the `withCount` closures.
- Therefore, children loaded via `Show` omit counts, causing them to default to `0` in `CategoryResource`.

### 8. Exact cause of Supplier `products_count` drift (Bug 5)
- In `Supplier::scopeApplyIndexFilters`, `$query->withCount('products')` is applied.
- Immediately after, `$query->select('suppliers.*')->selectSub(...)` is called.
- In Laravel, calling `select()` *after* `withCount()` overrides the internal `select` array, completely wiping the `products_count` subquery. The resource receives no count attribute and defaults to `0`.

### 9. Exact cause of Trashed relationship/count loss (Bug 6 & 11)
- Trashed resources use standard relationships (`withCount('products')`, `hasMany(Product::class)`).
- Because a soft-deleted Supplier force-cascades deletion to its Products, the products are also soft-deleted. Standard Eloquent relationships exclude `deleted_at IS NOT NULL` records, resulting in `0` counts for Trashed Suppliers.

---

## 10. Full Endpoint Audit Matrix

| Resource | Entry Point | Context | Bug/Issue Found? |
|----------|-------------|---------|------------------|
| Product | Pub Index | Active | Missing canonical `featured` prep |
| Product | Pub Show | Active | **500 Error** (Namespace Bug 8) |
| Product | Adm Index | Active | Meta object corruption (Bug 9) |
| Product | Adm Show | Active | Missing relation preparation |
| Product | Adm Trashed | Trashed | Excludes soft-deleted relations |
| Supplier | Pub Index | Active | Select overrides withCount (Bug 5)|
| Supplier | Pub Show | Active | Cannot load `categories` include |
| Supplier | Adm Index | Active | Select overrides withCount |
| Supplier | Adm Show | Active | **500 Error** (Relation Bug 4) |
| Supplier | Adm Trashed | Trashed | Counts are 0 for deleted relations |
| Category | Pub Index | Active | Meta object corruption (Bug 9) |
| Category | Pub Show | Active | Child counts are 0 (Bug 2, 12) |
| Category | Adm Index | Active | Meta object corruption (Bug 9) |
| Category | Adm Show | Active | Child counts are 0 (Bug 2, 12) |
| Category | Adm Trashed | Trashed | Consistent (Fixed previously) |

## 11. Full Include/Relationship Audit Matrix

| Resource | Relationship | Exposed Where | Current Prep | Bug/Proposed |
|----------|--------------|---------------|--------------|--------------|
| Product | Supplier | Includes | `load('supplier')` | Supplier missing counts |
| Product | Category | Includes | `load('category')` | Category missing counts |
| Supplier | Categories | Includes | Fails on Show | Use `Service::loadDerivedCategories` everywhere |
| Category | Children | Show, Includes| `load('children')` | **Bug 2**: Missing `withCount` injections. Add canonical prep. |

---

## 12. Proposed Canonical Read/Query Preparation Architecture

Instead of controllers assembling `$query->withCount(...)` manually, we will introduce a standard canonical query preparation method for each Resource. 

**Concept:**
```php
// Category.php
public function scopePrepareResourceContext($query, $context = 'public', $includes = []) { ... }
```
- A centralized `scopePrepareResourceContext` that takes context (`public`, `admin`, `trashed`) and an array of requested includes.
- It will consistently apply:
  - Canonical `select()` definitions *before* `withCount()`.
  - Canonical `withCount()` (including `withTrashed()` when context is `trashed`).
  - Canonical nested relationship preparation (e.g., injecting `withCount` into `children` eager loads).

Controllers for Index/Show/Nested endpoints will all call this exact same scope before pagination or serialization.

---

## 13. Exact Files That Would Change

1. `app/Models/Product.php`
2. `app/Models/Supplier.php`
3. `app/Models/Category.php`
4. `app/Http/Controllers/Public/ProductController.php`
5. `app/Http/Controllers/Public/SupplierController.php`
6. `app/Http/Controllers/Public/CategoryController.php`
7. `app/Http/Controllers/Admin/ProductController.php`
8. `app/Http/Controllers/Admin/SupplierController.php`
9. `app/Http/Controllers/Admin/CategoryController.php`
10. `app/Http/Requests/Product/ProductIndexRequest.php`
11. `app/Traits/ApiResponseTrait.php`
12. `app/Services/SupplierService.php`

---

## 14. Exact Responsibilities of Each Proposed Change

- **Product/Supplier/Category Models**: Gain a `scopePrepareResourceContext` to strictly handle `withCount` and exact relationship injections based on context. Fix the `select` vs `withCount` ordering issue inside `Supplier`. Fix `new=0` inside `Product`.
- **ProductIndexRequest**: Add `prepareForValidation()` to globally default `featured_reference_time = now()->timestamp` so it is uniform for the entire request lifecycle (Fixes Bug 1).
- **ApiResponseTrait / Controllers**: Standardize collection formatting by calling `resolve()` on the ResourceCollection, explicitly constructing `['data' => $resolved, 'meta' => ...]` to guarantee JSON structure regardless of `paginate=0` (Fixes Bug 9).
- **Public/ProductController**: Fix the namespace for `ProductGetRequest` (Fixes Bug 8).
- **Admin/SupplierController & Public/SupplierController**: Remove arbitrary Eloquent `load('productsCategories')`. Route all include requests for `categories` through `SupplierService::loadDerivedCategories(collect([$supplier]))` (Fixes Bug 4).
- **SupplierService**: Modify `loadDerivedCategories()` to query the `Category` model using `Category::prepareResourceContext(...)` to ensure the derived categories inherit accurate counts. (Fixes Bug 13).

---

## 15. Existing Duplicated Code to Remove
- Controllers (`Admin/CategoryController`, `Public/CategoryController`) currently manually defining `loadCount(['products', 'children'])` in their `@show` methods.
- The `selectSub` logic repeated in `SupplierController@show` and `Supplier::scopeApplyIndexFilters`.
- Manually appended `['meta'] = []` arrays across 12 different index/trashed methods.

---

## 16. How Public/Admin/Trashed Semantics Remain Separated
The `$context` parameter in `prepareResourceContext($query, $context)` dictates rules:
- `public`: Appends `publiclyEligible()` to counts and scopes.
- `admin`: Normal full counts.
- `trashed`: Modifies relationship loading (e.g. `withCount(['products' => fn($q) => $q->withTrashed()])`) to expose data hidden by SoftDeletes.

---

## 17. How Resources Remain Query-Free
Resources will continue to use `$this->products_count ?? 0`. They will never perform `count()` or query relationships themselves. They purely serialize the data accurately prepared by `prepareResourceContext`.

---

## 18. How N+1 Is Prevented
`prepareResourceContext` will centrally define the exact eager loads (`with`) and aggregates (`withCount`) mapping to the requested `includes[]`, ensuring that everything `Resource` will ask for is preemptively loaded.

---

## 19. How `paginate=0` and Cursor Share One Envelope
By modifying the controllers to construct the shape manually:
```php
$resolvedData = MyResource::collection($models)->resolve();
$response = [
    'data' => $resolvedData,
    'meta' => ['total_count' => $totalCount]
];
```
This forces `$resolvedData` to remain an array (JSON list), completely bypassing the `json_encode` object-corruption flaw in `response()->getData(true)`.

---

## 20. How counts and metadata are produced
- `count`: Handled by `ApiResponseTrait` via `count($response['data'])`.
- `total_count`: Fetched via `(clone $query)->count()` before pagination and passed explicitly in controllers.
- `total_trashed`: Same as `total_count`, passed explicitly.
- `featured_reference_time`: Bootstrapped globally in `ProductIndexRequest` and merged into the request. Passed to the client via `ProductResource::formatCollectionData()`.

---

## 21. Test Fixture Design
```php
public function createCanonicalFixture() {
    $parentA = Category::factory()->create();
    $childA1 = Category::factory()->create(['parent_id' => $parentA->id]);
    $supplier1 = Supplier::factory()->create();
    
    // Test states
    Product::factory()->create(['category_id' => $parentA->id, 'supplier_id' => $supplier1->id]);
    Product::factory()->create(['category_id' => $childA1->id, 'supplier_id' => $supplier1->id, 'deleted_at' => now()]);
}
```
This single dense fixture validates Parent counts, Child counts, active Supplier counts, Trashed Supplier cascade counts, and Category-in-Supplier includes.

---

## 22. Exact Regression Tests to Add
1. `test_featured_reference_time_exposed_on_page_one()`
2. `test_product_new_boolean_filters_absent_1_0()`
3. `test_public_product_show_resolves_without_500()`
4. `test_supplier_show_categories_include_resolves()`
5. `test_paginate_zero_returns_array_data_not_object()`
6. `test_category_show_counts_match_index_counts()`
7. `test_trashed_supplier_counts_include_cascaded_products()`

---

## 23. Genuine Ambiguities Requiring Decision
**Category Counts Inside Supplier Include (Bug 13):**
When a client requests `suppliers?includes[]=categories`:
Should the attached Category's `products_count` represent:
**A)** The global product count for that Category in the system?
**B)** Only the products supplied by *this specific Supplier* in that Category?
*Recommendation*: **A** (Global Context). Attempting to restrict counts per-supplier violates standard serialization rules (the Category resource wouldn't know which Supplier context it's in), and keeping global counts aligns perfectly with standard REST semantics. Please confirm you agree with **A**. 

I am ready to implement once you approve the plan and provide a decision on point 23.
