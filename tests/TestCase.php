<?php

namespace Tests;

use App\Contracts\SmsGatewayInterface;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /** @var array<int, array{phone: string, message: string}> */
    protected array $fakeSmsMessages = [];

    protected bool $fakeSmsResult = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSmsMessages = [];
        $this->fakeSmsResult = true;

        // Global safeguard: block any accidental real outbound HTTP requests (including SMSLogin / Fast2SMS).
        Http::preventStrayRequests();

        // Bind a fake SmsGatewayInterface by default so automated tests never hit live SMS providers.
        $this->app->bind(SmsGatewayInterface::class, function () {
            $test = $this;

            return new class($test) implements SmsGatewayInterface {
                public function __construct(private TestCase $test)
                {
                }

                public function send(string $phone, string $message): bool
                {
                    $this->test->recordFakeSms($phone, $message);

                    return $this->test->fakeSmsReturnValue();
                }
            };
        });
    }

    public function recordFakeSms(string $phone, string $message): void
    {
        $this->fakeSmsMessages[] = [
            'phone' => $phone,
            'message' => $message,
        ];
    }

    public function fakeSmsReturnValue(): bool
    {
        return $this->fakeSmsResult;
    }

    protected function lastFakeSmsMessage(): ?string
    {
        $last = end($this->fakeSmsMessages);

        return is_array($last) ? $last['message'] : null;
    }
}
