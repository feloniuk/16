<?php

namespace App\Providers;

use App\Models\User;
use App\Observers\UserObserver;
use App\Services\Telegram\CallbackHandler;
use App\Services\Telegram\CommandMenuService;
use App\Services\Telegram\CommandMenuSynchronizer;
use App\Services\Telegram\Handlers\AdminPanelHandler;
use App\Services\Telegram\Handlers\CartridgeHandler;
use App\Services\Telegram\Handlers\InventoryHandler;
use App\Services\Telegram\Handlers\NotesHandler;
use App\Services\Telegram\Handlers\OnboardingHandler;
use App\Services\Telegram\Handlers\RepairHandler;
use App\Services\Telegram\Handlers\WorkJournalHandler;
use App\Services\Telegram\KeyboardService;
use App\Services\Telegram\MessageCacheService;
use App\Services\Telegram\MessageHandler;
use App\Services\Telegram\ReplyKeyboardService;
use App\Services\Telegram\StateManager;
use App\Services\Telegram\TelegramProfileService;
use App\Services\Telegram\TelegramService;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class TelegramServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Основные сервисы
        $this->app->singleton(MessageCacheService::class);

        $this->app->singleton(TelegramService::class, function ($app) {
            return new TelegramService($app->make(MessageCacheService::class));
        });

        $this->app->singleton(StateManager::class);

        $this->app->singleton(CommandMenuService::class, function ($app) {
            return new CommandMenuService($app->make(TelegramService::class));
        });

        $this->app->singleton(CommandMenuSynchronizer::class, function ($app) {
            return new CommandMenuSynchronizer;
        });

        // Сервис клавиатур зависит от TelegramService
        $this->app->singleton(KeyboardService::class, function ($app) {
            return new KeyboardService($app->make(TelegramService::class));
        });

        // Сервис reply клавиатур
        $this->app->singleton(ReplyKeyboardService::class);

        // Обработчики
        $this->app->singleton(RepairHandler::class, function ($app) {
            return new RepairHandler(
                $app->make(TelegramService::class),
                $app->make(StateManager::class),
                $app->make(KeyboardService::class)
            );
        });

        $this->app->singleton(CartridgeHandler::class, function ($app) {
            return new CartridgeHandler(
                $app->make(TelegramService::class),
                $app->make(StateManager::class),
                $app->make(KeyboardService::class)
            );
        });

        $this->app->singleton(InventoryHandler::class, function ($app) {
            return new InventoryHandler(
                $app->make(TelegramService::class),
                $app->make(StateManager::class),
                $app->make(KeyboardService::class)
            );
        });

        $this->app->singleton(OnboardingHandler::class, function ($app) {
            return new OnboardingHandler(
                $app->make(TelegramService::class),
                $app->make(StateManager::class),
                $app->make(KeyboardService::class),
                $app->make(ReplyKeyboardService::class),
                $app->make(TelegramProfileService::class)
            );
        });

        $this->app->singleton(AdminPanelHandler::class, function ($app) {
            return new AdminPanelHandler(
                $app->make(TelegramService::class),
                $app->make(StateManager::class),
                $app->make(KeyboardService::class),
                $app->make(TelegramProfileService::class)
            );
        });

        $this->app->singleton(WorkJournalHandler::class, function ($app) {
            return new WorkJournalHandler(
                $app->make(TelegramService::class),
                $app->make(StateManager::class),
                $app->make(KeyboardService::class),
                $app->make(TelegramProfileService::class)
            );
        });

        $this->app->singleton(NotesHandler::class, function ($app) {
            return new NotesHandler(
                $app->make(TelegramService::class),
                $app->make(StateManager::class),
                $app->make(KeyboardService::class),
                $app->make(TelegramProfileService::class)
            );
        });

        // Главные обработчики
        $this->app->singleton(CallbackHandler::class, function ($app) {
            return new CallbackHandler(
                $app->make(TelegramService::class),
                $app->make(StateManager::class),
                $app->make(KeyboardService::class),
                $app->make(RepairHandler::class),
                $app->make(CartridgeHandler::class),
                $app->make(InventoryHandler::class),
                $app->make(OnboardingHandler::class),
                $app->make(AdminPanelHandler::class),
                $app->make(TelegramProfileService::class),
                $app->make(WorkJournalHandler::class),
                $app->make(NotesHandler::class)
            );
        });

        $this->app->singleton(MessageHandler::class, function ($app) {
            return new MessageHandler(
                $app->make(TelegramService::class),
                $app->make(StateManager::class),
                $app->make(KeyboardService::class),
                $app->make(ReplyKeyboardService::class),
                $app->make(RepairHandler::class),
                $app->make(CartridgeHandler::class),
                $app->make(InventoryHandler::class),
                $app->make(OnboardingHandler::class),
                $app->make(AdminPanelHandler::class),
                $app->make(TelegramProfileService::class),
                $app->make(WorkJournalHandler::class),
                $app->make(NotesHandler::class)
            );
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        User::observe(UserObserver::class);

        Event::listen(RouteMatched::class, function (): void {
            $this->app->make(CommandMenuSynchronizer::class)->httpRequestStarted();
        });

        $this->app->terminating(function (): void {
            $this->app->make(CommandMenuSynchronizer::class)->flush();
        });
    }
}
