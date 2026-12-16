<?php

declare(strict_types=1);

namespace Solo\EventDispatcher;

use Psr\EventDispatcher\ListenerProviderInterface;
use Solo\EventDispatcher\Exception\InvalidConfigurationException;
use Solo\EventDispatcher\Internal\ListenerConfiguration;

final class ListenerProvider implements ListenerProviderInterface
{
    /** @var array<class-string, list<array{int, int, callable}>> priority, registration order and listener by type */
    private array $listeners = [];

    private int $nextOrder = 0;

    /** @var array<class-string, list<callable>> */
    private array $resolved = [];

    /**
     * @template T of object
     * @param class-string<T> $eventClass a class or interface; the listener also receives its subtypes
     * @param callable(T): mixed $listener
     * @param int $priority higher runs first; equal priorities run in registration order
     * @throws InvalidConfigurationException if the event type is not an existing class or interface
     */
    public function addListener(string $eventClass, callable $listener, int $priority = 0): void
    {
        if (!isset($this->listeners[$eventClass])) {
            $eventClass = ListenerConfiguration::eventType($eventClass);
        }

        $this->register($eventClass, $listener, $priority);
    }

    /**
     * Registers every handler the subscriber declares, or none if any declaration is invalid.
     *
     * @throws InvalidConfigurationException
     */
    public function addSubscriber(EventSubscriberInterface $subscriber): void
    {
        foreach (ListenerConfiguration::forSubscriber($subscriber) as [$eventClass, $listener, $priority]) {
            $this->register($eventClass, $listener, $priority);
        }
    }

    /**
     * Whether an event of this type has listeners, counting those registered for its parents and interfaces.
     *
     * @param class-string $eventClass
     * @throws InvalidConfigurationException if the event type is not an existing class or interface
     */
    public function hasListenersFor(string $eventClass): bool
    {
        if (isset($this->listeners[$eventClass])) {
            return true;
        }

        if (!isset($this->resolved[$eventClass])) {
            $eventClass = ListenerConfiguration::eventType($eventClass);
        }

        return $this->resolve($eventClass) !== [];
    }

    /**
     * Listeners registered for the event's class, its parents and its interfaces,
     * by descending priority, then in registration order.
     *
     * @return list<callable>
     */
    #[\Override]
    public function getListenersForEvent(object $event): iterable
    {
        return $this->resolve($event::class);
    }

    /** @param class-string $eventClass */
    private function register(string $eventClass, callable $listener, int $priority): void
    {
        $this->listeners[$eventClass][] = [$priority, $this->nextOrder++, $listener];
        $this->resolved = [];
    }

    /**
     * @param class-string $eventClass
     * @return list<callable>
     */
    private function resolve(string $eventClass): array
    {
        if (isset($this->resolved[$eventClass])) {
            return $this->resolved[$eventClass];
        }

        $matching = $this->listeners[$eventClass] ?? [];
        foreach (class_parents($eventClass) + class_implements($eventClass) as $type) {
            if (isset($this->listeners[$type])) {
                array_push($matching, ...$this->listeners[$type]);
            }
        }

        if (count($matching) > 1) {
            // Registrations for different types can be interleaved at the same priority.
            usort($matching, static fn (array $a, array $b): int => $b[0] <=> $a[0] ?: $a[1] <=> $b[1]);
        }

        return $this->resolved[$eventClass] = array_column($matching, 2);
    }
}
