<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Services\AuthRedirectService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        // Render のロードバランサーが HTTPS を受けて、コンテナへは HTTP で渡すため、
        // 元が HTTPS だったことを伝えるヘッダー(X-Forwarded-Proto など)を信頼する。
        // ロードバランサーの IP アドレスは固定ではないので、'*'(直前の送信元)を指定する
        $middleware->trustProxies(at: '*');

        // guestミドルウェア:ログイン済みユーザーがゲスト用画面(/login等)に来た時の転送先
        $middleware->redirectUsersTo(function ($request) {
            return app(AuthRedirectService::class)->initialPathFor($request->user());
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
