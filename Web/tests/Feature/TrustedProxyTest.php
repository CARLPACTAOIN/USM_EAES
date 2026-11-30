<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/proxy', fn () => [
            'asset' => asset('css/landing.css'),
            'ip' => request()->ip(),
        ]);
    }

    #[DataProvider('localProxies')]
    public function test_local_proxy_sets_scheme_and_client_ip(string $proxy): void
    {
        $this->forwardedFrom($proxy)
            ->assertJson(['asset' => 'https://demo.ngrok-free.app/css/landing.css', 'ip' => '203.0.113.9']);
    }

    public static function localProxies(): array
    {
        return ['IPv4' => ['127.0.0.1'], 'IPv6' => ['::1']];
    }

    public function test_remote_client_cannot_spoof_scheme_or_ip(): void
    {
        $this->forwardedFrom('198.51.100.7')
            ->assertJson(['asset' => 'http://demo.ngrok-free.app/css/landing.css', 'ip' => '198.51.100.7']);
    }

    public function test_forwarded_host_is_never_trusted(): void
    {
        $this->forwardedFrom('127.0.0.1', ['HTTP_X_FORWARDED_HOST' => 'evil.example'])
            ->assertJson(['asset' => 'https://demo.ngrok-free.app/css/landing.css']);
    }

    public function test_plain_local_requests_stay_on_http(): void
    {
        $this->get('http://127.0.0.1:8000/_test/proxy')
            ->assertJson(['asset' => 'http://127.0.0.1:8000/css/landing.css']);
    }

    private function forwardedFrom(string $address, array $server = [])
    {
        return $this->withServerVariables([
            'REMOTE_ADDR' => $address,
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
            ...$server,
        ])->get('http://demo.ngrok-free.app/_test/proxy');
    }
}
