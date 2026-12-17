<?php

namespace App\Actions\Margin;

use App\Ai\Agents\MarginAgent;
use App\Models\NoteThread;
use Throwable;

/**
 * Answers the margin in a thread and hears back. Each call prompts the margin's AI model.
 */
class ReplyInMarginThread
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:1000'],
        ];
    }

    public function handle(NoteThread $thread, string $body): MarginTurn
    {
        if (! MarginAgent::isConfigured()) {
            return new MarginTurn(MarginOutcome::NotConfigured);
        }

        $body = trim($body);

        try {
            $reply = trim((string) MarginAgent::forThread($thread)->prompt($body));
        } catch (Throwable $exception) {
            report($exception);

            return new MarginTurn(MarginOutcome::Failed);
        }

        $thread->messages()->createMany([
            ['role' => 'user', 'content' => $body],
            ['role' => 'assistant', 'content' => $reply],
        ]);

        $thread->touch();

        return new MarginTurn(MarginOutcome::Answered, $thread, $reply);
    }
}
