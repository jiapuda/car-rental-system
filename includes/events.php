<?php

final class EventBus {
    private array $listeners = [];

    public function on(string $event, callable $listener): void {
        $this->listeners[$event][] = $listener;
    }

    public function emit(string $event, mixed ...$payload): array {
        $results = [];

        foreach ($this->listeners[$event] ?? [] as $listener) {
            $results[] = $listener(...$payload);
        }

        return $results;
    }
}

$events = new EventBus();

function emitBookingEvent(mixed ...$payload): bool {
    global $events;

    return ($events->emit('booking.changed', ...$payload)[0] ?? false) === true;
}

function emitEmailEvent(mixed ...$payload): bool {
    global $events;

    return ($events->emit('email.requested', ...$payload)[0] ?? false) === true;
}