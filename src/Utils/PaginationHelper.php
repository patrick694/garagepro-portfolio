<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Pagination Helper - Handles pagination logic
 */
class PaginationHelper
{
    public static function getPaginationMetadata(int $total, int $page, int $perPage): array
    {
        $pages = (int)ceil($total / $perPage);
        $offset = ($page - 1) * $perPage;

        return [
            'current_page' => $page,
            'total_items' => $total,
            'items_per_page' => $perPage,
            'total_pages' => $pages,
            'offset' => $offset,
            'has_next' => $page < $pages,
            'has_previous' => $page > 1,
            'next_page' => $page < $pages ? $page + 1 : null,
            'previous_page' => $page > 1 ? $page - 1 : null,
        ];
    }

    /**
     * Validate pagination parameters
     */
    public static function validateParams(int $page, int $perPage, int $maxPerPage = 100): array
    {
        $page = max(1, $page);
        $perPage = min(max(1, $perPage), $maxPerPage);

        return [$page, $perPage];
    }

    /**
     * Calculate offset
     */
    public static function calculateOffset(int $page, int $perPage): int
    {
        return ($page - 1) * $perPage;
    }

    /**
     * Get page range for SQL queries
     */
    public static function getPageRange(int $page, int $perPage): array
    {
        $offset = self::calculateOffset($page, $perPage);
        return [$offset, $perPage];
    }
}
