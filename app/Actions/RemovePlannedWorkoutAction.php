<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\PlannedWorkout;
use App\Services\Chronos\ChronosClient;
use App\Services\Garmin\GarminClient;
use Throwable;

class RemovePlannedWorkoutAction
{
    public function __construct(
        private readonly ChronosClient $chronos,
        private readonly GarminClient $garmin,
    ) {}

    public function handle(PlannedWorkout $workout): void
    {
        $this->removeCalendarEvent($workout);
        $this->removeWatchWorkout($workout);

        $workout->delete();
    }

    /**
     * Best effort: a calendar hiccup shouldn't block removing the plan.
     */
    private function removeCalendarEvent(PlannedWorkout $workout): void
    {
        $eventId = $workout->chronos_event_id;

        if ($eventId === null || $eventId === '' || ! $this->chronos->isConfigured()) {
            return;
        }

        try {
            $this->chronos->deleteEvent($eventId);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Best effort, like the calendar: a disconnected or unreachable Garmin must not
     * keep a session in the plan.
     */
    private function removeWatchWorkout(PlannedWorkout $workout): void
    {
        $workoutId = $workout->garmin_workout_id;
        $connection = $workout->user->garminConnection;

        if ($workoutId === null || $workoutId === '' || $connection === null || ! $connection->isConnected()) {
            return;
        }

        try {
            $this->garmin->deleteWorkout($connection, $workoutId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
