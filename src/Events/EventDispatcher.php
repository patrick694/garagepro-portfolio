<?php

declare(strict_types=1);

namespace GaragePro\Events;

/**
 * Event Dispatcher
 */
class EventDispatcher
{
    private static array $listeners = [];

    public static function subscribe(string $eventName, callable $listener): void
    {
        if (!isset(self::$listeners[$eventName])) {
            self::$listeners[$eventName] = [];
        }
        self::$listeners[$eventName][] = $listener;
    }

    public static function dispatch(EventInterface $event): void
    {
        $eventName = $event->getName();

        if (!isset(self::$listeners[$eventName])) {
            return;
        }

        foreach (self::$listeners[$eventName] as $listener) {
            $listener($event);
        }
    }
}
