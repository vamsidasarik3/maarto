<?php

namespace App\Providers;

use App\Contracts\RazorpayGatewayInterface;
use App\Contracts\SmsGatewayInterface;
use App\Services\Payments\RazorpayApiGateway;
use App\Services\Sms\LogSmsGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmsGatewayInterface::class, LogSmsGateway::class);
        $this->app->bind(RazorpayGatewayInterface::class, RazorpayApiGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
