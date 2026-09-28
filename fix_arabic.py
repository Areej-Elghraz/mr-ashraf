
import sys

# Replace content of bootstrap/app.php
with open("bootstrap/app.php", "r", encoding="utf-8") as f:
    app_content = f.read()

# Replace corrupted Arabic strings with correct ones
app_content = app_content.replace("\"O-O_O OrOO OUSO U.OU^U,O1. USOOU% O U,U.O-O U^U,Oc U.OOc OOrOU% U,O O-U,U<O .\"", "\"??? ??? ??? ?????. ???? ???????? ??? ???? ??????.\"")
app_content = app_content.replace("\"O U,O\"USO U+O O O U,U.O_OrU,Oc OUSO OO-USO-Oc.\"", "\"???????? ??????? ??? ?????.\"")
app_content = app_content.replace("\"USOO\" OO3OUSU, O U,O_OrU^U, U,U,U^OU^U, OU,U% UOO  O U,U.U^OO_.\"", "\"??? ????? ?????? ?????? ??? ??? ??????.\"")
app_content = app_content.replace("\"U,USO3 U,O_USU OU,O O-USOc U,OU+U?USO UOO  O U,OOOO O.\"", "\"??? ???? ?????? ?????? ??? ???????.\"")
app_content = app_content.replace("\"O U,U.U^OO_ O U,U.OU,U^O\" OUSO U.U^OU^O_.\"", "\"?????? ??????? ??? ?????.\"")
app_content = app_content.replace("\"USU^OO_ OO1O OO  U?US O U,O-O U,Oc O U,O-O U,USOc.\"", "\"???? ????? ?? ?????? ???????.\"")
app_content = app_content.replace("\"OU. OOO3O U, O1O_O_ UO\"USO U.U+ O U,OU,O\"O O. USOOU% O U,U.O-O U^U,Oc U.OOc OOrOU% U,O O-U,U<O .\"", "\"?? ????? ??? ???? ?? ???????. ???? ???????? ??? ???? ??????.\"")

# Additionally add 400 Bad Request and 405 Method Not Allowed logic
# Actually, I will write the full app.php file using a raw string to be completely safe
new_app_content = r"""<?php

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
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            "abilities" => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            "ability" => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is("api/*") || $request->expectsJson(),
        );

        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is("api/*") || $request->expectsJson()) {
                
                $status = 500;
                $message = "??? ??? ??? ?????. ???? ???????? ??? ???? ??????.";
                $errors = (object)[];

                if ($e instanceof ValidationException) {
                    $status = 422;
                    $message = "???????? ??????? ??? ?????.";
                    $errors = $e->errors();
                } elseif ($e instanceof AuthenticationException) {
                    $status = 401;
                    $message = "??? ????? ?????? ?????? ??? ??? ??????.";
                } elseif ($e instanceof AccessDeniedHttpException || $e instanceof AuthorizationException) {
                    $status = 403;
                    $message = "??? ???? ?????? ?????? ??? ???????.";
                } elseif ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                    $status = 404;
                    $message = "?????? ??????? ??? ?????.";
                } elseif ($e instanceof ConflictHttpException) {
                    $status = 409;
                    $message = $e->getMessage() ?: "???? ????? ?? ?????? ???????.";
                } elseif ($e instanceof ThrottleRequestsException) {
                    $status = 429;
                    $message = "?? ????? ??? ???? ?? ???????. ???? ???????? ??? ???? ??????.";
                } elseif ($e instanceof MethodNotAllowedHttpException) {
                    $status = 405;
                    $message = "????? ????? ??? ????? ??? ???? ??????.";
                } elseif ($e instanceof BadRequestHttpException) {
                    $status = 400;
                    $message = "????? ??? ????.";
                } elseif ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpException) {
                    $status = $e->getStatusCode();
                    if ($status < 500 && $e->getMessage()) {
                        $message = $e->getMessage();
                    }
                }

                return response()->json([
                    "success" => false,
                    "message" => $message,
                    "errors"  => $errors,
                ], $status);
            }
        });
    })->create();
"""
with open("bootstrap/app.php", "w", encoding="utf-8") as f:
    f.write(new_app_content)

