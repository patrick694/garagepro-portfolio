<?php

/**
 * Legacy compatibility file - classes have been split into individual PSR-4 files.
 * This file is kept for backward compatibility but should not be relied upon.
 */

declare(strict_types=1);

require_once __DIR__ . '/ValidationException.php';
require_once __DIR__ . '/AuthenticationException.php';
require_once __DIR__ . '/AuthorizationException.php';
require_once __DIR__ . '/ResourceNotFoundException.php';
require_once __DIR__ . '/DatabaseException.php';
require_once __DIR__ . '/ExternalApiException.php';
require_once __DIR__ . '/NotificationException.php';
