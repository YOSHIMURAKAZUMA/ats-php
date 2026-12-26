<?php

namespace Tests\Feature;

use Tests\TestCase;

class TrustProxiesTest extends TestCase
{
    /**
     * HTTPS の受付(Render のロードバランサー)を経由したリクエストでは、
     * 画面内の URL も https:// で作られる。
     * http:// のままだと、本番でログインなどのフォームが送信できない
     */
    public function test_urls_are_generated_with_https_behind_proxy(): void
    {
        $response = $this->get('/login', ['X-Forwarded-Proto' => 'https']);

        $response->assertOk();
        $response->assertSee('action="https://localhost/login"', false);
    }

    /**
     * 受付を経由しないリクエスト(開発環境など)では、これまでどおり http:// で作られる
     */
    public function test_urls_are_generated_with_http_without_proxy(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('action="http://localhost/login"', false);
    }
}
