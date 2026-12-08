<?php

declare(strict_types=1);

use App\DataObjects\ConnectionStatus;
use App\DataObjects\LoginResult;
use App\DataObjects\WellnessSnapshot;
use App\Enums\Sport;
use App\Models\GarminConnection;
use App\Models\PlannedWorkout;
use App\Models\User;
use App\Services\Garmin\GarminClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

function recordingGarmin(bool $fails = false): GarminClient
{
    $fake = new class($fails) implements GarminClient
    {
        /** @var list<string> */
        public array $deleted = [];

        public function __construct(private readonly bool $fails) {}

        public function login(GarminConnection $connection, string $email, string $password): LoginResult
        {
            throw new RuntimeException('unused');
        }

        public function resumeLoginWithMfa(GarminConnection $connection, string $loginToken, string $code): LoginResult
        {
            throw new RuntimeException('unused');
        }

        public function status(GarminConnection $connection): ConnectionStatus
        {
            throw new RuntimeException('unused');
        }

        public function forget(GarminConnection $connection): void {}

        public function activities(GarminConnection $connection, CarbonImmutable $start, CarbonImmutable $end): array
        {
            return [];
        }

        public function downloadFit(GarminConnection $connection, string $activityId): string
        {
            return '';
        }

        public function wellness(GarminConnection $connection, CarbonImmutable $date): WellnessSnapshot
        {
            throw new RuntimeException('unused');
        }

        public function pushWorkout(GarminConnection $connection, array $workout, CarbonImmutable $date): string
        {
            return '1';
        }

        public function deleteWorkout(GarminConnection $connection, string $workoutId): void
        {
            if ($this->fails) {
                throw new RuntimeException('Garmin is down.');
            }

            $this->deleted[] = $workoutId;
        }
    };

    app()->instance(GarminClient::class, $fake);

    return $fake;
}

function athleteWithIntegrations(): User
{
    config(['services.chronos.url' => 'https://chronos.test', 'services.chronos.token' => 'tok']);

    $user = User::factory()->create();
    GarminConnection::create(['user_id' => $user->id, 'status' => GarminConnection::STATUS_CONNECTED]);

    return $user;
}

function pushedGeneratedWorkout(User $user): PlannedWorkout
{
    return PlannedWorkout::create([
        'user_id' => $user->id,
        'date' => CarbonImmutable::now()->addDays(3)->toDateString(),
        'sport' => Sport::Run,
        'title' => 'Old generated session',
        'generated_at' => now(),
        'chronos_event_id' => 'evt_old',
        'pushed_at' => now(),
        'garmin_workout_id' => '987',
        'garmin_pushed_at' => now(),
    ]);
}

it('removes the calendar event and watch workout of pushed sessions on regeneration', function () {
    $user = athleteWithIntegrations();
    $garmin = recordingGarmin();
    Http::fake(['chronos.test/*' => Http::response([], 200)]);
    $old = pushedGeneratedWorkout($user);

    $this->actingAs($user)->post('/plan/generate', [
        'race_date' => CarbonImmutable::now()->addWeeks(10)->toDateString(),
        'sport' => 'run',
        'sessions_per_week' => 4,
    ])->assertRedirect(route('plan.index'));

    expect(PlannedWorkout::find($old->id))->toBeNull()
        ->and($garmin->deleted)->toBe(['987']);
    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && str_ends_with($request->url(), '/events/evt_old'));
});

it('removes the watch workout when a single pushed session is deleted', function () {
    $user = athleteWithIntegrations();
    $garmin = recordingGarmin();
    Http::fake(['chronos.test/*' => Http::response([], 200)]);
    $workout = pushedGeneratedWorkout($user);

    $this->actingAs($user)->delete(route('plan.destroy', $workout))->assertRedirect();

    expect(PlannedWorkout::find($workout->id))->toBeNull()
        ->and($garmin->deleted)->toBe(['987']);
    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && str_ends_with($request->url(), '/events/evt_old'));
});

it('still removes the session when Chronos and Garmin are unreachable', function () {
    $user = athleteWithIntegrations();
    recordingGarmin(fails: true);
    Http::fake(['chronos.test/*' => Http::response([], 503)]);
    $workout = pushedGeneratedWorkout($user);

    $this->actingAs($user)->delete(route('plan.destroy', $workout))->assertRedirect();

    expect(PlannedWorkout::find($workout->id))->toBeNull();
});
