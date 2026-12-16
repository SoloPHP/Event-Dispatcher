<?php

declare(strict_types=1);

namespace Solo\EventDispatcher\Internal;

use Solo\EventDispatcher\EventSubscriberInterface;
use Solo\EventDispatcher\Exception\InvalidConfigurationException;

/** @internal */
final class ListenerConfiguration
{
    /**
     * @return class-string the declared name, including for aliases and differently cased names
     * @throws InvalidConfigurationException
     */
    public static function eventType(string $eventClass): string
    {
        if (!class_exists($eventClass) && !interface_exists($eventClass, false)) {
            throw new InvalidConfigurationException(sprintf(
                'Event type "%s" must be an existing class or interface.',
                $eventClass,
            ));
        }

        return (new \ReflectionClass($eventClass))->getName();
    }

    /**
     * Validate the whole declaration before the provider registers its first listener.
     *
     * @return list<array{class-string, callable, int}>
     * @throws InvalidConfigurationException
     */
    public static function forSubscriber(EventSubscriberInterface $subscriber): array
    {
        $listeners = [];
        foreach ($subscriber::getSubscribedEvents() as $eventClass => $handlers) {
            // The integer keys of a list returned by mistake are rejected as event types too.
            $eventClass = self::eventType((string) $eventClass);

            foreach (self::parseHandlers($subscriber, $eventClass, $handlers) as [$method, $priority]) {
                $listener = [$subscriber, $method];
                if (!is_callable($listener)) {
                    throw new InvalidConfigurationException(sprintf(
                        'Subscriber method %s::%s() for event "%s" must exist and be public.',
                        get_debug_type($subscriber),
                        $method,
                        $eventClass,
                    ));
                }

                $listeners[] = [$eventClass, $listener, $priority];
            }
        }

        return $listeners;
    }

    /**
     * @return iterable<array{string, int}> method and priority of each handler
     * @throws InvalidConfigurationException
     */
    private static function parseHandlers(
        EventSubscriberInterface $subscriber,
        string $eventClass,
        mixed $handlers,
    ): iterable {
        // 'method' and ['method', priority] are shorthands for a list with one handler.
        if (is_string($handlers)) {
            $handlers = [[$handlers]];
        } elseif (is_array($handlers) && is_string($handlers[0] ?? null)) {
            $handlers = [$handlers];
        }

        if (!is_array($handlers) || !array_is_list($handlers)) {
            throw self::invalidSubscription($subscriber, $eventClass);
        }

        foreach ($handlers as $handler) {
            if (!is_array($handler) || !array_is_list($handler) || count($handler) < 1 || count($handler) > 2) {
                throw self::invalidSubscription($subscriber, $eventClass);
            }

            $method = $handler[0];
            $priority = count($handler) === 2 ? $handler[1] : 0;
            if (!is_string($method) || !is_int($priority)) {
                throw self::invalidSubscription($subscriber, $eventClass);
            }

            yield [$method, $priority];
        }
    }

    private static function invalidSubscription(
        EventSubscriberInterface $subscriber,
        string $eventClass,
    ): InvalidConfigurationException {
        return new InvalidConfigurationException(sprintf(
            'Invalid subscription to "%s" in %s::getSubscribedEvents(): expected "method", '
            . '["method", priority] or a list of ["method", priority] pairs.',
            $eventClass,
            get_debug_type($subscriber),
        ));
    }
}
