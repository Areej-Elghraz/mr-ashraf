<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Tests\TestCase;

class GlobalExceptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_400_bad_request()
    {
        Route::get('/api/v1/test-400', function () {
            throw new BadRequestHttpException;
        });

        $response = $this->getJson('/api/v1/test-400');

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
                'message' => 'الطلب غير صالح.',
            ]);
    }

    public function test_401_unauthenticated()
    {
        $response = $this->getJson('/api/v1/admin/categories');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'يجب تسجيل الدخول للوصول إلى هذا المورد.',
            ]);
    }

    public function test_403_forbidden()
    {
        Route::get('/api/v1/test-403', function () {
            throw new AccessDeniedHttpException;
        });

        $response = $this->getJson('/api/v1/test-403');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'ليس لديك صلاحية لتنفيذ هذا الإجراء.',
            ]);
    }

    public function test_404_not_found()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->getJson('/api/v1/admin/categories/99999');

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'المورد المطلوب غير موجود.',
            ]);
    }

    public function test_405_method_not_allowed()
    {
        Route::get('/api/v1/test-405-only-getJson', function () {
            return response()->json([]);
        });

        $response = $this->postJson('/api/v1/test-405-only-getJson');

        $response->assertStatus(405)
            ->assertJson([
                'success' => false,
                'message' => 'طريقة الطلب غير مسموح بها لهذا المسار.',
            ]);
    }

    public function test_409_conflict()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);

        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}", [
                'confirm' => true,
            ]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/categories/{$child->id}/restore");

        $response->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'لا يمكن استعادة التصنيف الفرعي لأن التصنيف الرئيسي ما زال محذوفًا.');
    }

    public function test_422_validation_error()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $category = Category::factory()->create();
        $category->delete();

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$category->id}/force");

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'البيانات المدخلة غير صحيحة.',
            ]);

        $this->assertArrayHasKey('confirm', $response->json('errors'));
    }

    public function test_429_too_many_requests()
    {
        Route::get('/api/v1/test-429', function () {
            throw new ThrottleRequestsException;
        });

        $response = $this->getJson('/api/v1/test-429');

        $response->assertStatus(429)
            ->assertJson([
                'success' => false,
                'message' => 'تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.',
            ]);
    }

    public function test_500_internal_server_error()
    {
        Route::get('/api/v1/test-500', function () {
            throw new \Exception('Secret internal database error!');
        });

        $response = $this->getJson('/api/v1/test-500');

        $response->assertStatus(500)
            ->assertJson([
                'success' => false,
                'message' => 'حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقًا.',
            ]);

        $this->assertStringNotContainsString('Secret internal database error', $response->json('message'));
    }
}
