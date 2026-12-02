<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Interview;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

final class MiaAgentDemoSeeder extends Seeder
{
    public function run(): void
    {
        // Mia Agent Demo Interview
        Interview::factory()->create([
            'id' => Str::uuid()->toString(),
            'name' => 'Mia Agent Demo Interview',
            'language' => 'english',
            'agent_name' => 'Mia',
            'interview_type' => 'Market Research',
            'target_name' => 'Mia Agent',
            'target_description' => 'Mia Agent is an AI-powered interview platform that automates various types of interviews including market research, customer feedback, product validation, and more. It runs consistent interviews and gathers valuable insights for stakeholders across many domains and use cases.',
            'welcome_message' => "Hello! I'm Mia, and I'm here to learn about your thoughts and experiences related to AI-powered interview systems like Mia Agent. This will help us understand how people perceive and interact with such technology.",
            'goodbye_message' => 'Thank you for sharing your insights. If you’d like to add more later, feel free to reach out!',
            'topics' => [
                [
                    'key' => Str::random(10),
                    'enabled' => true,
                    'question' => 'What do you think about AI-powered interview systems like Mia Agent?',
                    'description' => 'Gauge general perception about AI interview systems',
                    'approach' => 'direct',
                ],
                [
                    'key' => Str::random(10),
                    'enabled' => true,
                    'question' => 'How do you think AI-powered interviews compare to traditional human-led interviews?',
                    'description' => 'Understand perceived differences between AI and human interviewers',
                    'approach' => 'direct',
                ],
                [
                    'key' => Str::random(10),
                    'enabled' => true,
                    'question' => 'What types of interviews do you think AI could be most effective at conducting?',
                    'description' => 'Identify perceived strengths across different interview types',
                    'approach' => 'direct',
                ],
                [
                    'key' => Str::random(10),
                    'enabled' => true,
                    'question' => 'What potential limitations or challenges do you see with AI conducting interviews?',
                    'description' => 'Uncover perceived limitations of AI interview systems',
                    'approach' => 'direct',
                ],
                [
                    'key' => Str::random(10),
                    'enabled' => true,
                    'question' => 'How comfortable would you feel participating in an AI-led interview for market research?',
                    'description' => 'Assess comfort with AI interviewers in non-recruitment contexts',
                    'approach' => 'direct',
                ],
                [
                    'key' => Str::random(10),
                    'enabled' => true,
                    'question' => 'What features would make you trust an AI interviewer more?',
                    'description' => 'Identify trust-building elements for AI interview systems',
                    'approach' => 'direct',
                ],
            ],
        ]);
    }
}
