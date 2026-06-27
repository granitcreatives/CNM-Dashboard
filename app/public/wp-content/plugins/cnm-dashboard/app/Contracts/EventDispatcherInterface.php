<?php
namespace CNM\Dashboard\Contracts;

/**
 * Event Dispatcher Contract.
 *
 * Enforces methods to dispatch events and manage custom listeners.
 */
interface EventDispatcherInterface {
    /**
     * Dispatch an event to all registered PHP listeners and WordPress hook filters.
     *
     * @param EventInterface $event
     * @return void
     */
    public function dispatch(EventInterface $event): void;

    /**
     * Register a callback listener for a specific event name.
     *
     * @param string   $eventName The machine name of the target event.
     * @param callable $listener  Callback function/closure to execute.
     * @return void
     */
    public function addListener(string $eventName, callable $listener): void;
}
