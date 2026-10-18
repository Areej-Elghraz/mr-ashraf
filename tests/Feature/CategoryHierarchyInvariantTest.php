<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeletionBlock;
use App\Models\Product;
use App\Models\User;
use App\Models\VisibilityBlock;
use App\Services\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Category hierarchy is exactly two levels (Parent -> Child): only an ACTIVE, TOP-LEVEL
 * Category can be used as parent_id, on Store and Update.
 */
class CategoryHierarchyInvariantTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function provenanceSnapshot(): array
    {
        return [
            VisibilityBlock::orderBy('id')->get()->toArray(),
            DeletionBlock::orderBy('id')->get()->toArray(),
        ];
    }

    public function test_store_parent_and_child_under_active_top_level_parent(): void
    {
        $this->withHeaders($this->headers)->post('/api/v1/admin/categories', [
            'name' => 'Top Level',
            'image' => UploadedFile::fake()->image('p.jpg'),
            'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
        ])->assertCreated()->assertJsonMissingPath('data.parent');

        $parent = Category::where('name', 'Top Level')->firstOrFail();
        $this->assertNull($parent->parent_id);

        $this->withHeaders($this->headers)->postJson('/api/v1/admin/categories', ['name' => 'Child', 'parent_id' => $parent->id])
            ->assertCreated()
            ->assertJsonPath('data.parent.id', $parent->id);
    }

    public function test_store_rejects_a_child_as_parent_and_creates_nothing(): void
    {
        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $child = Category::factory()->create(['parent_id' => $parent->id]);

        $countBefore = Category::withTrashed()->count();
        $provenanceBefore = $this->provenanceSnapshot();

        $this->withHeaders($this->headers)->postJson('/api/v1/admin/categories', ['name' => 'Grandchild', 'parent_id' => $child->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        $this->assertSame($countBefore, Category::withTrashed()->count());
        $this->assertDatabaseMissing('categories', ['name' => 'Grandchild']);
        $this->assertSame($provenanceBefore, $this->provenanceSnapshot());
        $this->assertSame(0, Category::whereIn('parent_id', Category::whereNotNull('parent_id')->select('id'))->count());
    }

    public function test_store_rejects_soft_deleted_parent_and_accepts_hidden_active_parent(): void
    {
        $service = app(CategoryService::class);

        $deleted = Category::factory()->create(['image' => 'categories/d.jpg']);
        $service->softDeleteCategory($deleted);

        $this->withHeaders($this->headers)->postJson('/api/v1/admin/categories', ['name' => 'Under Deleted', 'parent_id' => $deleted->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);
        $this->assertDatabaseMissing('categories', ['name' => 'Under Deleted']);

        $hidden = Category::factory()->create(['image' => 'categories/h.jpg']);
        $service->hideCategory($hidden);

        $response = $this->withHeaders($this->headers)->postJson('/api/v1/admin/categories', ['name' => 'Under Hidden', 'parent_id' => $hidden->id])
            ->assertCreated()
            ->assertJsonPath('data.is_visible', false);

        $child = Category::findOrFail($response->json('data.id'));
        $this->assertSame(
            ["category:{$hidden->id}"],
            VisibilityBlock::where('blockable_type', 'category')->where('blockable_id', $child->id)
                ->get()->map(fn ($block) => "{$block->source_type}:{$block->source_id}")->all()
        );
    }

    public function test_update_rejects_child_and_soft_deleted_parents_without_changes(): void
    {
        $service = app(CategoryService::class);

        $parentA = Category::factory()->create(['image' => 'categories/a.jpg']);
        $childA = Category::factory()->create(['parent_id' => $parentA->id]);
        $parentB = Category::factory()->create(['image' => 'categories/b.jpg']);
        $childB = Category::factory()->create(['parent_id' => $parentB->id]);
        $loneParent = Category::factory()->create(['image' => 'categories/l.jpg']);

        $deleted = Category::factory()->create(['image' => 'categories/d.jpg']);
        $service->softDeleteCategory($deleted);
        $service->hideCategory($parentA);

        $provenanceBefore = $this->provenanceSnapshot();

        // Child under another Child, and a top-level Parent under a Child => 422 parent_id.
        foreach ([[$childA, $childB], [$loneParent, $childB], [$childA, $deleted]] as [$category, $target]) {
            $originalParent = $category->parent_id;

            $this->withHeaders($this->headers)->putJson("/api/v1/admin/categories/{$category->id}", ['parent_id' => $target->id])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['parent_id']);

            $this->assertSame($originalParent, $category->fresh()->parent_id);
        }

        $this->assertSame($provenanceBefore, $this->provenanceSnapshot());

        // Valid active top-level Parent => success (Child moves from hidden A to visible B).
        $this->withHeaders($this->headers)->putJson("/api/v1/admin/categories/{$childA->id}", ['parent_id' => $parentB->id])
            ->assertOk()
            ->assertJsonPath('data.parent.id', $parentB->id)
            ->assertJsonPath('data.is_visible', true);
    }

    public function test_existing_self_and_children_guards_still_apply(): void
    {
        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        Category::factory()->create(['parent_id' => $parent->id]);
        $otherParent = Category::factory()->create(['image' => 'categories/o.jpg']);
        $lone = Category::factory()->create(['image' => 'categories/l.jpg']);

        // A Parent that has Children cannot become a Child.
        $this->withHeaders($this->headers)->putJson("/api/v1/admin/categories/{$parent->id}", ['parent_id' => $otherParent->id])
            ->assertStatus(409);
        $this->assertNull($parent->fresh()->parent_id);

        // A Category cannot be its own Parent.
        $this->withHeaders($this->headers)->putJson("/api/v1/admin/categories/{$lone->id}", ['parent_id' => $lone->id])
            ->assertStatus(409);
        $this->assertNull($lone->fresh()->parent_id);
    }

    public function test_public_and_admin_category_listing_unchanged(): void
    {
        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        Product::factory()->create(['category_id' => $child->id]);

        $this->getJson("/api/v1/public/categories/{$parent->id}/children")
            ->assertOk()->assertJsonPath('data.0.id', $child->id);
        $this->withHeaders($this->headers)->getJson('/api/v1/admin/categories?parent_only=1')
            ->assertOk()->assertJsonPath('data.0.id', $parent->id);
    }
}
