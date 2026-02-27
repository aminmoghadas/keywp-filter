<?php

declare(strict_types=1);

namespace KeyWP\Filter\Infrastructure;

use KeyWP\Filter\Infrastructure\Contracts\Registrable;

final class Logger implements Registrable
{
    public function register(): void
    {
        // Hook point for future external log adapters.
    }

    public function info(string $message, array $context = []): void
    {
        $this->write('INFO', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->write('WARNING', $message, $context);
    }

    private function write(string $level, string $message, array $context): void
    {
        if (! defined('WP_DEBUG_LOG') || ! WP_DEBUG_LOG) {
            return;
        }

        $payload = [
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ];

        error_log('[KeyWP Filter] ' . wp_json_encode($payload));
    }
}
