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
     * Whether to propagate listener exceptions rather than swallowing/logging them.
     * Used by transactional workers where listener failure must roll back and fail receipts.
     *
     * @var bool
     */
    protected bool $throwOnError = false;

    /**
     * Configure exception propagation behavior.
     *
     * @param bool $throw
     * @return void
     */
    public function setThrowOnError(bool $throw): void {
        $this->throwOnError = $throw;
    }

    /**
     * Get the current exception propagation setting.
     *
     * @return bool
     */
    public function getThrowOnError(): bool {
        return $this->throwOnError;
    }

    /**
     * Alias for getThrowOnError.
     *
     * @return bool
     */
    public function isThrowOnError(): bool {
        return $this->throwOnError;
    }

    /**
     * Dispatch an event to all registered PHP listeners and WordPress hooks.
     *
     * @param EventInterface $event
     * @return void
     */
    public function dispatch(EventInterface $event): void {
        $name = $event->getName();
        $className = get_class($event);
        
        // 1. Trigger local PHP listeners
        $targets = array_unique([$name, $className]);
        foreach ($targets as $targetName) {
            if (isset($this->listeners[$targetName])) {
                foreach ($this->listeners[$targetName] as $listener) {
                    try {
                        call_user_func($listener, $event);
                    } catch (\Throwable $e) {
                        if ($this->throwOnError) {
                            throw $e;
                        }
                        error_log("CNM Event Dispatcher Error: Failed to execute listener for event [{$name}]: " . $e->getMessage());
                    }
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

    /**
     * Alias for addListener.
     */
    public function listen(string $eventName, callable $listener): void {
        $this->addListener($eventName, $listener);
    }

    /**
     * Clear registered listeners (used for test teardown and isolation).
     *
     * @param string|null $eventName
     * @return void
     */
    public function clearListeners(?string $eventName = null): void {
        if ($eventName !== null) {
            unset($this->listeners[$eventName]);
        } else {
            $this->listeners = [];
        }
    }
}
