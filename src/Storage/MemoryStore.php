<?php

declare(strict_types=1);

namespace Wassenger\ChatGPTBot\Storage;

class MemoryStore
{
    private static array $cache = [];
    private static array $state = [];
    private static array $stats = [];
    private static int $cacheTTL = 600; // 10 minutes

    /**
     * Set cache TTL in seconds
     */
    public static function setCacheTTL(int $ttl): void
    {
        self::$cacheTTL = $ttl;
    }

    /**
     * Get from cache
     */
    public static function getCache(string $key): mixed
    {
        if (!isset(self::$cache[$key])) {
            return null;
        }

        $item = self::$cache[$key];
        if (isset($item['expires']) && time() > $item['expires']) {
            unset(self::$cache[$key]);
            return null;
        }

        return $item['data'] ?? null;
    }

    /**
     * Set cache with TTL
     */
    public static function setCache(string $key, mixed $data, ?int $ttl = null): void
    {
        $ttl = $ttl ?? self::$cacheTTL;
        self::$cache[$key] = [
            'data' => $data,
            'expires' => time() + $ttl,
            'time' => time(),
        ];
    }

    /**
     * Clear cache item
     */
    public static function clearCache(string $key): void
    {
        unset(self::$cache[$key]);
    }

    /**
     * Clear all cache
     */
    public static function clearAllCache(): void
    {
        self::$cache = [];
    }

    /**
     * Get chat state
     */
    public static function getState(string $chatId): array
    {
        return self::$state[$chatId] ?? [];
    }

    /**
     * Set chat state
     */
    public static function setState(string $chatId, array $state): void
    {
        self::$state[$chatId] = $state;
    }

    /**
     * Update chat state
     */
    public static function updateState(string $chatId, array $data): void
    {
        if (!isset(self::$state[$chatId])) {
            self::$state[$chatId] = [];
        }
        self::$state[$chatId] = array_merge(self::$state[$chatId], $data);
    }

    /**
     * Clear chat state
     */
    public static function clearState(string $chatId): void
    {
        unset(self::$state[$chatId]);
    }

    /**
     * Get chat stats
     */
    public static function getStats(string $chatId): array
    {
        if (!isset(self::$stats[$chatId])) {
            self::$stats[$chatId] = [
                'messages' => 0,
                'time' => time(),
            ];
        }
        return self::$stats[$chatId];
    }

    /**
     * Increment message count for chat
     */
    public static function incrementMessageCount(string $chatId): int
    {
        $stats = self::getStats($chatId);
        $stats['messages']++;
        self::$stats[$chatId] = $stats;
        return $stats['messages'];
    }

    /**
     * Check if chat has exceeded message quota
     */
    public static function hasChatMessagesQuota(string $chatId, int $maxMessages, int $timeWindow): bool
    {
        $stats = self::getStats($chatId);

        // Reset counter if time window has passed
        if (time() - $stats['time'] > $timeWindow) {
            self::$stats[$chatId] = [
                'messages' => 0,
                'time' => time(),
            ];
            return true;
        }

        return $stats['messages'] < $maxMessages;
    }

    /**
     * Clear chat stats
     */
    public static function clearStats(string $chatId): void
    {
        unset(self::$stats[$chatId]);
    }

    /**
     * Get all data (for debugging)
     */
    public static function getAllData(): array
    {
        return [
            'cache' => self::$cache,
            'state' => self::$state,
            'stats' => self::$stats,
        ];
    }

    /**
     * Clear all data
     */
    public static function clearAll(): void
    {
        self::$cache = [];
        self::$state = [];
        self::$stats = [];
    }
}
