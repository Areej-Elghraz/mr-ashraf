<?php

$new_app_content = <<<EOF
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__."/../routes/web.php",
        api: __DIR__."/../routes/api.php",
        commands: __DIR__."/../routes/console.php",
        health: "/up",
    )
    ->withMiddleware(function (Middleware \$middleware): void {
        \$middleware->alias([
            "abilities" => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            "ability" => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions \$exceptions): void {
        \$exceptions->shouldRenderJsonWhen(
            fn (Request \$request) => \$request->is("api/*") || \$request->expectsJson(),
        );

        \$exceptions->render(function (\Throwable \$e, Request \$request) {
            if (\$request->is("api/*") || \$request->expectsJson()) {
                
                \$status = 500;
                \$message = "??? ??? ??? ?????. ???? ???????? ??? ???? ??????.";
                \$errors = (object)[];

                if (\$e instanceof ValidationException) {
                    \$status = 422;
                    \$message = "???????? ??????? ??? ?????.";
                    \$errors = \$e->errors();
                } elseif (\$e instanceof AuthenticationException) {
                    \$status = 401;
                    \$message = "??? ????? ?????? ?????? ??? ??? ??????.";
                } elseif (\$e instanceof AccessDeniedHttpException || \$e instanceof AuthorizationException) {
                    \$status = 403;
                    \$message = "??? ???? ?????? ?????? ??? ???????.";
                } elseif (\$e instanceof ModelNotFoundException || \$e instanceof NotFoundHttpException) {
                    \$status = 404;
                    \$message = "?????? ??????? ??? ?????.";
                } elseif (\$e instanceof ConflictHttpException) {
                    \$status = 409;
                    \$message = \$e->getMessage() ?: "???? ????? ?? ?????? ???????.";
                } elseif (\$e instanceof ThrottleRequestsException) {
                    \$status = 429;
                    \$message = "?? ????? ??? ???? ?? ???????. ???? ???????? ??? ???? ??????.";
                } elseif (\$e instanceof MethodNotAllowedHttpException) {
                    \$status = 405;
                    \$message = "????? ????? ??? ????? ??? ???? ??????.";
                } elseif (\$e instanceof BadRequestHttpException) {
                    \$status = 400;
                    \$message = "????? ??? ????.";
                } elseif (\$e instanceof \Symfony\Component\HttpKernel\Exception\HttpException) {
                    \$status = \$e->getStatusCode();
                    if (\$status < 500 && \$e->getMessage()) {
                        \$message = \$e->getMessage();
                    }
                }

                return response()->json([
                    "success" => false,
                    "message" => \$message,
                    "errors"  => \$errors,
                ], \$status);
            }
        });
    })->create();
EOF;

file_put_contents('bootstrap/app.php', $new_app_content);
