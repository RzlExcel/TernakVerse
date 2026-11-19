<?php

namespace App\Providers;

use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            if (request()->header('X-Forwarded-Proto') === 'https' || str_ends_with(request()->getHost(), '.trycloudflare.com')) {
                URL::forceScheme('https');
            }

            $host = request()->getHost();
            if (! in_array($host, ['localhost', '127.0.0.1', '::1'], true) || request()->hasHeader('X-Forwarded-Host')) {
                Vite::useHotFile(storage_path('framework/remote_request_no_hot'));
            }
        }

        if (class_exists(ServeCommand::class)) {
            ServeCommand::$passthroughVariables = array_merge(
                ServeCommand::$passthroughVariables,
                [
                    'SystemRoot',
                    'SystemDrive',
                    'windir',
                    'WINDIR',
                    'ComSpec',
                    'COMSPEC',
                    'TEMP',
                    'TMP',
                    'APPDATA',
                    'LOCALAPPDATA',
                    'USERPROFILE',
                    'COMPUTERNAME',
                ]
            );
        }
    }
}
