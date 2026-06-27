<?php
namespace CNM\Dashboard\App\Events;

use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Contracts\EventInterface;

/**
 * Core Event Dispatcher implementing decoupled listener registries
 * and integrating with WordPress's standard action hooks registry.
 */
class EventDispatcher implements EventDispatcherInterface {
    /**
     * Registered event listeners.
     *
     * @var array
     */
    protected array $listeners = [];

    /**
     * Dispatch an event to all registered PHP listeners and WordPress hooks.
     *
     * @param EventInterface $event
     * @return void
     */
    public function dispatch(EventInterface $event): void {
        $name = $event->getName();
        
        // 1. Trigger local PHP listeners
        if (isset($this->listeners[$name])) {
            foreach ($this->listeners[$name] as $listener) {
                try {
                    call_user_func($listener, $event);
                } catch (\Exception $e) {
                    error_log("CNM Event Dispatcher Error: Failed to execute listener for event [{$name}]: " . $e->getMessage());
                }
            }
        }

        // 2. Trigger WordPress Actions (allows other plugins / theme hooks to listen)
        // Passes the event object and the structured payload to WP do_action
        do_action("cnm_event_{$name}", $event, $event->getPayload());
    }

    /**
     * Register a listener for a specific event.
     *
     * @param string   $eventName The machine name of the target event.
     * @param callable $listener  Callback function/closure to execute.
     * @return void
     */
    public function addListener(string $eventName, callable $listener): void {
        if (!isset($this->listeners[$eventName])) {
            $this->listeners[$eventName] = [];
        }
        $this->listeners[$eventName][] = $listener;
    }
}
