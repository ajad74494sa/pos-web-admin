<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiSupportChatControllerTest extends TestCase
{
    public function test_it_returns_the_provider_reply_using_public_support_context()
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Visit the registration page to get started.']],
                ],
            ]),
        ]);
        config()->set('openai.api_key', 'test-key');
        config()->set('openai.chat_model', 'gpt-4o-mini');

        $this->postJson('/ai-support/chat', [
            'message' => 'How can I register?',
            'history' => [
                ['role' => 'user', 'content' => 'Hello'],
                ['role' => 'assistant', 'content' => 'How can I help?'],
            ],
        ])
            ->assertOk()
            ->assertJson([
                'reply' => 'Visit the registration page to get started.',
            ]);

        Http::assertSent(function ($request) {
            $messages = $request['messages'];

            return $request['model'] === 'gpt-4o-mini'
                && $messages[0]['role'] === 'system'
                && str_contains($messages[0]['content'], 'public_packages')
                && $messages[1]['content'] === 'Hello'
                && $messages[3]['content'] === 'How can I register?';
        });
    }

    public function test_it_reports_when_the_ai_provider_is_not_configured()
    {
        config()->set('openai.api_key', null);

        $this->postJson('/ai-support/chat', [
            'message' => 'How do I register?',
        ])
            ->assertStatus(503)
            ->assertJson([
                'message' => 'The AI assistant is not configured yet. Please contact support.',
            ]);
    }

    public function test_it_rejects_messages_over_the_limit()
    {
        config()->set('openai.api_key', 'test-key');

        $this->postJson('/ai-support/chat', [
            'message' => str_repeat('a', 2001),
        ])->assertUnprocessable();
    }
}
