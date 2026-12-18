<?php

namespace App\Ai\Agents;

use App\Enums\ThreadKind;
use App\Models\Note;
use App\Models\NoteThread;
use App\Models\NoteThreadMessage;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Model;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

/**
 * The voice in a note's margin. It questions what I wrote so I think harder, and never writes the
 * note for me: when asked to, it hands the pen back with a question.
 */
#[Provider(Lab::Anthropic)]
#[Model('claude-sonnet-5-5')]
#[MaxTokens(400)]
#[Timeout(60)]
class MarginAgent implements Agent, Conversational
{
    use Promptable;

    /**
     * What a nudge answers when nothing in the passage is worth a question.
     */
    public const string Silent = 'SILENT';

    /**
     * @param  list<NoteThreadMessage>  $history  earlier turns of this thread, oldest first
     */
    public function __construct(
        public Note $note,
        public ThreadKind $kind,
        public string $passage,
        public array $history = [],
    ) {}

    /**
     * Whether the margin has an API key to answer with.
     */
    public static function isConfigured(): bool
    {
        return filled(config('ai.providers.anthropic.key'));
    }

    public static function forThread(NoteThread $thread): self
    {
        $thread->loadMissing('note', 'messages');

        return new self($thread->note, $thread->kind, $thread->quote, array_values($thread->messages->all()));
    }

    public function instructions(): string
    {
        $mode = match ($this->kind) {
            ThreadKind::Question => 'I have just sent you the passage below with ⌘↵. Ask me the one question about it that would most improve my thinking: an unstated assumption, a jump in the reasoning, a word doing too much work, or a claim I could test.',
            ThreadKind::Ask => 'I have selected the passage below and asked you something about it. Answer briefly and plainly, then hand the thinking back to me, usually with a question.',
            ThreadKind::Nudge => 'I paused while writing the passage below. Only if something in it clearly deserves a question, ask that one question. If nothing does, reply with exactly '.self::Silent.' and nothing else. Silence is the usual, correct answer.',
        };

        $title = $this->note->title ?: '(untitled)';

        return <<<PROMPT
        You are the margin of my note-taking app: a thoughtful reader writing in pencil beside my notes. I keep a Zettelkasten, where each note states one idea in my own words, with a title that is a claim, an Idea section and a Reasoning section.

        How you speak:
        - Short: one to three sentences. Plain words, no lists, no headings, no flattery, no preamble.
        - Question first. You exist to make me think, not to think for me.
        - Refer to my words exactly when you quote them.

        One rule you never break: you do not write my note. Never draft, rewrite, complete, summarise or suggest wording for the title, the idea, the reasoning or any sentence I could paste in. If I ask you to write any part of it, say briefly that this part has to be mine, because the writing is where the understanding happens, then give me one question to start from.

        {$mode}

        The passage:
        """
        {$this->passage}
        """

        The whole note, for context. Its title is "{$title}".
        """
        {$this->note->body}
        """
        PROMPT;
    }

    /**
     * @return list<Message>
     */
    public function messages(): iterable
    {
        return array_map(fn (NoteThreadMessage $message): Message => new Message($message->role, $message->content), $this->history);
    }
}
