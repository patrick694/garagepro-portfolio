<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Cache Helper - Simple file-based caching (use Redis for production)
 */
class CacheHelper
{
    private static string $cacheDir = '/tmp/garagepro_cache';
    private static int $defaultTtl = 3600; // 1 hour

    public static function initialize(): void
    {
        if (!is_dir(self::$cacheDir)) {
            mkdir(self::$cacheDir, 0755, true);
        }
    }

    /**
     * Get value from cache
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        self::initialize();

        $file = self::getFilePath($key);

        if (!file_exists($file)) {
            return $default;
        }

        try {
            $data = json_decode(file_get_contents($file), true);

            // Check if expired
            if ($data['expires_at'] < time()) {
                @unlink($file);
                return $default;
            }

            return $data['value'];
        } catch (\Exception $e) {
            return $default;
        }
    }

    /**
     * Set value in cache
     */
    public static function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        self::initialize();

        $ttl = $ttl ?? self::$defaultTtl;
        $file = self::getFilePath($key);

        try {
            $data = [
                'value' => $value,
                'expires_at' => time() + $ttl,
                'created_at' => time(),
            ];

            return (bool)file_put_contents($file, json_encode($data));
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Delete from cache
     */
    public static function delete(string $key): bool
    {
        $file = self::getFilePath($key);

        if (file_exists($file)) {
            return (bool)@unlink($file);
        }

        return true;
    }

    /**
     * Check if key exists and not expired
     */
    public static function has(string $key): bool
    {
        $value = self::get($key);
        return $value !== null;
    }

    /**
     * Clear all cache
     */
    public static function flush(): bool
    {
        self::initialize();

        try {
            $files = glob(self::$cacheDir . '/*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Remember value (get or set)
     */
    public static function remember(string $key, callable $callback, ?int $ttl = null): mixed
    {
        $value = self::get($key);

        if ($value !== null) {
            return $value;
        }

        $value = $callback();
        self::set($key, $value, $ttl);

        return $value;
    }

    /**
     * Cache query results
     */
    public static function cacheQuery(string $key, callable $query, int $ttl = 300): array
    {
        return self::remember($key, $query, $ttl);
    }

    private static function getFilePath(string $key): string
    {
        return self::$cacheDir . '/' . md5($key) . '.cache';
    }

    /**
     * Set custom cache directory
     */
    public static function setCacheDir(string $dir): void
    {
        self::$cacheDir = $dir;
    }

    /**
     * Set default TTL
     */
    public static function setDefaultTtl(int $ttl): void
    {
        self::$defaultTtl = $ttl;
    }
}
