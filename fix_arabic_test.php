<?php

$new_test_content = <<<EOF
<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use App\Models\Category;

class GlobalExceptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_400_bad_request()
    {
        \Illuminate\Support\Facades\Route::get("/api/v1/test-400", function () {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException();
        });

        \$response = \$this->getJson("/api/v1/test-400");

        \$response->assertStatus(400)
            ->assertJson([
                "success" => false,
                "message" => "????? ??? ????."
            ]);
    }

    public function test_401_unauthenticated()
    {
        \$response = \$this->getJson("/api/v1/admin/categories");

        \$response->assertStatus(401)
            ->assertJson([
                "success" => false,
                "message" => "??? ????? ?????? ?????? ??? ??? ??????."
            ]);
    }

    public function test_403_forbidden()
    {
        \Illuminate\Support\Facades\Route::get("/api/v1/test-403", function () {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
        });

        \$response = \$this->getJson("/api/v1/test-403");

        \$response->assertStatus(403)
            ->assertJson([
                "success" => false,
                "message" => "??? ???? ?????? ?????? ??? ???????."
            ]);
    }

    public function test_404_not_found()
    {
        \$admin = User::factory()->create();
        \$token = \$admin->createToken("admin", ["access"])->plainTextToken;

        \$response = \$this->withHeaders(["Authorization" => "Bearer \$token"])
            ->getJson("/api/v1/admin/categories/99999");

        \$response->assertStatus(404)
            ->assertJson([
                "success" => false,
                "message" => "?????? ??????? ??? ?????."
            ]);
    }
    
    public function test_405_method_not_allowed()
    {
        // Try a POST request on an endpoint that only accepts GET, e.g. /api/v1/test-500
        \Illuminate\Support\Facades\Route::get("/api/v1/test-405-only-get", function () {
            return response()->json([]);
        });

        \$response = \$this->postJson("/api/v1/test-405-only-get");

        \$response->assertStatus(405)
            ->assertJson([
                "success" => false,
                "message" => "????? ????? ??? ????? ??? ???? ??????."
            ]);
    }

    public function test_409_conflict()
    {
        \$admin = User::factory()->create();
        \$token = \$admin->createToken("admin", ["access"])->plainTextToken;

        \$parent = Category::factory()->create();
        \$child = Category::factory()->create(["parent_id" => \$parent->id]);

        \$this->withHeaders(["Authorization" => "Bearer \$token"])
            ->deleteJson("/api/v1/admin/categories/{\$parent->id}");

        \$response = \$this->withHeaders(["Authorization" => "Bearer \$token"])
            ->postJson("/api/v1/admin/categories/{\$child->id}/restore");

        \$response->assertStatus(409)
            ->assertJsonPath("success", false)
            ->assertJsonPath("message", "?? ???? ??????? ??????? ?????? ??? ??????? ??????? ?? ??? ???????.");
    }

    public function test_422_validation_error()
    {
        \$admin = User::factory()->create();
        \$token = \$admin->createToken("admin", ["access"])->plainTextToken;

        \$category = Category::factory()->create();
        \$category->delete();

        \$response = \$this->withHeaders(["Authorization" => "Bearer \$token"])
            ->deleteJson("/api/v1/admin/categories/{\$category->id}/force");

        \$response->assertStatus(422)
            ->assertJson([
                "success" => false,
                "message" => "???????? ??????? ??? ?????."
            ]);
            
        \$this->assertArrayHasKey("confirm", \$response->json("errors"));
    }

    public function test_429_too_many_requests()
    {
        \Illuminate\Support\Facades\Route::get("/api/v1/test-429", function () {
            throw new \Illuminate\Http\Exceptions\ThrottleRequestsException();
        });

        \$response = \$this->getJson("/api/v1/test-429");

        \$response->assertStatus(429)
            ->assertJson([
                "success" => false,
                "message" => "?? ????? ??? ???? ?? ???????. ???? ???????? ??? ???? ??????."
            ]);
    }

    public function test_500_internal_server_error()
    {
        \Illuminate\Support\Facades\Route::get("/api/v1/test-500", function () {
            throw new \Exception("Secret internal database error!");
        });

        \$response = \$this->getJson("/api/v1/test-500");

        \$response->assertStatus(500)
            ->assertJson([
                "success" => false,
                "message" => "??? ??? ??? ?????. ???? ???????? ??? ???? ??????.",
            ]);
            
        \$this->assertStringNotContainsString("Secret internal database error", \$response->json("message"));
    }
}
EOF;

file_put_contents('tests/Feature/GlobalExceptionTest.php', $new_test_content);
