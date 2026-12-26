<?php

namespace TryHackX\HomepageBlocks\Service;

class AfterResponse
{
    public static function finisher(): ?callable
    {
        foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $function) {
            if (function_exists($function)) {
                return $function;
            }
        }

        return null;
    }

    public function possible(): bool
    {
        return static::finisher() !== null;
    }

    public function run(callable $work): void
    {
        $finish = static::finisher();

        register_shutdown_function(function () use ($finish, $work): void {
            if ($finish !== null) {
                $finish();
            }

            $work();
        });
    }
}
