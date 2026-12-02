<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InterviewSessionStatus;
use App\Models\Interview;
use App\Models\InterviewSession;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Override;

/**
 * @extends Factory<InterviewSession>
 */
final class InterviewSessionFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<InterviewSession>
     */
    #[Override]
    protected $model = InterviewSession::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::uuid7(), // Generate a UUID v7 for the primary key
            'interview_id' => Interview::factory(), // Associate with an Interview
            'messages' => [], // Default to an empty array
            'summary' => null, // Default to null
            'topics' => [], // Default to an empty array
            'status' => InterviewSessionStatus::inProgress, // Default to in progress
        ];
    }
}
