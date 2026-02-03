<?php

namespace Ethernick\ActivityPubLongFormat;

use Illuminate\Support\ServiceProvider;
use Ethernick\ActivityPubCore\Services\ActivityPubTypes;
use Ethernick\ActivityPubLongFormat\Http\Controllers\ArticleController;

class ActivityPubLongFormatServiceProvider extends ServiceProvider
{
    public function boot()
    {
        // Register ActivityPub Type
        if (class_exists(ActivityPubTypes::class)) {
            ActivityPubTypes::register(
                'Article',
                'Article',
                ArticleController::class,
                null,
                ['articles']
            );
        }
    }

    public function register()
    {
        //
    }
}
