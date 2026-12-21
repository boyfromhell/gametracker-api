<?php

declare(strict_types=1);

namespace GameTracker\Api\Laravel;

use GameTracker\Api\GameTracker;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;

/** Laravel finds this one by itself. The token is read from `services.gametracker.token`. */
final class GameTrackerServiceProvider extends ServiceProvider implements DeferrableProvider
{
    public function register(): void
    {
        $this->app->singleton(GameTracker::class, static fn ($app): GameTracker => new GameTracker(
            token: (string) $app['config']->get('services.gametracker.token'),
            waitWhenLimited: (bool) $app['config']->get('services.gametracker.wait_when_limited', false),
        ));
    }

    /** @return list<string> */
    public function provides(): array
    {
        return [GameTracker::class];
    }
}
