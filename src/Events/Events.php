<?php

/**
 * Legacy compatibility file - classes have been split into individual PSR-4 files.
 */

declare(strict_types=1);

require_once __DIR__ . '/EventInterface.php';
require_once __DIR__ . '/OrderCreatedEvent.php';
require_once __DIR__ . '/OrderDeliveredEvent.php';
require_once __DIR__ . '/WorkorderUpdatedEvent.php';
require_once __DIR__ . '/EventDispatcher.php';
