<?php

namespace App\Providers;

use App\Contracts\RazorpayGatewayInterface;
use App\Contracts\SmsGatewayInterface;
use App\Contracts\VoiceAssistant\AiProviderInterface;
use App\Contracts\VoiceAssistant\ConversationStoreInterface;
use App\Services\Integrations\SMS\SmsService;
use App\Services\Payments\RazorpayApiGateway;
use App\Services\VoiceAssistant\ConversationContextStore;
use App\Services\VoiceAssistant\MaartoToolRegistry;
use App\Services\VoiceAssistant\Providers\GeminiTextProvider;
use App\Services\VoiceAssistant\Tools\Customer\GetMyBookingDetailsTool;
use App\Services\VoiceAssistant\Tools\Customer\GetMyOrderDetailsTool;
use App\Services\VoiceAssistant\Tools\Customer\ListMyBookingsTool;
use App\Services\VoiceAssistant\Tools\Customer\ListMyEventRequestsTool;
use App\Services\VoiceAssistant\Tools\Customer\ListMyOrdersTool;
use App\Services\VoiceAssistant\Tools\Customer\PrepareServiceBookingTool;
use App\Services\VoiceAssistant\Tools\Customer\SubmitSupportTicketTool;
use App\Services\VoiceAssistant\Tools\AddToCartTool;
use App\Services\VoiceAssistant\Tools\GetCartSummaryTool;
use App\Services\VoiceAssistant\Tools\GetPolicyInfoTool;
use App\Services\VoiceAssistant\Tools\GetProductDetailsTool;
use App\Services\VoiceAssistant\Tools\GetServiceDetailsTool;
use App\Services\VoiceAssistant\Tools\ListEventCategoriesTool;
use App\Services\VoiceAssistant\Tools\NavigatePageTool;
use App\Services\VoiceAssistant\Tools\NavigateTool;
use App\Services\VoiceAssistant\Tools\OpenPageTool;
use App\Services\VoiceAssistant\Tools\SearchCatalogTool;
use App\Services\VoiceAssistant\Tools\SearchCategoriesTool;
use App\Services\VoiceAssistant\Tools\SearchEventsTool;
use App\Services\VoiceAssistant\Tools\SearchKnowledgeBaseTool;
use App\Services\VoiceAssistant\Tools\SearchProductsTool;
use App\Services\VoiceAssistant\Tools\SearchServicesTool;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmsGatewayInterface::class, SmsService::class);
        $this->app->bind(RazorpayGatewayInterface::class, RazorpayApiGateway::class);

        $this->app->bind(AiProviderInterface::class, GeminiTextProvider::class);
        $this->app->bind(ConversationStoreInterface::class, ConversationContextStore::class);
        $this->app->singleton(MaartoToolRegistry::class, function ($app) {
            return new MaartoToolRegistry([
                // Public Discovery & Grounding Tools
                $app->make(SearchProductsTool::class),
                $app->make(GetProductDetailsTool::class),
                $app->make(SearchCategoriesTool::class),
                $app->make(SearchServicesTool::class),
                $app->make(GetServiceDetailsTool::class),
                $app->make(SearchEventsTool::class),
                $app->make(SearchKnowledgeBaseTool::class),
                $app->make(GetCartSummaryTool::class),
                $app->make(AddToCartTool::class),
                $app->make(SearchCatalogTool::class),
                $app->make(ListEventCategoriesTool::class),
                $app->make(GetPolicyInfoTool::class),
                $app->make(OpenPageTool::class),
                $app->make(NavigateTool::class),
                $app->make(NavigatePageTool::class),

                // Verified Customer-Only Account Tools (strictly user_id scoped)
                $app->make(ListMyOrdersTool::class),
                $app->make(GetMyOrderDetailsTool::class),
                $app->make(ListMyBookingsTool::class),
                $app->make(GetMyBookingDetailsTool::class),
                $app->make(ListMyEventRequestsTool::class),
                $app->make(PrepareServiceBookingTool::class),
                $app->make(SubmitSupportTicketTool::class),
            ]);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
