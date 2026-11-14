<?php

namespace Database\Factories;

use App\Enums\FeedbackStatus;
use App\Models\SystemFeedback;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\Data\ArabicTexts;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SystemFeedback>
 */
class SystemFeedbackFactory extends Factory
{
    protected $model = SystemFeedback::class;

    public function definition(): array
    {
        [$type, $title, $content] = fake()->randomElement(ArabicTexts::FEEDBACK);
        $status = fake()->randomElement(FeedbackStatus::cases());

        return [
            'user_id' => User::factory(),
            'team_id' => Team::factory(),
            'type' => $type,
            'title' => $title,
            'content' => $content,
            'status' => $status,
            'admin_notes' => $status === FeedbackStatus::PENDING ? null : fake()->randomElement(ArabicTexts::ADMIN_REPLIES),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => ['status' => FeedbackStatus::PENDING, 'admin_notes' => null]);
    }

    public function resolved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => FeedbackStatus::RESOLVED,
            'admin_notes' => fake()->randomElement(ArabicTexts::ADMIN_REPLIES),
        ]);
    }
}
