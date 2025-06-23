<?php

declare(strict_types=1);

namespace Wassenger\ChatGPTBot\Utils;

use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Formatter\LineFormatter;

class AppLogger
{
    private static ?Logger $logger = null;

    /**
     * Get logger instance
     */
    public static function getInstance(): Logger
    {
        if (self::$logger === null) {
            self::$logger = new Logger('chatgpt-bot');

            // Determine log level from environment
            $logLevel = match (strtolower($_ENV['LOG_LEVEL'] ?? 'info')) {
                'debug' => Logger::DEBUG,
                'info' => Logger::INFO,
                'warning', 'warn' => Logger::WARNING,
                'error' => Logger::ERROR,
                default => Logger::INFO,
            };

            // Console handler for development
            if (php_sapi_name() === 'cli') {
                $handler = new StreamHandler('php://stdout', $logLevel);
            } else {
                $handler = new ErrorLogHandler(ErrorLogHandler::OPERATING_SYSTEM, $logLevel);
            }

            $formatter = new LineFormatter(
                "[%datetime%] %channel%.%level_name%: %message% %context% %extra%\n",
                'Y-m-d H:i:s'
            );
            $handler->setFormatter($formatter);

            self::$logger->pushHandler($handler);
        }

        return self::$logger;
    }

    /**
     * Log debug message
     */
    public static function debug(string $message, array $context = []): void
    {
        self::getInstance()->debug($message, $context);
    }

    /**
     * Log info message
     */
    public static function info(string $message, array $context = []): void
    {
        self::getInstance()->info($message, $context);
    }

    /**
     * Log warning message
     */
    public static function warning(string $message, array $context = []): void
    {
        self::getInstance()->warning($message, $context);
    }

    /**
     * Log error message
     */
    public static function error(string $message, array $context = []): void
    {
        self::getInstance()->error($message, $context);
    }

    /**
     * Log critical error and exit
     */
    public static function critical(string $message, array $context = []): never
    {
        self::getInstance()->critical($message, $context);
        exit(1);
    }
}
